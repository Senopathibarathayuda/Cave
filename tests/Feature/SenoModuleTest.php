<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class SenoModuleTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function beforeRefreshingDatabase()
    {
        if (config('database.default') !== 'pgsql' ||
            config('database.connections.pgsql.database') !== 'sela_test') {
            throw new \RuntimeException('Gunakan database sela_test.');
        }
    }

    public function test_user_role_relationship(): void
    {
        foreach (['owner', 'cashier', 'warehouse', 'customer'] as $role) {
            $user = User::where('email', $role.'@sela.test')->firstOrFail();

            $this->assertEquals($role, $user->role->nama);
            $this->assertTrue($user->role->daftarUser->contains($user));
        }
    }

    public function test_password_is_hidden(): void
    {
        $user = User::where('email', 'owner@sela.test')->firstOrFail();

        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }

    public function test_inactive_user_cannot_access_master_data(): void
    {
        $user = User::where('email', 'owner@sela.test')->firstOrFail();
        $user->update(['is_active' => false]);

        $this->actingAs($user)
            ->getJson('/data/menu')
            ->assertForbidden();
    }

    public function test_account_seeder_is_idempotent(): void
    {
        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('users', 4);

        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('users', 4);

        foreach (['owner', 'cashier', 'warehouse', 'customer'] as $role) {
            $user = User::where('email', $role.'@sela.test')->firstOrFail();

            $this->assertTrue($user->is_active);
            $this->assertEquals($role, $user->role->nama);
            $this->assertTrue(
                \Illuminate\Support\Facades\Hash::check('Sela12345!', $user->password)
            );
        }
    }

    public function test_login_and_logout(): void
    {
        $this->postJson('/data/login', [
            'email' => 'owner@sela.test',
            'password' => 'Sela12345!'
        ])->assertOk()
          ->assertJsonPath('redirect', '/cafe/owner/dashboard');

        $this->assertAuthenticated();
        $this->postJson('/data/logout')->assertOk();
        $this->assertGuest();
    }

    public function test_invalid_login_is_rejected(): void
    {
        $this->postJson('/data/login', [
            'email' => 'invalid-email',
            'password' => 'Sela12345!'
        ])->assertUnprocessable()
          ->assertJsonValidationErrors('email');

        $this->postJson('/data/login', [
            'email' => 'owner@sela.test',
            'password' => 'wrongpassword'
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_registration_assigns_customer_role(): void
    {
        $owner = User::where('email', 'owner@sela.test')->firstOrFail();

        $this->postJson('/data/register', [
            'name' => 'Customer Test',
            'email' => 'newcustomer@sela.test',
            'password' => 'Test12345!',
            'confirm' => 'Test12345!',
            'role_id' => $owner->role_id
        ])->assertOk()
          ->assertJsonPath('redirect', '/cafe/customer/home');

        $user = User::where('email', 'newcustomer@sela.test')->firstOrFail();

        $this->assertEquals('customer', $user->role->nama);
        $this->assertAuthenticatedAs($user);
    }

    public function test_role_page_access_matrix(): void
    {
        $pages = [
            'owner' => 'dashboard',
            'warehouse' => 'dashboard',
            'cashier' => 'dashboard',
            'customer' => 'home'
        ];

        foreach ($pages as $role => $page) {
            $this->get('/cafe/'.$role.'/'.$page)
                ->assertRedirect('/cafe/guest/login');
        }

        foreach ($pages as $role => $page) {
            $user = User::where('email', $role.'@sela.test')->firstOrFail();
            $this->actingAs($user);

            foreach ($pages as $target => $targetPage) {
                $this->get('/cafe/'.$target.'/'.$targetPage)
                    ->assertStatus($role === $target ? 200 : 403);
            }
        }
    }

    public function test_role_api_access_matrix(): void
    {
        $endpoints = [
            '/data/menu' => 'owner',
            '/data/category' => 'owner',
            '/data/report' => 'owner',
            '/data/ingredient' => 'warehouse',
            '/data/unit' => 'warehouse',
            '/data/vendor' => 'warehouse'
        ];

        foreach ($endpoints as $url => $allowed) {
            $this->getJson($url)->assertUnauthorized();
        }

        foreach (['owner', 'warehouse', 'cashier', 'customer'] as $role) {
            $user = User::where('email', $role.'@sela.test')->firstOrFail();
            $this->actingAs($user);

            foreach ($endpoints as $url => $allowed) {
                $this->getJson($url)
                    ->assertStatus($role === $allowed ? 200 : 403);
            }
        }
    }

    public function test_profile_updates_own_account(): void
    {
        $user = User::where('email', 'customer@sela.test')->firstOrFail();
        $owner = User::where('email', 'owner@sela.test')->firstOrFail();

        $this->actingAs($user)->postJson('/data/profile', [
            'name' => 'Customer Updated',
            'email' => 'updated@sela.test',
            'role_id' => $owner->role_id
        ])->assertOk();

        $this->assertEquals('Customer Updated', $user->fresh()->name);
        $this->assertEquals('updated@sela.test', $user->fresh()->email);
        $this->assertEquals('customer', $user->fresh()->role->nama);
        $this->assertEquals($owner->name, $owner->fresh()->name);
    }

    public function test_duplicate_profile_email_is_rejected(): void
    {
        $user = User::where('email', 'customer@sela.test')->firstOrFail();

        $this->actingAs($user)->postJson('/data/profile', [
            'name' => $user->name,
            'email' => 'owner@sela.test'
        ])->assertUnprocessable()
          ->assertJsonValidationErrors('email');

        $this->assertEquals('customer@sela.test', $user->fresh()->email);
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::where('email', 'customer@sela.test')->firstOrFail();
        $this->actingAs($user);

        $this->postJson('/data/password', [
            'current' => 'WrongPassword',
            'password' => 'NewPassword123!',
            'confirm' => 'NewPassword123!'
        ])->assertUnprocessable()
          ->assertJsonValidationErrors('current');

        $this->assertEquals($user->password, $user->fresh()->password);

        $this->postJson('/data/password', [
            'current' => 'Sela12345!',
            'password' => 'NewPassword123!',
            'confirm' => 'NewPassword123!'
        ])->assertOk();

        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check(
                'NewPassword123!', $user->fresh()->password
            )
        );
    }
}
