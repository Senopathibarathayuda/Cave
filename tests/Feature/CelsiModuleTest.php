<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

class CelsiModuleTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function beforeRefreshingDatabase()
    {
        if (config('database.default') !== 'pgsql' ||
            config('database.connections.pgsql.database') !== 'cave_test' || !app()->environment('testing') || config('database.connections.pgsql.host') !== 'db' || \Illuminate\Support\Facades\DB::selectOne('SELECT current_database() AS dbname')->dbname !== 'cave_test') {
            throw new \RuntimeException('Gunakan database cave_test.');
        }
    }

    public function test_all_application_tables_exist(): void
    {
        $tables = [
            'roles', 'users', 'satuan', 'kategori_menu',
            'vendor', 'bahan_baku', 'menu', 'resep_menu',
            'pengadaan', 'detail_pengadaan', 'penerimaan',
            'detail_penerimaan', 'retur', 'detail_retur',
            'pesanan', 'detail_pesanan',
            'kebutuhan_bahan_pesanan', 'pembayaran',
            'pembatalan_pesanan', 'refund', 'ulasan',
            'penyesuaian_stok', 'kartu_stok',
            'riwayat_status_pesanan'
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertTrue(Schema::hasColumn($table, 'id'));
        }
    }

    public function test_migration_foreign_keys(): void
    {
        $relations = [
            ['users', 'role_id', 'roles'],
            ['bahan_baku', 'satuan_id', 'satuan'],
            ['menu', 'kategori_menu_id', 'kategori_menu'],
            ['detail_pesanan', 'pesanan_id', 'pesanan'],
            ['detail_penerimaan', 'detail_retur_id', 'detail_retur']
        ];

        foreach ($relations as [$table, $column, $parent]) {
            $keys = collect(Schema::getForeignKeys($table));

            $this->assertTrue($keys->contains(
                fn ($key) => $key['columns'] === [$column]
                    && $key['foreign_table'] === $parent
            ));
        }
    }

    public function test_unit_ingredient_relationship(): void
    {
        $units = [
            'g' => ['Biji kopi', 'Gula aren', 'Matcha'],
            'ml' => ['Susu segar', 'Air mineral'],
            'pcs' => ['Croissant']
        ];

        foreach ($units as $name => $ingredients) {
            $unit = \App\Models\Satuan::where('nama', $name)->firstOrFail();

            $this->assertEqualsCanonicalizing(
                $ingredients,
                $unit->daftarBahanBaku->pluck('nama')->all()
            );

            foreach ($unit->daftarBahanBaku as $ingredient) {
                $this->assertEquals($unit->id, $ingredient->satuan_id);
                $this->assertTrue($ingredient->satuan->is($unit));
            }
        }
    }

    public function test_unit_crud_and_search(): void
    {
        $user = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $this->actingAs($user);

        $id = $this->postJson('/data/unit', [
            'name' => 'Liter'
        ])->assertOk()->json('id');

        $this->assertDatabaseHas('satuan', [
            'id' => $id, 'nama' => 'Liter'
        ]);

        $this->putJson('/data/unit/'.$id, [
            'name' => 'Kiloliter'
        ])->assertOk();

        $this->getJson('/data/unit?q=Kiloliter')
            ->assertOk()
            ->assertJsonPath('data.0.nama', 'Kiloliter');

        $this->deleteJson('/data/unit/'.$id)->assertOk();
        $this->assertDatabaseMissing('satuan', ['id' => $id]);

        for ($i = 1; $i <= 9; $i++) {
            $this->postJson('/data/unit', [
                'name' => 'C06 Unit '.$i
            ])->assertOk();
        }

        $this->getJson('/data/unit?q=C06')
            ->assertOk()
            ->assertJsonCount(8, 'data')
            ->assertJsonPath('total', 9);
    }

    public function test_unit_validation_and_delete_protection(): void
    {
        $user = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $this->actingAs($user);

        foreach (['', str_repeat('A', 41)] as $name) {
            $this->postJson('/data/unit', ['name' => $name])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('name');
        }

        $this->postJson('/data/unit', ['name' => 'g'])
            ->assertUnprocessable();

        $unit = \App\Models\Satuan::where('nama', 'g')->firstOrFail();

        $this->putJson('/data/unit/'.$unit->id, [
            'name' => str_repeat('A', 41)
        ])->assertUnprocessable();

        $this->deleteJson('/data/unit/'.$unit->id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('satuan', ['id' => $unit->id]);
    }

    public function test_stock_adjustment_relationships(): void
    {
        $adjustments = \App\Models\PenyesuaianStok::where(
            'jenis', 'Saldo awal'
        )->get();

        $this->assertNotEmpty($adjustments);

        foreach ($adjustments as $adjustment) {
            $this->assertNotNull($adjustment->bahan);
            $this->assertEquals('Dibukukan', $adjustment->status);

            $creator = $adjustment->dibuat_oleh()->firstOrFail();
            $approver = $adjustment->disetujui_oleh()->firstOrFail();

            $this->assertEquals('warehouse', $creator->role->nama);
            $this->assertEquals('owner', $approver->role->nama);
            $this->assertCount(1, $adjustment->daftarKartuStok);

            $this->assertTrue(
                $adjustment->bahan->daftarPenyesuaianStok
                    ->contains($adjustment)
            );
        }
    }

    public function test_initial_stock_ledger_consistency(): void
    {
        $entries = \App\Models\KartuStok::where(
            'jenis', 'Saldo awal'
        )->get();

        $this->assertNotEmpty($entries);

        foreach ($entries as $entry) {
            $adjustment = $entry->penyesuaian_stok()->firstOrFail();
            $ingredient = $entry->bahan;

            $this->assertEquals($adjustment->bahan_baku_id, $ingredient->id);
            $this->assertEquals($adjustment->jumlah, $entry->perubahan);
            $this->assertEquals($ingredient->stok_fisik, $entry->saldo);
            $this->assertEquals($ingredient->nilai_persediaan, $entry->nilai_saldo);
            $this->assertEquals($adjustment->disetujui_oleh, $entry->dicatat_oleh);

            $this->assertGreaterThan(
                $adjustment->versi_stok, $ingredient->versi_stok
            );

            $this->assertTrue(
                $ingredient->daftarKartuStok->contains($entry)
            );
        }
    }

    public function test_stock_adjustment_requests(): void
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        $user = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $ingredient = $db->table('bahan_baku')->first();
        $ledgerCount = $db->table('kartu_stok')->count();

        $newId = $db->table('bahan_baku')->insertGetId([
            'nama' => 'Bahan Saldo Awal Test',
            'satuan_id' => $ingredient->satuan_id
        ]);

        $this->actingAs($user);

        foreach (['Waste', 'Opname surplus', 'Opname minus', 'Saldo awal'] as $type) {
            $id = $type === 'Saldo awal' ? $newId : $ingredient->id;
            $before = $db->table('bahan_baku')->find($id);

            $this->postJson('/data/action/adjust', [
                'ingredient' => $id,
                'type' => $type,
                'qty' => 5,
                'cost' => 100,
                'reason' => 'Pengujian penyesuaian stok'
            ])->assertOk();

            $this->assertDatabaseHas('penyesuaian_stok', [
                'bahan_baku_id' => $id,
                'dibuat_oleh' => $user->id,
                'jenis' => $type,
                'jumlah' => 5,
                'status' => 'Diajukan',
                'disetujui_oleh' => null
            ]);

            $after = $db->table('bahan_baku')->find($id);
            $this->assertEquals($before, $after);
        }

        $this->assertDatabaseCount('kartu_stok', $ledgerCount);
    }

    public function test_invalid_stock_adjustment_is_rejected(): void
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        $ingredient = $db->table('bahan_baku')->first();
        $count = $db->table('penyesuaian_stok')->count();

        $data = [
            'ingredient' => $ingredient->id,
            'type' => 'Waste',
            'qty' => 5,
            'cost' => 100,
            'reason' => 'Bahan rusak'
        ];

        $user = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $this->actingAs($user);

        foreach ([
            ['qty' => 0],
            ['qty' => -5],
            ['cost' => -100],
            ['reason' => ''],
            ['type' => 'Invalid']
        ] as $invalid) {
            $this->postJson('/data/action/adjust', array_replace($data, $invalid))
                ->assertUnprocessable();
        }

        foreach (['customer', 'cashier', 'owner'] as $role) {
            $user = \App\Models\User::where('email', $role.'@cave.test')->firstOrFail();

            $this->actingAs($user)
                ->postJson('/data/action/adjust', $data)
                ->assertForbidden();
        }

        $this->assertDatabaseCount('penyesuaian_stok', $count);
        $this->assertEquals($ingredient, $db->table('bahan_baku')->find($ingredient->id));
    }

    public function test_stock_adjustment_approval(): void
    {
        $db = \Illuminate\Support\Facades\DB::class;
        $warehouse = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $b = $db::table('bahan_baku')->where('nama', 'Biji kopi')->first();

        $this->actingAs($warehouse)
            ->postJson('/data/action/adjust', [
                'ingredient' => $b->id,
                'type' => 'Waste',
                'qty' => 10,
                'cost' => 0,
                'reason' => 'Bahan rusak'
            ])->assertOk();

        $id = $db::table('penyesuaian_stok')->latest('id')->value('id');

        $this->postJson('/data/action/approveadj', ['id' => $id])
            ->assertForbidden();

        $this->actingAs($owner)
            ->postJson('/data/action/approveadj', ['id' => $id])
            ->assertOk();

        $this->assertDatabaseHas('penyesuaian_stok', [
            'id' => $id,
            'status' => 'Dibukukan',
            'disetujui_oleh' => $owner->id
        ]);

        $this->assertDatabaseHas('kartu_stok', [
            'penyesuaian_stok_id' => $id,
            'perubahan' => -10,
            'saldo' => $b->stok_fisik - 10
        ]);

        $this->postJson('/data/action/approveadj', ['id' => $id])
            ->assertUnprocessable();

        $this->assertEquals(
            $b->stok_fisik - 10,
            $db::table('bahan_baku')->find($b->id)->stok_fisik
        );

        $this->assertEquals(1, $db::table('kartu_stok')
            ->where('penyesuaian_stok_id', $id)->count());
    }

    public function test_stock_adjustment_rejection_and_limits(): void
    {
        $db = \Illuminate\Support\Facades\DB::class;
        $warehouse = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $b = $db::table('bahan_baku')->where('nama', 'Biji kopi')->first();

        $cases = [
            ['Waste', 10],
            ['Waste', $b->stok_fisik + 1],
            ['Saldo awal', 100]
        ];

        foreach ($cases as $i => [$type, $qty]) {
            $this->actingAs($warehouse)
                ->postJson('/data/action/adjust', [
                    'ingredient' => $b->id,
                    'type' => $type,
                    'qty' => $qty,
                    'cost' => 180,
                    'reason' => 'Pengujian penyesuaian stok'
                ])->assertOk();

            $id = $db::table('penyesuaian_stok')->latest('id')->value('id');
            $this->actingAs($owner);

            if ($i > 0) {
                $this->postJson('/data/action/approveadj', ['id' => $id])
                    ->assertUnprocessable();
            }

            $this->postJson('/data/action/rejectadj', ['id' => $id])
                ->assertOk();

            $this->assertDatabaseHas('penyesuaian_stok', [
                'id' => $id,
                'status' => 'Ditolak'
            ]);

            $this->assertDatabaseMissing('kartu_stok', [
                'penyesuaian_stok_id' => $id
            ]);

            $this->assertEquals($b->stok_fisik,
                $db::table('bahan_baku')->find($b->id)->stok_fisik);
        }
    }

    public function test_refund_workflow_and_payment_limits(): void
    {
        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();
        $cashier = \App\Models\User::where('email', 'cashier@cave.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $id = $this->actingAs($customer)
            ->postJson('/data/action/checkout', [
                'key' => (string) \Illuminate\Support\Str::uuid(),
                'cart' => [$menu->id => 1],
                'service' => 'Takeaway',
                'payment' => 'Tunai'
            ])->assertOk()->json('order_id');

        $this->actingAs($cashier)
            ->postJson('/data/action/pay', [
                'id' => $id,
                'key' => (string) \Illuminate\Support\Str::uuid()
            ])->assertOk();

        $payment = \App\Models\Pembayaran::where('pesanan_id', $id)->firstOrFail();

        $data = [
            'id' => $id,
            'payment_id' => $payment->id,
            'qty' => 10000,
            'reason' => 'Refund pelanggan'
        ];

        $this->postJson('/data/action/refund', $data)
            ->assertUnprocessable();

        $this->postJson('/data/action/cancel', [
            'id' => $id,
            'reason' => 'Pesanan dibatalkan'
        ])->assertOk();

        $this->actingAs($owner)
            ->postJson('/data/action/cancelapprove', [
                'id' => $id
            ])->assertOk();

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'status' => 'Dibatalkan'
        ]);

        $this->actingAs($customer)
            ->postJson('/data/action/refund', $data)
            ->assertForbidden();

        $this->actingAs($cashier);

        $this->postJson('/data/action/refund',
            array_replace($data, ['qty' => $payment->nominal + 1])
        )->assertUnprocessable();

        $this->postJson('/data/action/refund', $data)->assertOk();

        $refund = \App\Models\Refund::where('pembayaran_id', $payment->id)
            ->latest('id')->firstOrFail();

        $request = ['id' => $id, 'refund_id' => $refund->id];

        $this->postJson('/data/action/refund', $data)
            ->assertUnprocessable();

        $this->postJson('/data/action/refundapprove', $request)
            ->assertForbidden();

        $this->actingAs($owner)
            ->postJson('/data/action/refundreject', $request)
            ->assertOk();

        $this->assertEquals('Ditolak', $refund->fresh()->status);

        $this->actingAs($cashier)
            ->postJson('/data/action/refund', $data)
            ->assertOk();

        $refund = \App\Models\Refund::where('pembayaran_id', $payment->id)
            ->latest('id')->firstOrFail();

        $request['refund_id'] = $refund->id;

        $this->postJson('/data/action/refundpost', $request)
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->postJson('/data/action/refundapprove', $request)
            ->assertOk();

        $this->assertEquals('Disetujui', $refund->fresh()->status);

        $this->actingAs($cashier)
            ->postJson('/data/action/refundpost', $request)
            ->assertOk();

        $this->assertDatabaseHas('refund', [
            'id' => $refund->id,
            'nominal' => 10000,
            'status' => 'Dikembalikan',
            'disetujui_oleh' => $owner->id,
            'diproses_oleh' => $cashier->id
        ]);

        $this->postJson('/data/action/refundpost', $request)
            ->assertUnprocessable();

        $this->postJson('/data/action/refund',
            array_replace($data, [
                'qty' => $payment->nominal - 10000 + 1
            ])
        )->assertUnprocessable();

        $this->assertEquals(10000,
            \App\Models\Refund::where('pembayaran_id', $payment->id)
                ->where('status', 'Dikembalikan')->sum('nominal')
        );
    }

    public function test_sales_report_calculation(): void
    {
        $cashier = \App\Models\User::where('email', 'cashier@cave.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $menu = \App\Models\Menu::where('nama', 'House Latte')->firstOrFail();

        $this->actingAs($cashier);

        $id = $this->postJson('/data/action/checkout', [
            'key' => (string) \Illuminate\Support\Str::uuid(),
            'cart' => [$menu->id => 2],
            'service' => 'Takeaway',
            'payment' => 'Tunai'
        ])->assertOk()->json('order_id');

        $this->postJson('/data/action/pay', [
            'id' => $id,
            'key' => (string) \Illuminate\Support\Str::uuid()
        ])->assertOk();

        foreach (['Antrean', 'Diproses', 'Siap disajikan'] as $status) {
            $this->postJson('/data/action/advance', [
                'id' => $id,
                'expected' => $status
            ])->assertOk();
        }

        $payment = \Illuminate\Support\Facades\DB::table('pembayaran')
            ->where('pesanan_id', $id)->first();

        $this->postJson('/data/action/refund', [
            'id' => $id,
            'payment_id' => $payment->id,
            'qty' => 5000,
            'reason' => 'Refund test'
        ])->assertOk();

        $refund = \Illuminate\Support\Facades\DB::table('refund')
            ->where('pembayaran_id', $payment->id)->first();

        $data = ['id' => $id, 'refund_id' => $refund->id];

        $this->actingAs($owner)
            ->postJson('/data/action/refundapprove', $data)
            ->assertOk();

        $this->actingAs($cashier)
            ->postJson('/data/action/refundpost', $data)
            ->assertOk();

        $report = $this->actingAs($owner)
            ->getJson('/data/report')
            ->assertOk();

        $this->assertEquals(56000, $report->json('gross'));
        $this->assertEquals(5000, $report->json('refund'));
        $this->assertEquals(12480, $report->json('cost'));
        $this->assertEquals(51000, $report->json('net'));
        $this->assertEquals(38520, $report->json('margin'));
        $this->assertEquals('House Latte', $report->json('menu.0.name'));
        $this->assertEquals(2, $report->json('menu.0.qty'));

        $date = now()->toDateString();

        $this->getJson('/data/report?from='.$date.'&to='.$date)
            ->assertOk()
            ->assertJsonPath('gross', 56000);

        $yesterday = now()->subDay()->toDateString();

        $this->getJson('/data/report?to='.$yesterday)
            ->assertOk()
            ->assertJsonPath('gross', 0)
            ->assertJsonPath('refund', 0);
    }

    public function test_sales_report_validation_and_access(): void
    {
        $this->getJson('/data/report')->assertUnauthorized();

        foreach (['customer', 'cashier', 'warehouse'] as $role) {
            $user = \App\Models\User::where(
                'email', $role.'@cave.test'
            )->firstOrFail();

            $this->actingAs($user)
                ->getJson('/data/report')
                ->assertForbidden();
        }

        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $this->actingAs($owner);

        $this->getJson('/data/report?from=invalid')
            ->assertUnprocessable();

        $this->getJson('/data/report?from=2026-12-15&to=2026-12-01')
            ->assertUnprocessable();

        $this->getJson('/data/report')
            ->assertOk()
            ->assertJsonPath('gross', 0)
            ->assertJsonPath('net', 0);
    }

    public function test_procurement_report_data(): void
    {
        $warehouse = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();

        $this->actingAs($warehouse)
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$ingredient->id => 1000,
                'c'.$ingredient->id => 20
            ])->assertOk();

        $po = \App\Models\Pengadaan::latest('id')->firstOrFail();

        $this->actingAs($owner)
            ->postJson('/data/action/poapprove', [
                'id' => $po->id
            ])->assertOk();

        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', [
                'id' => $po->id,
                'q'.$ingredient->id => 600,
                'key' => (string) \Illuminate\Support\Str::uuid()
            ])->assertOk();

        $state = $this->actingAs($owner)
            ->getJson('/data/state')->assertOk();

        $purchase = collect($state->json('purchases'))
            ->firstWhere('id', $po->id);

        $this->assertNotNull($purchase);
        $this->assertEquals($vendor->id, $purchase['vendor']);
        $this->assertEquals('Diterima sebagian', $purchase['status']);
        $this->assertNotEmpty($purchase['date']);

        $items = collect($purchase['items']);

        $this->assertCount(1, $items);
        $this->assertEquals(1000, $items->sum('qty'));
        $this->assertEquals(600, $items->sum('received'));

        $planned = $items->sum(fn ($i) => $i['qty'] * $i['cost']);
        $received = $items->sum(fn ($i) => $i['received'] * $i['cost']);

        $this->assertEquals(20000, $planned);
        $this->assertEquals(12000, $received);
    }

    public function test_inventory_report_matches_stock_ledger(): void
    {
        $warehouse = \App\Models\User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $ingredient = \App\Models\BahanBaku::where('nama', 'Susu segar')->firstOrFail();

        $initial = $ingredient->stok_fisik;

        $this->actingAs($warehouse)
            ->postJson('/data/action/adjust', [
                'ingredient' => $ingredient->id,
                'type' => 'Waste',
                'qty' => 50,
                'cost' => 0,
                'reason' => 'Bahan rusak'
            ])->assertOk();

        $adjustment = \App\Models\PenyesuaianStok::latest('id')->firstOrFail();

        $this->actingAs($owner)
            ->postJson('/data/action/approveadj', [
                'id' => $adjustment->id
            ])->assertOk();

        $state = $this->getJson('/data/state')->assertOk();

        $stock = collect($state->json('ingredients'))
            ->firstWhere('id', $ingredient->id);

        $ledger = collect($state->json('ledger'))
            ->firstWhere('id', $ingredient->id);

        $this->assertNotNull($stock);
        $this->assertNotNull($ledger);
        $this->assertEquals('Waste', $ledger['reason']);
        $this->assertEquals(-50, $ledger['delta']);
        $this->assertEquals($initial - 50, $ledger['balance']);
        $this->assertEquals($ledger['balance'], $stock['qty']);
        $this->assertEquals($ingredient->fresh()->stok_fisik, $stock['qty']);
        $this->assertNotEmpty($ledger['date']);

        $customer = \App\Models\User::where('email', 'customer@cave.test')->firstOrFail();

        $this->actingAs($customer)
            ->getJson('/data/state')
            ->assertOk()
            ->assertJsonPath('ledger', [])
            ->assertJsonPath('purchases', [])
            ->assertJsonPath('ingredients', []);
    }

    public function test_category_crud_pagination_and_protection(): void
    {
        $owner = \App\Models\User::where('email', 'owner@cave.test')->firstOrFail();
        $this->actingAs($owner);

        for ($i = 1; $i <= 9; $i++) {
            $this->postJson('/data/category', [
                'name' => 'C13 Category '.$i
            ])->assertOk();
        }

        $this->getJson('/data/category?q=C13')
            ->assertOk()
            ->assertJsonCount(8, 'data')
            ->assertJsonPath('total', 9);

        $this->getJson('/data/category?q=C13&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $category = \App\Models\KategoriMenu::where(
            'nama', 'C13 Category 1'
        )->firstOrFail();

        $url = '/data/category/'.$category->id;

        $this->putJson($url, ['name' => 'C13 Updated'])
            ->assertOk();

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('nama', 'C13 Updated');

        $this->postJson('/data/category', [
            'name' => 'c13 updated'
        ])->assertUnprocessable();

        $this->postJson('/data/category', [
            'name' => ''
        ])->assertUnprocessable();

        $this->deleteJson($url)->assertOk();
        $this->getJson($url)->assertNotFound();

        $menu = \App\Models\Menu::firstOrFail();

        $this->deleteJson('/data/category/'.$menu->kategori_menu_id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('kategori_menu', [
            'id' => $menu->kategori_menu_id
        ]);
    }

    public function test_master_resource_access_permissions(): void
    {
        $resources = [
            'category' => ['kategori_menu', 'owner'],
            'menu' => ['menu', 'owner'],
            'ingredient' => ['bahan_baku', 'warehouse'],
            'unit' => ['satuan', 'warehouse'],
            'vendor' => ['vendor', 'warehouse']
        ];

        foreach ($resources as $resource => [$table, $allowed]) {
            $url = '/data/'.$resource;

            $this->getJson($url)->assertUnauthorized();

            $this->postJson($url, [
                'name' => 'Blocked'
            ])->assertUnauthorized();
        }

        foreach (['owner', 'warehouse', 'cashier', 'customer'] as $role) {
            $user = \App\Models\User::where(
                'email', $role.'@cave.test'
            )->firstOrFail();

            $this->actingAs($user);

            foreach ($resources as $resource => [$table, $allowed]) {
                $id = \Illuminate\Support\Facades\DB::table($table)->value('id');
                $url = '/data/'.$resource;
                $status = $role === $allowed ? 200 : 403;

                $this->getJson($url)->assertStatus($status);
                $this->getJson($url.'/'.$id)->assertStatus($status);

                if ($role !== $allowed) {
                    $this->postJson($url, [
                        'name' => 'Blocked'
                    ])->assertForbidden();

                    $this->putJson($url.'/'.$id, [
                        'name' => 'Blocked'
                    ])->assertForbidden();

                    $this->deleteJson($url.'/'.$id)->assertForbidden();

                    $this->assertDatabaseHas($table, ['id' => $id]);
                    $this->assertDatabaseMissing($table, ['nama' => 'Blocked']);
                }
            }
        }
    }


    public function test_c14_integrated_stock_refund_and_report(): void
    {
        $db = \Illuminate\Support\Facades\DB::class;

        $account = fn ($role) =>
            \App\Models\User::where(
                'email', $role.'@cave.test'
            )->firstOrFail();

        $uuid = fn () =>
            (string) \Illuminate\Support\Str::uuid();

        $warehouse = $account('warehouse');
        $owner = $account('owner');
        $cashier = $account('cashier');
        $customer = $account('customer');

        $milk = $db::table('bahan_baku')
            ->where('nama', 'Susu segar')->first();

        $menu = $db::table('menu')
            ->where('nama', 'House Latte')->first();

        $vendor = $db::table('vendor')->first();

        $stock = fn () =>
            $db::table('bahan_baku')->find($milk->id);

        $ledger = fn () =>
            $db::table('kartu_stok')
                ->where('bahan_baku_id', $milk->id);

        $initialCount = $ledger()->count();

        // Pengadaan dan penerimaan bahan baku.
        $this->actingAs($warehouse)
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$milk->id => 200,
                'c'.$milk->id => 20,
            ])->assertOk();

        $po = $db::table('pengadaan')
            ->latest('id')->first();

        $this->actingAs($owner)
            ->postJson('/data/action/poapprove', [
                'id' => $po->id,
            ])->assertOk();

        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', [
                'id' => $po->id,
                'q'.$milk->id => 200,
                'key' => $uuid(),
            ])->assertOk();

        $this->assertEquals(
            $milk->stok_fisik + 200,
            $stock()->stok_fisik
        );

        // Pengajuan penyesuaian sebelum produksi.
        $adjust = [
            'ingredient' => $milk->id,
            'type' => 'Waste',
            'qty' => 50,
            'cost' => 0,
            'reason' => 'Uji integrasi C14',
        ];

        $this->postJson('/data/action/adjust', $adjust)
            ->assertOk();

        $stale = $db::table('penyesuaian_stok')
            ->latest('id')->value('id');

        // Checkout dan reservasi bahan.
        $id = $this->actingAs($customer)
            ->postJson('/data/action/checkout', [
                'key' => $uuid(),
                'cart' => [$menu->id => 2],
                'service' => 'Takeaway',
                'payment' => 'Tunai',
            ])->assertOk()->json('order_id');

        $this->assertEquals(
            300,
            $stock()->stok_reservasi
        );

        // Pembayaran dan produksi.
        $this->actingAs($cashier)
            ->postJson('/data/action/pay', [
                'id' => $id,
                'key' => $uuid(),
            ])->assertOk();

        foreach ([
            'Antrean',
            'Diproses',
            'Siap disajikan'
        ] as $status) {
            $this->postJson('/data/action/advance', [
                'id' => $id,
                'expected' => $status,
            ])->assertOk();
        }

        $this->assertEquals(
            $milk->stok_fisik - 100,
            $stock()->stok_fisik
        );

        $this->assertEquals(
            0,
            $stock()->stok_reservasi
        );

        // Penyesuaian lama harus ditolak karena versi stok berubah.
        $before = $stock();

        $this->actingAs($owner)
            ->postJson('/data/action/approveadj', [
                'id' => $stale,
            ])->assertUnprocessable();

        $this->assertEquals($before, $stock());

        $this->assertDatabaseMissing('kartu_stok', [
            'penyesuaian_stok_id' => $stale,
        ]);

        $this->assertDatabaseHas('penyesuaian_stok', [
            'id' => $stale,
            'status' => 'Diajukan',
        ]);

        $this->postJson('/data/action/rejectadj', [
            'id' => $stale,
        ])->assertOk();

        // Pengajuan ulang dengan versi stok terbaru.
        $this->actingAs($warehouse)
            ->postJson('/data/action/adjust', $adjust)
            ->assertOk();

        $fresh = $db::table('penyesuaian_stok')
            ->latest('id')->value('id');

        $this->actingAs($owner)
            ->postJson('/data/action/approveadj', [
                'id' => $fresh,
            ])->assertOk();

        $this->assertDatabaseHas('kartu_stok', [
            'penyesuaian_stok_id' => $fresh,
            'jenis' => 'Waste',
            'perubahan' => -50,
        ]);

        // Konsistensi stok fisik, nilai dan ledger.
        $this->assertEquals(
            $milk->stok_fisik - 150,
            $stock()->stok_fisik
        );

        $this->assertEquals(
            $milk->nilai_persediaan - 3000,
            $stock()->nilai_persediaan
        );

        $this->assertEquals(
            $milk->versi_stok + 3,
            $stock()->versi_stok
        );

        $this->assertEquals(
            $initialCount + 3,
            $ledger()->count()
        );

        $this->assertEquals(
            $stock()->stok_fisik,
            $ledger()->sum('perubahan')
        );

        $this->assertEquals(
            $stock()->nilai_persediaan,
            $ledger()->sum('perubahan_nilai')
        );

        // Refund tidak boleh mengembalikan bahan yang telah digunakan.
        $payment = $db::table('pembayaran')
            ->where('pesanan_id', $id)->first();

        $beforeRefund = $stock();

        $this->actingAs($cashier)
            ->postJson('/data/action/refund', [
                'id' => $id,
                'payment_id' => $payment->id,
                'qty' => 5000,
                'reason' => 'Uji refund C14',
            ])->assertOk();

        $refund = $db::table('refund')
            ->where('pembayaran_id', $payment->id)
            ->latest('id')->first();

        $payload = [
            'id' => $id,
            'refund_id' => $refund->id,
        ];

        $this->actingAs($owner)
            ->postJson('/data/action/refundapprove', $payload)
            ->assertOk();

        $this->actingAs($cashier)
            ->postJson('/data/action/refundpost', $payload)
            ->assertOk();

        $this->assertDatabaseHas('refund', [
            'id' => $refund->id,
            'status' => 'Dikembalikan',
        ]);

        $this->assertEquals(
            $beforeRefund,
            $stock()
        );

        $this->assertEquals(
            $initialCount + 3,
            $ledger()->count()
        );

        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'status' => 'Selesai',
        ]);

        // Verifikasi laporan setelah transaksi terintegrasi.
        $report = $this->actingAs($owner)
            ->getJson('/data/report')->assertOk();

        $this->assertEquals(56000, $report->json('gross'));
        $this->assertEquals(5000, $report->json('refund'));
        $this->assertEquals(12480, $report->json('cost'));
        $this->assertEquals(51000, $report->json('net'));
        $this->assertEquals(38520, $report->json('margin'));
    }
}
