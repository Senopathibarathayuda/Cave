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

    public function test_menu_and_recipe_relationships(): void
    {
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $this->assertEquals('Coffee', $menu->kategori->nama);
        $this->assertTrue($menu->kategori->daftarMenu->contains($menu));
        $this->assertCount(2, $menu->daftarResepMenu);

        foreach ($menu->daftarResepMenu as $recipe) {
            $this->assertTrue($recipe->menu->is($menu));
            $this->assertNotNull($recipe->bahan);
            $this->assertGreaterThan(0, $recipe->jumlah);

            $this->assertTrue(
                $recipe->bahan->daftarResepMenu->contains($recipe)
            );
        }
    }

    public function test_recipe_quantity_constraint(): void
    {
        $recipe = \App\Models\ResepMenu::firstOrFail();
        $original = $recipe->jumlah;

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($recipe) {
                $recipe->update(['jumlah' => 0]);
            });

            $this->fail('Jumlah resep nol seharusnya ditolak.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertEquals('23514', $e->errorInfo[0]);
        }

        $this->assertEquals($original, $recipe->fresh()->jumlah);
    }
}
