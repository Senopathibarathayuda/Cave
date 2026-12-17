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
| Pengujian | Empat kelas feature test dengan PostgreSQL cave_test |

Interpretasi apakah FK master melalui detail transaksi dianggap memenuhi ketentuan setiap transaksi tetap perlu dikonfirmasi dosen. README memuat pembagian tanggung jawab dan contoh kontribusi berdasarkan commit aktual. NIM belum dikonfirmasi.

## Pemetaan master dan transaksi

| Kode | Modul | Pelaku | Dampak |
|---|---|---|---|
| M1 | Bahan baku | Gudang | CRUD bahan |
| M2 | Menu | Owner | CRUD menu dan resep |
| M3 | Satuan | Gudang | CRUD satuan |
| T1 | Pengadaan | Gudang dan Owner | Dokumen pengadaan |
| T2 | Penerimaan | Gudang | Penambahan stok |
| T3 | Retur supplier | Gudang dan Owner | Pengurangan stok |
| T4 | Pemesanan dan produksi | Customer dan Kasir | Reservasi dan pemakaian stok |
| T5 | Penyesuaian stok | Gudang dan Owner | Koreksi saldo stok |

## Bukti implementasi

| Ketentuan | Lokasi |
|---|---|
| 24 tabel dan 49 foreign key | database/schema.sql |
| ERD | docs/ERD.md |
| Matriks akses | README.md |
| Resource controller | routes/web.php |
| RBAC | RoleMiddleware dan CafeService |
| Transaksi atomik | CafeService::atomic |
| Eloquent | app/Models |
| Query Builder laporan | CafeController::report |
| Blade | resources/views |
| Seeder | database/seeders |
| Pengujian | tests/Feature |

## Pengujian

- CaveFlowTest: integrasi dasar.
- SenoModuleTest: bahan, autentikasi dan pengadaan.
- BriliiModuleTest: menu, pemesanan dan retur.
- CelsiModuleTest: satuan, penyesuaian, refund dan laporan.

Seluruh pengujian menggunakan database cave_test.
Hasil integrasi akhir dicatat setelah benar-benar diuji.
Nama lengkap dan NIM masih membutuhkan konfirmasi anggota.

## Pemeriksaan finalisasi C16

- Instalasi dan akun dummy: README.md.
- ERD: 24 tabel dan 49 foreign key.
- Hak akses: matriks lima role pada README.md.
- Pemetaan M1-M3 dan T1-T5 tersedia.
- Atribusi foto: docs/PHOTO_SOURCES.md.
- Atribusi metode desain: docs/AUDIT_UNSLOP.md.
- Pengungkapan alat bantu: README.md.
- Hasil tes aktual: docs/QA_INTEGRASI.md.
- QRIS latihan bukan pembayaran sungguhan.

Nama lengkap dan NIM belum diverifikasi.
Kesesuaian interpretasi FK master melalui detail
transaksi perlu dikonfirmasi kepada dosen.

Integrasi akhir S18 dan pengujian branch main
belum dilakukan pada tahap penyusunan C16.
