# Pemetaan UAS PPLW
Berdasarkan Tugas Project UAS PWBF, halaman 2–4.

| Kebutuhan | Implementasi |
|---|---|
| Laravel dan PostgreSQL | Dockerfile Laravel 12, PostgreSQL 16 melalui Docker |
| CRUD master | Resource controller satuan, bahan, vendor, kategori, menu; UI pencarian/pagination dan larangan hapus jika FK terpakai |
| Relasi Eloquent | Menu-kategori, resep-bahan, user-role, dan relasi header-detail |
| Transaksi | Pengadaan, penerimaan, retur, checkout/produksi, penyesuaian stok; pembayaran/refund dan rating sebagai pendukung |
| Persetujuan dua role | Gudang mengajukan, Owner memutuskan |
| Header-detail atomik | CafeService::atomic menggunakan DB::transaction; referensi master terdapat pada header/detail sesuai model bisnis |
| Query Builder | CafeController::report, join dan groupBy untuk rekap |
| Migration dan seeder | database/migrations dan database/seeders |
| Layout Blade | resources/views/layouts dan halaman extends |
| Auth, CSRF, RBAC | Laravel Auth, session, header CSRF, RoleMiddleware, pemeriksaan kepemilikan pesanan |
| Pengujian | tests/Feature/SelaFlowTest.php; perlu dijalankan dengan PostgreSQL |

Interpretasi apakah FK master melalui detail transaksi dianggap memenuhi ketentuan setiap transaksi tetap perlu dikonfirmasi dosen. Pembagian pekerjaan README berupa usulan, bukan catatan kontribusi yang sudah terjadi. NIM belum diberikan.
