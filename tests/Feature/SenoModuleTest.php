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
}
