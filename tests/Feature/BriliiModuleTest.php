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
            config('database.connections.pgsql.database') !== 'cave_test') {
            throw new \RuntimeException('Gunakan database cave_test.');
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
            $user = User::where('email', $role.'@cave.test')->firstOrFail();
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
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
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
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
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
        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();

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
        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();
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
        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();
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
        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();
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
        $cashier = \App\Models\User::where('email', 'cashier@cave.test')->firstOrFail();
        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();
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
        $cashier = \App\Models\User::where('email', 'cashier@cave.test')->firstOrFail();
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

    public function test_production_uses_recipe_snapshot(): void
    {
        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();
        $cashier = \App\Models\User::where('email', 'cashier@cave.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $id = $this->actingAs($customer)->postJson('/data/action/checkout', [
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'cart' => [$menu->id => 2],
            'service' => 'Takeaway',
            'payment' => 'Tunai'
        ])->assertOk()->json('order_id');

        $order = \App\Models\Pesanan::findOrFail($id);
        $line = $order->daftarDetailPesanan()->firstOrFail();
        $needs = $line->daftarKebutuhanBahanPesanan()->get();

        $this->assertCount(2, $needs);

        $before = [];

        foreach ($needs as $need) {
            $before[$need->bahan_baku_id] = $need->bahan;

            $this->assertEquals($need->jumlah_per_porsi * 2, $need->jumlah);
            $this->assertEquals($need->jumlah, $need->bahan->stok_reservasi);
        }

        $recipe = \App\Models\ResepMenu::where('menu_id', $menu->id)->firstOrFail();
        $recipe->update(['jumlah' => $recipe->jumlah + 1]);

        $this->actingAs($cashier)->postJson('/data/action/pay', [
            'id' => $id,
            'key' => (string) \Illuminate\Support\Str::uuid()
        ])->assertOk();

        $this->postJson('/data/action/advance', [
            'id' => $id,
            'expected' => 'Antrean'
        ])->assertOk();

        $this->assertEquals('used', $order->fresh()->reservasi);

        foreach ($needs as $need) {
            $initial = $before[$need->bahan_baku_id];
            $stock = $need->bahan()->firstOrFail();

            $ledger = $order->daftarKartuStok()
                ->where('bahan_baku_id', $stock->id)->firstOrFail();

            $this->assertEquals($initial->stok_fisik - $need->jumlah, $stock->stok_fisik);
            $this->assertEquals(0, $stock->stok_reservasi);
            $this->assertEquals('Produksi', $ledger->jenis);
            $this->assertEquals(-$need->jumlah, $ledger->perubahan);
            $this->assertEquals($stock->stok_fisik, $ledger->saldo);
            $this->assertEquals(abs($ledger->perubahan_nilai), $need->fresh()->biaya);
        }

        $this->postJson('/data/action/advance', [
            'id' => $id,
            'expected' => 'Antrean'
        ])->assertUnprocessable();

        foreach (['Diproses', 'Siap disajikan'] as $status) {
            $this->postJson('/data/action/advance', [
                'id' => $id,
                'expected' => $status
            ])->assertOk();
        }

        $this->assertEquals('Selesai', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->selesai_at);

        $this->assertEquals(
            $needs->count(),
            $order->daftarKartuStok()->count()
        );

        $this->assertEquals([
            'Menunggu pembayaran',
            'Antrean',
            'Diproses',
            'Siap disajikan',
            'Selesai'
        ], $order->daftarRiwayatStatusPesanan()
            ->orderBy('id')->pluck('status')->all());
    }

    public function test_production_rolls_back_when_reservation_is_missing(): void
    {
        $cashier = \App\Models\User::where('email', 'cashier@cave.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $id = $this->actingAs($cashier)->postJson('/data/action/checkout', [
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'cart' => [$menu->id => 1],
            'service' => 'Takeaway',
            'payment' => 'Tunai'
        ])->assertOk()->json('order_id');

        $this->postJson('/data/action/pay', [
            'id' => $id,
            'key' => (string) \Illuminate\Support\Str::uuid()
        ])->assertOk();

        $order = \App\Models\Pesanan::findOrFail($id);

        $needs = $order->daftarDetailPesanan()->firstOrFail()
            ->daftarKebutuhanBahanPesanan()->orderBy('id')->get();

        $this->assertCount(2, $needs);

        $needs->last()->bahan->update(['stok_reservasi' => 0]);

        $first = $needs->first()->bahan()->firstOrFail();

        $this->postJson('/data/action/advance', [
            'id' => $id,
            'expected' => 'Antrean'
        ])->assertUnprocessable();

        $this->assertEquals('Antrean', $order->fresh()->status);
        $this->assertEquals('allocated', $order->fresh()->reservasi);
        $this->assertEquals($first->stok_fisik, $first->fresh()->stok_fisik);
        $this->assertEquals($first->stok_reservasi, $first->fresh()->stok_reservasi);
        $this->assertEquals($first->nilai_persediaan, $first->fresh()->nilai_persediaan);
        $this->assertEquals(0, $order->daftarKartuStok()->count());
        $this->assertEquals(0, $needs->first()->fresh()->biaya);
        $this->assertEquals(2, $order->daftarRiwayatStatusPesanan()->count());
    }

    private function b12Checkout(User $customer): int
    {
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        return (int) $this->actingAs($customer)
            ->postJson('/data/action/checkout', [
                'key' => (string) \Illuminate\Support\Str::uuid(),
                'cart' => [$menu->id => 1],
                'service' => 'Takeaway',
                'payment' => 'Tunai',
            ])->assertOk()->json('order_id');
    }

    private function b12Stock(): array
    {
        return \Illuminate\Support\Facades\DB::table('bahan_baku')
            ->orderBy('id')
            ->get(['id', 'stok_fisik', 'stok_reservasi'])
            ->toArray();
    }

    public function test_b12_customer_tracking_and_direct_cancellation(): void
    {
        $customer = User::where('email', 'customer@cave.test')
            ->firstOrFail();

        $other = User::create([
            'role_id' => $customer->role_id,
            'name' => 'Customer B12',
            'email' => 'other-b12@cave.test',
            'password' => \Illuminate\Support\Facades\Hash::make(
                (string) \Illuminate\Support\Str::uuid()
            ),
            'is_active' => true,
        ]);

        $otherId = $this->b12Checkout($other);
        $before = $this->b12Stock();
        $id = $this->b12Checkout($customer);

        $orders = $this->getJson('/data/state')
            ->assertOk()
            ->json('orders');

        $this->assertContains(
            $id,
            array_column($orders, 'id')
        );

        $this->assertNotContains(
            $otherId,
            array_column($orders, 'id')
        );

        $this->assertNotEquals(
            $before,
            $this->b12Stock()
        );

        $this->actingAs($other)
            ->postJson('/data/action/cancel', [
                'id' => $id,
                'reason' => 'Bukan pesanan sendiri',
            ])->assertForbidden();

        $this->actingAs($customer)
            ->postJson('/data/action/cancel', [
                'id' => $id,
                'reason' => 'Uji pembatalan sebelum bayar',
            ])->assertOk();

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'status' => 'Dibatalkan',
            'reservasi' => 'released',
        ]);

        $this->assertDatabaseHas('pembatalan_pesanan', [
            'pesanan_id' => $id,
            'status' => 'Disetujui',
            'diajukan_oleh' => $customer->id,
            'diputuskan_oleh' => $customer->id,
        ]);

        $this->assertEquals(
            $before,
            $this->b12Stock()
        );

        $this->postJson('/data/action/cancel', [
            'id' => $id,
            'reason' => 'Ulang',
        ])->assertUnprocessable();

        $this->assertEquals(
            $before,
            $this->b12Stock()
        );

        $order = \App\Models\Pesanan::findOrFail($id);

        $this->assertEquals(
            ['Menunggu pembayaran', 'Dibatalkan'],
            $order->daftarRiwayatStatusPesanan()
                ->orderBy('id')
                ->pluck('status')
                ->all()
        );
    }

    public function test_b12_paid_cancellation_owner_rejects_then_approves(): void
    {
        $customer = User::where('email', 'customer@cave.test')
            ->firstOrFail();

        $cashier = User::where('email', 'cashier@cave.test')
            ->firstOrFail();

        $owner = User::where('email', 'owner@cave.test')
            ->firstOrFail();

        $before = $this->b12Stock();
        $id = $this->b12Checkout($customer);

        $this->actingAs($cashier)
            ->postJson('/data/action/pay', [
                'id' => $id,
                'key' => (string) \Illuminate\Support\Str::uuid(),
            ])->assertOk();

        $reserved = $this->b12Stock();

        $payload = [
            'id' => $id,
            'reason' => 'Uji pembatalan setelah bayar',
        ];

        $this->actingAs($customer)
            ->postJson('/data/action/cancel', $payload)
            ->assertUnprocessable();

        $this->actingAs($cashier)
            ->postJson('/data/action/cancel', $payload)
            ->assertOk();

        $this->assertDatabaseHas('pembatalan_pesanan', [
            'pesanan_id' => $id,
            'status' => 'Diajukan',
            'diajukan_oleh' => $cashier->id,
        ]);

        $this->postJson('/data/action/cancelapprove', [
            'id' => $id,
        ])->assertForbidden();

        $this->postJson('/data/action/advance', [
            'id' => $id,
            'expected' => 'Antrean',
        ])->assertUnprocessable();

        $this->assertEquals(
            $reserved,
            $this->b12Stock()
        );

        $this->actingAs($owner)
            ->postJson('/data/action/cancelreject', [
                'id' => $id,
            ])->assertOk();

        $this->assertDatabaseHas('pembatalan_pesanan', [
            'pesanan_id' => $id,
            'status' => 'Ditolak',
            'diputuskan_oleh' => $owner->id,
        ]);

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'status' => 'Antrean',
            'reservasi' => 'allocated',
        ]);

        $this->assertEquals(
            $reserved,
            $this->b12Stock()
        );

        $this->actingAs($cashier)
            ->postJson('/data/action/cancel', $payload)
            ->assertOk();

        $this->actingAs($owner)
            ->postJson('/data/action/cancelapprove', [
                'id' => $id,
            ])->assertOk();

        $this->assertDatabaseHas('pembatalan_pesanan', [
            'pesanan_id' => $id,
            'status' => 'Disetujui',
            'diputuskan_oleh' => $owner->id,
        ]);

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'status' => 'Dibatalkan',
            'reservasi' => 'released',
        ]);

        $this->assertEquals(
            $before,
            $this->b12Stock()
        );

        $this->postJson('/data/action/cancelapprove', [
            'id' => $id,
        ])->assertUnprocessable();

        $this->assertEquals(
            $before,
            $this->b12Stock()
        );

        $order = \App\Models\Pesanan::findOrFail($id);

        $this->assertEquals(
            ['Menunggu pembayaran', 'Antrean', 'Dibatalkan'],
            $order->daftarRiwayatStatusPesanan()
                ->orderBy('id')
                ->pluck('status')
                ->all()
        );
    }


    private function b13ReceiptFixture(): array
    {
        $warehouse = User::where('email', 'warehouse@cave.test')
            ->firstOrFail();

        $owner = User::where('email', 'owner@cave.test')
            ->firstOrFail();

        $ingredient = \App\Models\BahanBaku::where(
            'nama', 'Susu segar'
        )->firstOrFail();

        $vendor = \App\Models\Vendor::firstOrFail();

        $this->actingAs($warehouse)
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$ingredient->id => 1000,
                'c'.$ingredient->id => 20,
            ])->assertOk();

        $po = \App\Models\Pengadaan::latest('id')->firstOrFail();

        $this->actingAs($owner)
            ->postJson('/data/action/poapprove', [
                'id' => $po->id,
            ])->assertOk();

        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', [
                'id' => $po->id,
                'q'.$ingredient->id => 600,
                'key' => (string) \Illuminate\Support\Str::uuid(),
            ])->assertOk();

        $receipt = $po->daftarPenerimaan()->firstOrFail();

        $detail = $receipt->daftarDetailPenerimaan()
            ->firstOrFail();

        return [$warehouse, $owner, $ingredient, $po, $detail];
    }

    private function b13StockSnapshot($ingredient): array
    {
        return [
            $ingredient->fresh()->only([
                'stok_fisik',
                'stok_reservasi',
                'nilai_persediaan',
                'versi_stok',
            ]),
            \App\Models\KartuStok::where(
                'bahan_baku_id', $ingredient->id
            )->count(),
            \App\Models\Penerimaan::count(),
            \App\Models\DetailPenerimaan::count(),
        ];
    }

    public function test_b13_supplier_return_workflow(): void
    {
        [$warehouse, $owner, $ingredient, $po, $detail] =
            $this->b13ReceiptFixture();

        $initial = $ingredient->fresh();
        $before = $this->b13StockSnapshot($ingredient);

        $payload = [
            'source' => $detail->id,
            'qty' => 100,
            'reason' => 'Kemasan rusak',
        ];

        // Owner tidak boleh mengajukan retur.
        $this->actingAs($owner)
            ->postJson('/data/action/return', $payload)
            ->assertForbidden();

        // Jumlah nol tidak valid.
        $this->actingAs($warehouse)
            ->postJson('/data/action/return',
                array_replace($payload, ['qty' => 0])
            )->assertUnprocessable();

        // Pengajuan pertama akan ditolak Owner.
        $this->postJson('/data/action/return', $payload)
            ->assertOk();

        $rejected = \App\Models\Retur::latest('id')
            ->firstOrFail();

        $this->assertSame(
            $before,
            $this->b13StockSnapshot($ingredient)
        );

        // Warehouse tidak boleh menyetujui retur.
        $this->postJson('/data/action/approveret', [
            'id' => $rejected->id,
        ])->assertForbidden();

        $this->actingAs($owner)
            ->postJson('/data/action/rejectret', [
                'id' => $rejected->id,
            ])->assertOk();

        $this->assertDatabaseHas('retur', [
            'id' => $rejected->id,
            'status' => 'Ditolak',
            'disetujui_oleh' => $owner->id,
        ]);

        $this->assertSame(
            $before,
            $this->b13StockSnapshot($ingredient)
        );

        $this->postJson('/data/action/approveret', [
            'id' => $rejected->id,
        ])->assertUnprocessable();

        // Pengajuan retur yang valid.
        $this->actingAs($warehouse)
            ->postJson('/data/action/return', $payload)
            ->assertOk();

        $retur = \App\Models\Retur::latest('id')->firstOrFail();

        $line = $retur->daftarDetailRetur()->firstOrFail();

        $this->assertTrue(
            $retur->penerimaan->is($detail->penerimaan)
        );

        $this->assertTrue(
            $line->detail_penerimaan()->first()->is($detail)
        );

        $this->assertEquals(2000, $line->nilai_klaim);

        $this->assertSame(
            $before,
            $this->b13StockSnapshot($ingredient)
        );

        // Barang pengganti sebelum persetujuan harus ditolak.
        $this->postJson('/data/action/replacegoods', [
            'id' => $retur->id,
            'qty' => 100,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertUnprocessable();

        // Owner menyetujui retur.
        $this->actingAs($owner)
            ->postJson('/data/action/approveret', [
                'id' => $retur->id,
            ])->assertOk();

        $this->assertDatabaseHas('retur', [
            'id' => $retur->id,
            'status' => 'Dibukukan',
            'disetujui_oleh' => $owner->id,
        ]);

        $this->assertEquals(
            $initial->stok_fisik - 100,
            $ingredient->fresh()->stok_fisik
        );

        $this->assertEquals(
            $initial->versi_stok + 1,
            $ingredient->fresh()->versi_stok
        );

        $this->assertDatabaseHas('kartu_stok', [
            'detail_retur_id' => $line->id,
            'bahan_baku_id' => $ingredient->id,
            'jenis' => 'Retur',
            'perubahan' => -100,
            'dicatat_oleh' => $owner->id,
        ]);

        $approved = $this->b13StockSnapshot($ingredient);

        // Persetujuan berulang tidak boleh mengurangi stok lagi.
        $this->postJson('/data/action/approveret', [
            'id' => $retur->id,
        ])->assertUnprocessable();

        $this->assertSame(
            $approved,
            $this->b13StockSnapshot($ingredient)
        );

        // Penggantian melebihi jumlah retur harus ditolak.
        $this->actingAs($warehouse)
            ->postJson('/data/action/replacegoods', [
                'id' => $retur->id,
                'qty' => 101,
                'key' => (string) \Illuminate\Support\Str::uuid(),
            ])->assertUnprocessable();

        $this->assertSame(
            $approved,
            $this->b13StockSnapshot($ingredient)
        );

        // Penggantian sebagian sebanyak 60.
        $replacement = [
            'id' => $retur->id,
            'qty' => 60,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ];

        $this->postJson('/data/action/replacegoods', $replacement)
            ->assertOk();

        $this->assertEquals(
            $initial->stok_fisik - 40,
            $ingredient->fresh()->stok_fisik
        );

        $replacementLine = \App\Models\DetailPenerimaan::where(
            'detail_retur_id', $line->id
        )->firstOrFail();

        $this->assertTrue(
            $replacementLine->returAsal->is($line)
        );

        $this->assertDatabaseHas('kartu_stok', [
            'detail_penerimaan_id' => $replacementLine->id,
            'jenis' => 'Pengganti retur',
            'perubahan' => 60,
            'dicatat_oleh' => $warehouse->id,
        ]);

        $partial = $this->b13StockSnapshot($ingredient);

        // Request yang sama tidak boleh menggandakan stok.
        $this->postJson('/data/action/replacegoods', $replacement)
            ->assertOk();

        $this->assertSame(
            $partial,
            $this->b13StockSnapshot($ingredient)
        );

        // Penggantian melebihi sisa 40 harus ditolak.
        $this->postJson('/data/action/replacegoods', [
            'id' => $retur->id,
            'qty' => 41,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertUnprocessable();

        $this->assertSame(
            $partial,
            $this->b13StockSnapshot($ingredient)
        );

        // Menyelesaikan sisa penggantian.
        $this->postJson('/data/action/replacegoods', [
            'id' => $retur->id,
            'qty' => 40,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertOk();

        $this->assertEquals(
            100,
            \App\Models\DetailPenerimaan::where(
                'detail_retur_id', $line->id
            )->sum('jumlah')
        );

        $this->assertEquals(
            $initial->stok_fisik,
            $ingredient->fresh()->stok_fisik
        );

        $this->assertEquals(
            $initial->versi_stok + 3,
            $ingredient->fresh()->versi_stok
        );

        $complete = $this->b13StockSnapshot($ingredient);

        // Retur sudah diganti seluruhnya.
        $this->postJson('/data/action/replacegoods', [
            'id' => $retur->id,
            'qty' => 1,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertUnprocessable();

        $this->assertSame(
            $complete,
            $this->b13StockSnapshot($ingredient)
        );
    }

    public function test_b13_invalid_return_rolls_back(): void
    {
        [$warehouse, $owner, $ingredient, $po, $detail] =
            $this->b13ReceiptFixture();

        $this->actingAs($warehouse)
            ->postJson('/data/action/return', [
                'source' => $detail->id,
                'qty' => 601,
                'reason' => 'Uji melebihi penerimaan',
            ])->assertOk();

        $retur = \App\Models\Retur::latest('id')->firstOrFail();

        $before = $this->b13StockSnapshot($ingredient);

        // Retur melebihi jumlah penerimaan ditolak saat approval.
        $this->actingAs($owner)
            ->postJson('/data/action/approveret', [
                'id' => $retur->id,
            ])->assertUnprocessable();

        $this->assertSame(
            $before,
            $this->b13StockSnapshot($ingredient)
        );

        $this->assertEquals('Diajukan', $retur->fresh()->status);

        $this->actingAs($warehouse)
            ->postJson('/data/action/return', [
                'source' => $detail->id,
                'qty' => 100,
                'reason' => 'Uji stok tidak mencukupi',
            ])->assertOk();

        $retur = \App\Models\Retur::latest('id')->firstOrFail();

        // Fixture khusus database pengujian:
        // Simulasi seluruh stok sedang dialokasikan.
        $ingredient->update([
            'stok_reservasi' => $ingredient->fresh()->stok_fisik,
        ]);

        $reserved = $this->b13StockSnapshot($ingredient);

        $this->actingAs($owner)
            ->postJson('/data/action/approveret', [
                'id' => $retur->id,
            ])->assertUnprocessable();

        $this->assertSame(
            $reserved,
            $this->b13StockSnapshot($ingredient)
        );

        $this->assertDatabaseHas('retur', [
            'id' => $retur->id,
            'status' => 'Diajukan',
        ]);

        $line = $retur->daftarDetailRetur()->firstOrFail();

        $this->assertDatabaseMissing('kartu_stok', [
            'detail_retur_id' => $line->id,
        ]);
    }


    private function b14CompleteOrder(int $id, User $cashier): void
    {
        $this->actingAs($cashier)->postJson('/data/action/pay', [
            'id' => $id,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertOk();

        foreach (['Antrean', 'Diproses', 'Siap disajikan'] as $status) {
            $this->postJson('/data/action/advance', [
                'id' => $id, 'expected' => $status,
            ])->assertOk();
        }

        $this->assertDatabaseHas('pesanan', [
            'id' => $id, 'status' => 'Selesai',
        ]);
    }

    private function b14OtherCustomer(User $customer): User
    {
        return User::create([
            'role_id' => $customer->role_id,
            'name' => 'Customer B14',
            'email' => 'other-b14@cave.test',
            'password' => \Illuminate\Support\Facades\Hash::make(
                (string) \Illuminate\Support\Str::uuid()
            ),
            'is_active' => true,
        ]);
    }

    public function test_b14_review_validation_and_update(): void
    {
        $customer = User::where('email', 'customer@cave.test')->firstOrFail();
        $cashier = User::where('email', 'cashier@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $other = $this->b14OtherCustomer($customer);

        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();
        $outside = \App\Models\Menu::where('nama', 'Americano')->firstOrFail();

        $id = $this->b12Checkout($customer);
        $data = [
            'id' => $id, 'product' => $menu->id,
            'rating' => 1, 'text' => 'Ulasan B14',
        ];

        // Pesanan belum selesai tidak dapat diberi ulasan.
        $this->postJson('/data/action/review', $data)->assertUnprocessable();
        $this->assertDatabaseCount('ulasan', 0);

        $this->b14CompleteOrder($id, $cashier);

        foreach ([$other, $cashier, $owner] as $user) {
            $this->actingAs($user)
                ->postJson('/data/action/review', $data)->assertForbidden();
        }

        $this->actingAs($customer);

        foreach ([0, 6, 2.5] as $invalid) {
            $this->postJson('/data/action/review',
                array_replace($data, ['rating' => $invalid])
            )->assertUnprocessable();
        }

        $this->postJson('/data/action/review',
            array_replace($data, ['product' => $outside->id])
        )->assertNotFound();

        $this->assertDatabaseCount('ulasan', 0);

        $this->postJson('/data/action/review', $data)->assertOk();

        $line = \Illuminate\Support\Facades\DB::table('detail_pesanan')
            ->where('pesanan_id', $id)
            ->where('menu_id', $menu->id)->firstOrFail();

        $review = \App\Models\Ulasan::where('detail_pesanan_id', $line->id)
            ->firstOrFail();

        $this->assertDatabaseHas('ulasan', [
            'id' => $review->id,
            'detail_pesanan_id' => $line->id,
            'rating' => 1,
            'review' => 'Ulasan B14',
        ]);

        $this->postJson('/data/action/review',
            array_replace($data, ['rating' => 5, 'text' => 'Ulasan diperbarui'])
        )->assertOk();

        $this->assertDatabaseCount('ulasan', 1);
        $this->assertDatabaseHas('ulasan', [
            'id' => $review->id,
            'detail_pesanan_id' => $line->id,
            'rating' => 5,
            'review' => 'Ulasan diperbarui',
        ]);
    }

    public function test_b14_moderation_and_public_rating_data(): void
    {
        $customer = User::where('email', 'customer@cave.test')->firstOrFail();
        $cashier = User::where('email', 'cashier@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $other = $this->b14OtherCustomer($customer);
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $first = $this->b12Checkout($customer);
        $this->b14CompleteOrder($first, $cashier);
        $second = $this->b12Checkout($other);
        $this->b14CompleteOrder($second, $cashier);

        $data = [
            'id' => $first, 'product' => $menu->id,
            'rating' => 1, 'text' => 'Ulasan pertama',
        ];

        $this->actingAs($customer)
            ->postJson('/data/action/review', $data)->assertOk();

        $this->actingAs($other)
            ->postJson('/data/action/review', [
                'id' => $second, 'product' => $menu->id,
                'rating' => 5, 'text' => 'Ulasan kedua',
            ])->assertOk();

        $line = \Illuminate\Support\Facades\DB::table('detail_pesanan')
            ->where('pesanan_id', $first)
            ->where('menu_id', $menu->id)->firstOrFail();

        $review = \App\Models\Ulasan::where('detail_pesanan_id', $line->id)
            ->firstOrFail();

        $this->postJson('/data/action/moderate', [
            'id' => $review->id,
        ])->assertForbidden();

        // Guest hanya menerima ulasan publik, tanpa ID pesanan.
        $this->postJson('/data/logout')->assertOk();
        $this->assertGuest();

        $public = collect($this->getJson('/data/state')
            ->assertOk()->json('reviews'))->where('product', $menu->id);

        $this->assertCount(2, $public);
        $this->assertEquals(3, $public->avg('rating'));

        foreach ($public as $row) {
            $this->assertFalse($row['hidden']);
            $this->assertNull($row['order']);
        }

        $this->actingAs($owner)->postJson('/data/action/moderate', [
            'id' => $review->id,
        ])->assertOk();

        $this->assertDatabaseHas('ulasan', [
            'id' => $review->id,
            'is_visible' => false,
            'dimoderasi_oleh' => $owner->id,
        ]);

        $ownerRow = collect($this->getJson('/data/state')
            ->assertOk()->json('reviews'))->firstWhere('id', $review->id);
        $this->assertTrue($ownerRow['hidden']);

        // Pemilik ulasan boleh mengedit, tetapi tidak membuka moderasi.
        $this->actingAs($customer)->postJson('/data/action/review',
            array_replace($data, ['rating' => 3, 'text' => 'Edit tersembunyi'])
        )->assertOk();

        $own = collect($this->getJson('/data/state')
            ->assertOk()->json('reviews'))->firstWhere('id', $review->id);

        $this->assertTrue($own['hidden']);
        $this->assertEquals($first, $own['order']);
        $this->assertEquals(3, $own['rating']);

        $otherReviews = collect($this->actingAs($other)
            ->getJson('/data/state')->assertOk()->json('reviews'));

        $this->assertNull($otherReviews->firstWhere('id', $review->id));

        $this->postJson('/data/logout')->assertOk();
        $this->assertGuest();

        $public = collect($this->getJson('/data/state')
            ->assertOk()->json('reviews'))->where('product', $menu->id);

        $this->assertCount(1, $public);
        $this->assertEquals(5, $public->avg('rating'));

        // Owner dapat menampilkan kembali ulasan.
        $this->actingAs($owner)->postJson('/data/action/moderate', [
            'id' => $review->id,
        ])->assertOk();

        $this->assertDatabaseHas('ulasan', [
            'id' => $review->id, 'is_visible' => true, 'rating' => 3,
        ]);

        $this->postJson('/data/logout')->assertOk();
        $this->assertGuest();

        $public = collect($this->getJson('/data/state')
            ->assertOk()->json('reviews'))->where('product', $menu->id);

        $this->assertCount(2, $public);
        $this->assertEquals(4, $public->avg('rating'));
        $this->assertDatabaseCount('ulasan', 2);
    }


    public function test_b15_all_role_pages_and_shared_layout(): void
    {
        $pages = [
            'guest' => ['home', 'menu', 'login', 'register'],
            'customer' => ['home', 'menu', 'cart', 'orders', 'account'],
            'cashier' => ['dashboard', 'pos', 'orders', 'account'],
            'warehouse' => ['dashboard', 'inventory', 'procurement', 'account'],
            'owner' => ['dashboard', 'menu', 'inventory', 'procurement',
                'orders', 'reports', 'staff', 'account'],
        ];

        foreach ($pages as $role => $list) {
            if ($role !== 'guest') {
                $this->actingAs(
                    User::where('email', $role.'@cave.test')->firstOrFail()
                );
            }

            foreach ($list as $page) {
                $this->get('/cafe/'.$role.'/'.$page)->assertOk()
                    ->assertSee("data-role='$role'", false)
                    ->assertSee("data-page='$page'", false)
                    ->assertSee('<div id="app"></div>', false)
                    ->assertSee('csrf-token')
                    ->assertSee('/cafe/app.js')
                    ->assertSee('/cafe/styles.css');
            }

            if ($role !== 'guest') {
                foreach ($pages as $target => $targets) {
                    if ($target !== 'guest' && $target !== $role) {
                        foreach ($targets as $page) {
                            $this->get('/cafe/'.$target.'/'.$page)
                                ->assertForbidden();
                        }
                    }
                }
            }
        }
    }

    public function test_b15_transaction_state_is_consistent_across_roles(): void
    {
        $db = \Illuminate\Support\Facades\DB::class;

        $account = fn ($role) =>
            User::where('email', $role.'@cave.test')->firstOrFail();

        $uuid = fn () =>
            (string) \Illuminate\Support\Str::uuid();

        $milk = $db::table('bahan_baku')
            ->where('nama', 'Susu segar')->first();

        $menu = $db::table('menu')
            ->where('nama', 'House Latte')->first();

        $vendor = $db::table('vendor')->first();

        // Pengadaan oleh Gudang.

        $this->actingAs($account('warehouse'))
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$milk->id => 200,
                'c'.$milk->id => 20,
            ])->assertOk();

        $po = $db::table('pengadaan')
            ->latest('id')->first();

        // Persetujuan oleh Owner.

        $this->actingAs($account('owner'))
            ->postJson('/data/action/poapprove', [
                'id' => $po->id,
            ])->assertOk();

        // Penerimaan sebagian oleh Gudang.

        $this->actingAs($account('warehouse'))
            ->postJson('/data/action/receive', [
                'id' => $po->id,
                'q'.$milk->id => 100,
                'key' => $uuid(),
            ])->assertOk();

        // Checkout QRIS latihan oleh Customer.

        $id = $this->actingAs($account('customer'))
            ->postJson('/data/action/checkout', [
                'key' => $uuid(),
                'cart' => [$menu->id => 1],
                'service' => 'Takeaway',
                'payment' => 'QRIS',
            ])->assertOk()->json('order_id');

        $this->assertNotNull($id);

        // Konfirmasi pembayaran dan produksi.

        $this->actingAs($account('cashier'))
            ->postJson('/data/action/pay', [
                'id' => $id,
                'key' => $uuid(),
            ])->assertOk();

        $this->postJson('/data/action/advance', [
            'id' => $id,
            'expected' => 'Antrean',
        ])->assertOk();

        // Konsistensi state pada setiap role.

        foreach ([
            'owner',
            'warehouse',
            'cashier',
            'customer'
        ] as $role) {

            $state = $this->actingAs($account($role))
                ->getJson('/data/state')->assertOk();

            $order = collect($state->json('orders'))
                ->firstWhere('id', $id);

            $purchase = collect($state->json('purchases'))
                ->firstWhere('id', $po->id);

            $ingredient = collect($state->json('ingredients'))
                ->firstWhere('id', $milk->id);

            if ($role === 'warehouse') {
                $this->assertNull($order);
            } else {
                $this->assertNotNull($order);
                $this->assertSame('Diproses', $order['status']);
                $this->assertTrue($order['paid']);
            }

            if (in_array($role, ['warehouse', 'owner'])) {

                $this->assertNotNull($purchase);

                $this->assertSame(
                    'Diterima sebagian',
                    $purchase['status']
                );

                $item = collect($purchase['items'])
                    ->firstWhere('id', $milk->id);

                $this->assertEquals(100, $item['received']);

                $this->assertNotNull($ingredient);

                $this->assertEquals(
                    $milk->stok_fisik - 50,
                    $ingredient['qty']
                );

                $this->assertEquals(
                    0,
                    $ingredient['reserved']
                );

            } else {

                $this->assertSame(
                    [],
                    $state->json('purchases')
                );

                $this->assertSame(
                    [],
                    $state->json('ingredients')
                );

                $this->assertSame(
                    [],
                    $state->json('ledger')
                );
            }
        }

        // Guest tidak memperoleh data transaksi privat.

        $this->postJson('/data/logout')->assertOk();

        $this->getJson('/data/state')->assertOk()
            ->assertJsonPath('orders', [])
            ->assertJsonPath('purchases', [])
            ->assertJsonPath('ingredients', [])
            ->assertJsonPath('ledger', [])
            ->assertJsonPath('profile', null);
    }
}
