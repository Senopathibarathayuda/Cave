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
}
