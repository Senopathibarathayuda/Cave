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
            config('database.connections.pgsql.database') !== 'sela_test' || !app()->environment('testing') || config('database.connections.pgsql.host') !== 'db' || \Illuminate\Support\Facades\DB::selectOne('SELECT current_database() AS dbname')->dbname !== 'sela_test') {
            throw new \RuntimeException('Gunakan database sela_test.');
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
        $user = \App\Models\User::where('email', 'warehouse@sela.test')->firstOrFail();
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
        $user = \App\Models\User::where('email', 'warehouse@sela.test')->firstOrFail();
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
}
