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

C = Create, R = Read, U = Update, D = Delete.
Tanda - berarti tidak memiliki akses.

| Fitur | Guest | Customer | Kasir | Gudang | Owner |
|---|---|---|---|---|---|
| Registrasi Customer | C | - | - | - | - |
| Profil pribadi | - | RU | RU | RU | RU |
| Katalog aktif | R | R | R | R | R |
| M1 Bahan baku | - | - | - | CRUD | R |
| M2 Menu | R publik | R publik | R publik | R publik | CRUD |
| M3 Satuan | - | - | - | CRUD | R |
| Vendor | - | - | - | CRUD | R |
| Kategori | R | R | R | R | CRUD |
| Resep menu | - | - | - | - | CRUD melalui menu |
| T1 Pengadaan | - | - | - | CR | RU keputusan |
| T2 Penerimaan | - | - | - | CR | R |
| T3 Retur supplier | - | - | - | CR | RU keputusan |
| Penerimaan pengganti | - | - | - | CR | R |
| T4 Pemesanan | - | CR sendiri | CR | - | R |
| Produksi | - | R sendiri | RU | - | R |
| Pembayaran | - | R sendiri | CR | - | R |
| Dana tambahan | - | R sendiri | CR | - | R |
| Pembatalan | - | CR sendiri sebelum bayar | CR | - | RU keputusan |
| Refund | - | R sendiri | CRU | - | RU keputusan |
| T5 Penyesuaian stok | - | - | - | CR | RU keputusan |
| Persediaan | - | - | - | R | R |
| Kartu stok | - | - | - | R | R |
| Ulasan | R publik | R publik, CRU sendiri | R publik | R publik | RU moderasi |
| Akun staf | - | - | - | - | CRU |
| Laporan penjualan | - | - | - | - | R |
| Laporan pengadaan | - | - | - | - | R |
| Laporan persediaan | - | - | - | - | R |

### Ketentuan akses

- Customer hanya dapat mengakses pesanan sendiri.
- Kasir menangani pembayaran dan produksi.
- Gudang menangani pengadaan dan persediaan.
- Owner menangani persetujuan, menu, staf dan laporan.
- Resep dikelola melalui CRUD menu.
- Transaksi tidak memiliki penghapusan langsung.
- Kartu stok berubah melalui service transaksi.
- Hak akses dibatasi status dan kepemilikan.
- RBAC diperiksa oleh middleware dan CafeService.
- CafeState membatasi data berdasarkan role.
- Akses publik berbeda dengan akses resource administrasi.

## Catatan kontribusi aktual

| Anggota | NIM | Bukti commit |
|---|---|---|
| Seno | Belum dikonfirmasi | 44bb103, 2ef0df2 |
| Brilii | Belum dikonfirmasi | 557e7eb, 2c86780 |
| Celsi | Belum dikonfirmasi | 0ef4e3a, f78f6ee |

Seno: pengujian penerimaan dan UI pengadaan.
Brilii: pengujian retur supplier dan ulasan.
Celsi: pengujian CRUD dan konsistensi transaksi.

Nama lengkap dan NIM harus dilengkapi berdasarkan identitas resmi.
S17 dan B14 belum digabungkan ke main saat C15 disusun.
Kontribusi dicatat berdasarkan perubahan nyata, bukan seluruh baseline.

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
