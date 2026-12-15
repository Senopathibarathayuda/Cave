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

    public function test_menu_crud_and_search(): void
    {
        $owner = \App\Models\User::where('email', 'owner@sela.test')->firstOrFail();
        $bahan = \App\Models\BahanBaku::where('nama', 'Biji kopi')->firstOrFail();

        $this->actingAs($owner);

        $data = [
            'name' => 'Espresso Test',
            'category' => 'Coffee',
            'price' => 18000,
            'desc' => 'Espresso dengan biji kopi.',
            'art' => 'americano',
            'active' => '1',
            'r'.$bahan->id => 18
        ];

        $id = $this->postJson('/data/menu', $data)
            ->assertOk()->json('id');

        $this->assertDatabaseHas('menu', [
            'id' => $id,
            'nama' => 'Espresso Test'
        ]);

        $this->assertDatabaseHas('resep_menu', [
            'menu_id' => $id,
            'bahan_baku_id' => $bahan->id,
            'jumlah' => 18
        ]);

        $data['name'] = 'Espresso Updated';
        $data['price'] = 20000;
        $data['r'.$bahan->id] = 20;

        $this->putJson('/data/menu/'.$id, $data)->assertOk();

        $this->getJson('/data/menu?q=Espresso Updated')
            ->assertOk()
            ->assertJsonPath('data.0.nama', 'Espresso Updated');

        $this->assertDatabaseHas('resep_menu', [
            'menu_id' => $id,
            'jumlah' => 20
        ]);

        $this->deleteJson('/data/menu/'.$id)->assertOk();
        $this->assertDatabaseMissing('menu', ['id' => $id]);
        $this->assertDatabaseMissing('resep_menu', ['menu_id' => $id]);
    }

    public function test_menu_validation_preserves_existing_recipe(): void
    {
        $owner = \App\Models\User::where('email', 'owner@sela.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();
        $bahan = \App\Models\BahanBaku::where('nama', 'Biji kopi')->firstOrFail();

        $this->actingAs($owner);

        $data = [
            'name' => $menu->nama,
            'category' => 'Coffee',
            'price' => 28000,
            'desc' => $menu->deskripsi,
            'art' => 'latte',
            'active' => '1',
            'r'.$bahan->id => 18
        ];

        foreach ([
            ['price' => 0],
            ['category' => 'Invalid'],
            ['r'.$bahan->id => -1],
            ['r'.$bahan->id => 0]
        ] as $invalid) {
            $this->putJson('/data/menu/'.$menu->id,
                array_replace($data, $invalid)
            )->assertUnprocessable();
        }

        $this->assertEquals(28000, $menu->fresh()->harga);
        $this->assertCount(2, $menu->fresh()->daftarResepMenu);
    }

    public function test_ordered_menu_cannot_be_deleted(): void
    {
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();
        $customer = \App\Models\User::where('email', 'customer@sela.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@sela.test')->firstOrFail();

        $this->actingAs($customer)
            ->postJson('/data/action/checkout', [
                'key' => (string) \Illuminate\Support\Str::uuid(),
                'cart' => [$menu->id => 1],
                'service' => 'Takeaway',
                'payment' => 'Tunai'
            ])->assertOk();

        $this->actingAs($owner)
            ->deleteJson('/data/menu/'.$menu->id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('menu', ['id' => $menu->id]);
        $this->assertCount(2, $menu->fresh()->daftarResepMenu);
    }

    public function test_checkout_rejects_invalid_cart(): void
    {
        $customer = \App\Models\User::where('email', 'customer@sela.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $this->actingAs($customer);

        $data = [
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'cart' => [$menu->id => 1],
            'service' => 'Takeaway',
            'payment' => 'Tunai'
        ];

        foreach ([
            ['cart' => []],
            ['cart' => [$menu->id => 0]],
            ['cart' => [$menu->id => -1]],
            ['cart' => [$menu->id => 101]],
            ['service' => 'Dine-in'],
            ['payment' => 'Invalid']
        ] as $invalid) {
            $this->postJson('/data/action/checkout',
                array_replace($data, $invalid)
            )->assertUnprocessable();
        }

        $this->assertDatabaseCount('pesanan', 0);
        $this->assertDatabaseCount('detail_pesanan', 0);
    }

    public function test_insufficient_combined_stock_rolls_back_checkout(): void
    {
        $customer = \App\Models\User::where('email', 'customer@sela.test')->firstOrFail();
        $latte = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();
        $matcha = \App\Models\Menu::where('nama', 'Matcha Cloud')->firstOrFail();

        $before = \Illuminate\Support\Facades\DB::table('bahan_baku')
            ->orderBy('id')->pluck('stok_reservasi', 'id')->all();

        $this->actingAs($customer)
            ->postJson('/data/action/checkout', [
                'key' => (string) \Illuminate\Support\Str::uuid(),
                'cart' => [$latte->id => 20, $matcha->id => 20],
                'service' => 'Takeaway',
                'payment' => 'Tunai'
            ])->assertUnprocessable();

        $this->assertDatabaseCount('pesanan', 0);
        $this->assertDatabaseCount('detail_pesanan', 0);
        $this->assertDatabaseCount('kebutuhan_bahan_pesanan', 0);

        $after = \Illuminate\Support\Facades\DB::table('bahan_baku')
            ->orderBy('id')->pluck('stok_reservasi', 'id')->all();

        $this->assertEquals($before, $after);
    }

    public function test_checkout_reservation_and_expiration(): void
    {
        $customer = \App\Models\User::where('email', 'customer@sela.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();
        $milk = \App\Models\BahanBaku::where('nama', 'Susu segar')->firstOrFail();

        $data = [
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'cart' => [$menu->id => 2],
            'service' => 'Takeaway',
            'payment' => 'Tunai'
        ];

        $this->actingAs($customer);

        $id = $this->postJson('/data/action/checkout', $data)
            ->assertOk()->json('order_id');

        $this->postJson('/data/action/checkout', $data)
            ->assertOk()->assertJsonPath('order_id', $id);

        $this->assertDatabaseCount('pesanan', 1);
        $this->assertDatabaseCount('detail_pesanan', 1);

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'customer_id' => $customer->id,
            'status' => 'Menunggu pembayaran',
            'reservasi' => 'allocated'
        ]);

        $this->assertEquals(300, $milk->fresh()->stok_reservasi);
        $this->assertEquals($milk->stok_fisik, $milk->fresh()->stok_fisik);

        $this->travel(16)->minutes();

        try {
            $this->getJson('/data/state')->assertOk();

            $this->assertDatabaseHas('pesanan', [
                'id' => $id,
                'status' => 'Kedaluwarsa',
                'reservasi' => 'released'
            ]);

            $this->assertEquals(0, $milk->fresh()->stok_reservasi);
            $this->assertEquals($milk->stok_fisik, $milk->fresh()->stok_fisik);
        } finally {
            $this->travelBack();
        }
    }

    public function test_pos_cash_payment(): void
    {
        $cashier = \App\Models\User::where('email', 'cashier@sela.test')->firstOrFail();
        $customer = \App\Models\User::where('email', 'customer@sela.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $this->actingAs($cashier);

        $id = $this->postJson('/data/action/checkout', [
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'cart' => [$menu->id => 2],
            'service' => 'Dine-in',
            'table' => '05',
            'payment' => 'Tunai',
            'customer_email' => $customer->email
        ])->assertOk()->json('order_id');

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'sumber' => 'POS',
            'customer_id' => $customer->id,
            'dibuat_oleh' => $cashier->id,
            'nomor_meja' => '05',
            'status' => 'Menunggu pembayaran'
        ]);

        $this->assertDatabaseMissing('pembayaran', [
            'pesanan_id' => $id
        ]);

        $pay = [
            'id' => $id,
            'key' => (string) \Illuminate\Support\Str::uuid()
        ];

        $this->postJson('/data/action/pay', $pay)->assertOk();

        $this->assertDatabaseHas('pembayaran', [
            'pesanan_id' => $id,
            'dicatat_oleh' => $cashier->id,
            'metode' => 'Tunai',
            'nominal' => $menu->harga * 2,
            'dialokasikan' => true
        ]);

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'status' => 'Antrean'
        ]);

        $this->postJson('/data/action/pay', $pay)
            ->assertUnprocessable();

        $this->assertDatabaseCount('pembayaran', 1);
    }

    public function test_pos_qris_extra_payment_reference(): void
    {
        $cashier = \App\Models\User::where('email', 'cashier@sela.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $this->actingAs($cashier);

        $id = $this->postJson('/data/action/checkout', [
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'cart' => [$menu->id => 1],
            'service' => 'Takeaway',
            'payment' => 'QRIS'
        ])->assertOk()->json('order_id');

        $this->postJson('/data/action/pay', [
            'id' => $id,
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'reference' => 'QRIS-TEST-001'
        ])->assertOk();

        $extra = [
            'id' => $id,
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'method' => 'QRIS',
            'qty' => 5000
        ];

        $this->postJson('/data/action/recordextra', $extra)
            ->assertUnprocessable();

        $extra['reference'] = 'QRIS-TEST-001';

        $this->postJson('/data/action/recordextra', $extra)
            ->assertUnprocessable();

        $this->assertDatabaseCount('pembayaran', 1);

        $extra['reference'] = 'QRIS-TEST-002';

        $this->postJson('/data/action/recordextra', $extra)
            ->assertOk();

        $this->postJson('/data/action/recordextra', $extra)
            ->assertOk();

        $this->assertDatabaseCount('pembayaran', 2);

        $this->assertDatabaseHas('pembayaran', [
            'pesanan_id' => $id,
            'metode' => 'QRIS',
            'nominal' => 5000,
            'referensi' => 'QRIS-TEST-002',
            'dialokasikan' => false
        ]);

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'status' => 'Antrean'
        ]);
    }
}
