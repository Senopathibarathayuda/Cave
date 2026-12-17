# Cave – Café Management System
Laravel 12, PostgreSQL 16, Blade, CSS dan JavaScript. Desain frontend versi awal dipertahankan dengan nama Cave. Data transaksi berasal dari server; sessionStorage hanya untuk keranjang belum checkout.

## Menjalankan (Windows)
Dari root repository, pastikan Docker Desktop aktif. Jalankan `docker compose up -d --build`, lalu buka http://localhost:8080 setelah aplikasi siap. Gunakan `docker compose ps` untuk memeriksa status dan `docker compose logs --tail=100 app` bila terjadi masalah. Untuk berhenti, jalankan `docker compose stop` (data tetap tersimpan).

Akun berikut adalah akun dummy untuk demo lokal, bukan kredensial produksi.

| Role | Email | Password lokal |
|---|---|---|
| Owner / Super Admin | owner@sela.test | Sela12345! |
| Kasir | cashier@sela.test | Sela12345! |
| Gudang | warehouse@sela.test | Sela12345! |
| Customer | customer@sela.test | Sela12345! |

Guest tidak memerlukan akun. Registrasi publik selalu menjadi customer. Akun di atas hanya untuk development; ubah password sebelum penggunaan nyata. Jangan publikasikan konfigurasi lokal.

## Arsitektur
- app/Models: 24 model dengan fillable dan relasi.
- app/Http/Controllers: login, state, resource CRUD, laporan.
- app/Http/Middleware: RBAC server-side.
- app/Services: transaksi atomik dan proyeksi state per role.
- database/schema.sql: DDL PostgreSQL yang dipanggil migration. Tidak perlu import manual.
- database/seeders: akun, master, resep, saldo awal melalui kartu stok.
- resources/views: layout Blade dan halaman tiap role.
- public/cafe: frontend Cave dan adapter JSON dengan CSRF header.

## Pembagian tanggung jawab (rencana UAS)
| Anggota | Tugas utama | Master | Transaksi |
|---|---|---|---|
| Seno | Repository, autentikasi, RBAC, seeder akun | M1 Bahan baku; vendor pendukung | T1 Pengadaan, T2 Penerimaan |
| Brilii | Layout Blade, Guest, dashboard tiap role | M2 Menu; kategori dan resep pendukung | T3 Retur, T4 Pemesanan/produksi |
| Celsi | Pengujian, Query Builder, README, ERD, Docker | M3 Satuan | T5 Penyesuaian stok |

NIM dan kontribusi aktual dilengkapi anggota sesuai pekerjaan yang benar-benar dilakukan. Repository diawali dengan baseline aplikasi yang sudah ada; perubahan berikutnya dicatat sesuai kontribusi nyata.

ERD: [docs/ERD.md](docs/ERD.md). Pemetaan ketentuan: [docs/UAS.md](docs/UAS.md).

## Matriks akses
| Fitur | Guest | Customer | Kasir | Gudang | Owner |
|---|---|---|---|---|---|
| Katalog & rating publik | R | R | R | R | R |
| Akun pribadi | - | RU | RU | RU | RU |
| Menu, kategori, resep | - | - | - | - | CRUD |
| Bahan, satuan, vendor | - | - | - | CRUD | R |
| Pengadaan | - | - | - | CR | R, keputusan |
| Penerimaan | - | - | - | CR | R |
| Retur, penyesuaian | - | - | - | CR | R, keputusan |
| Pesanan | - | CR sendiri | CRU | - | R |
| Pembayaran | - | R sendiri | CR | - | R |
| Pembatalan | - | C sendiri sebelum bayar | CR | - | R, keputusan |
| Refund | - | R sendiri | CRU | - | R, keputusan |
| Ulasan | R publik | CRU sendiri | R publik | R publik | R, moderasi |
| Akun staf | - | - | - | - | CRU |
| Laporan | - | - | - | - | R |

## Uji
Setelah runtime siap, gunakan `docker compose exec app php artisan route:list`. Buat database tes terpisah dengan `docker compose exec db createdb -U sela sela_test` (sekali saja). Jalankan `docker compose exec -e DB_DATABASE=sela_test -e APP_CONFIG_CACHE=/tmp/cave-test-config.php app php artisan test --filter=SelaFlowTest`. APP_CONFIG_CACHE menghindari cache konfigurasi operasional. Jangan menjalankan RefreshDatabase terhadap database operasional. Tes harus diverifikasi pada lingkungan tim; hasil tidak diklaim lulus sebelum dijalankan.

## Batasan versi integrasi
Pembayaran manual, satu pelunasan per pesanan, tanpa payment gateway atau split payment. Dana tambahan/terlambat dicatat manual secara terpisah dan dapat direfund tanpa mengakui penjualan. Retur vendor mendukung penerimaan pengganti dengan batas kuantitas retur; utang vendor dan pelunasan klaim tidak dicakup. Produksi satu kesatuan pesanan. Penyesuaian stok per bahan; waste memerlukan persetujuan, stok terkendala ditangani melalui pembatalan. Laporan bukan akuntansi lengkap; rekap pengadaan di frontend berdasarkan tanggal dokumen, bukan buku kas vendor. Foto produk memakai Pexels online; hero tersedia lokal. Reservasi kedaluwarsa saat permintaan state/aksi berikutnya (belum scheduler background). Hak akses diterapkan server-side. Belum audit keamanan produksi atau uji konkurensi riil. Data test tidak mewakili bisnis aktual.

## Sumber dan riwayat
Lihat [sumber foto](docs/PHOTO_SOURCES.md), [audit desain](docs/AUDIT_UNSLOP.md) dan [catatan integrasi sebelumnya](docs/QA_INTEGRASI.md). Pertahankan atribusi sumber serta pengungkapan penggunaan alat bantu sesuai ketentuan mata kuliah.

## Docker verification
- Migration successful.
- 39 routes registered.
- Automated tests: 4 passed, 39 assertions.
