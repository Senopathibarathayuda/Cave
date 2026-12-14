<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('schema.sql')));
    }
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS riwayat_status_pesanan, kartu_stok, penyesuaian_stok, ulasan, refund, pembatalan_pesanan, pembayaran, kebutuhan_bahan_pesanan, detail_pesanan, pesanan, detail_retur, retur, detail_penerimaan, penerimaan, detail_pengadaan, pengadaan, resep_menu, menu, bahan_baku, vendor, kategori_menu, satuan, users, roles');
    }
};
