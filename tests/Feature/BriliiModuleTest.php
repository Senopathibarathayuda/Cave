<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class BriliiModuleTest extends TestCase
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

    public function test_guest_layout(): void
    {
        foreach (['home', 'menu', 'login', 'register'] as $page) {
            $this->get('/cafe/guest/'.$page)
                ->assertOk()
                ->assertSee('<title>Cave</title>', false)
                ->assertSee('csrf-token')
                ->assertSee('/cafe/styles.css')
                ->assertSee('/cafe/app.js');
        }
    }

    public function test_layout_across_roles(): void
    {
        foreach (['owner', 'cashier', 'warehouse', 'customer'] as $role) {
            $user = User::where('email', $role.'@sela.test')->firstOrFail();
            $page = $role === 'customer' ? 'home' : 'dashboard';

            $this->actingAs($user)
                ->get('/cafe/'.$role.'/'.$page)
                ->assertOk()
                ->assertSee('<title>Cave</title>', false)
                ->assertSee('csrf-token')
                ->assertSee('/cafe/styles.css')
                ->assertSee('/cafe/app.js');
        }
    }
}
