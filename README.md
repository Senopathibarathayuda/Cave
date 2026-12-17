# Cave – Café Management System
Laravel 12, PostgreSQL 16, Blade, CSS dan JavaScript. Desain frontend versi awal dipertahankan dengan nama Cave. Data transaksi berasal dari server; sessionStorage hanya untuk keranjang belum checkout.

## Menjalankan (Windows)
Dari root repository, pastikan Docker Desktop aktif. Jalankan `docker compose up -d --build`, lalu buka http://localhost:8080 setelah aplikasi siap. Gunakan `docker compose ps` untuk memeriksa status dan `docker compose logs --tail=100 app` bila terjadi masalah. Untuk berhenti, jalankan `docker compose stop` (data tetap tersimpan).

Akun berikut adalah akun dummy untuk demo lokal, bukan kredensial produksi.

| Role | Email | Password lokal |
|---|---|---|
| Owner / Super Admin | owner@cave.test | Cave12345! |
| Kasir | cashier@cave.test | Cave12345! |
| Gudang | warehouse@cave.test | Cave12345! |
| Customer | customer@cave.test | Cave12345! |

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

## Pembagian tanggung jawab UAS
| Anggota | Tugas utama | Master | Transaksi |
|---|---|---|---|
| Seno | Repository, autentikasi, RBAC, seeder akun | M1 Bahan baku; vendor pendukung | T1 Pengadaan, T2 Penerimaan |
| Brilii | Layout Blade, Guest, dashboard tiap role | M2 Menu; kategori dan resep pendukung | T3 Retur, T4 Pemesanan/produksi |
| Celsi | Pengujian, Query Builder, README, ERD, Docker | M3 Satuan | T5 Penyesuaian stok |

Nama lengkap dan NIM wajib dikonfirmasi anggota. Contoh kontribusi aktual dicatat di bagian Catatan kontribusi. Repository diawali dengan baseline aplikasi yang sudah ada; perubahan berikutnya dicatat sesuai kontribusi nyata.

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
| Brilii | Belum dikonfirmasi | 557e7eb, 2c86780, cea8d84 |
| Celsi | Belum dikonfirmasi | 0ef4e3a, f78f6ee, e521973 |

Seno: pengujian penerimaan dan UI pengadaan.
Brilii: pengujian retur supplier dan ulasan.
Celsi: pengujian CRUD dan konsistensi transaksi.

Nama lengkap dan NIM harus dilengkapi berdasarkan identitas resmi.
S17, B14, C15 dan B15 telah terintegrasi pada branch Celsi saat C16 disusun. Merge akhir ke main masih menunggu S18.
Kontribusi dicatat berdasarkan perubahan nyata, bukan seluruh baseline.

## Uji

Gunakan Docker Desktop dari root repository.

- docker compose up -d --build
- docker compose ps
- docker compose exec app php artisan route:list
- docker compose exec app php artisan migrate:status

Pengujian regresi dijalankan melalui launcher anggota
dengan pilihan TEST.

Launcher memeriksa konfigurasi Laravel, memastikan
database PostgreSQL cave_test tersedia, dan menjalankan
empat kelas feature test.

- CaveFlowTest
- SenoModuleTest
- BriliiModuleTest
- CelsiModuleTest

Gunakan APP_ENV=testing, DB_DATABASE=cave_test, CACHE_STORE=array,
dan APP_CONFIG_CACHE yang terpisah dari aplikasi.

Jangan menjalankan RefreshDatabase pada database
operasional cave.

Hasil pengujian aktual tersedia di docs/QA_INTEGRASI.md.

## Batasan versi integrasi
Pembayaran manual, satu pelunasan per pesanan, tanpa payment gateway atau split payment. Dana tambahan/terlambat dicatat manual secara terpisah dan dapat direfund tanpa mengakui penjualan. Retur vendor mendukung penerimaan pengganti dengan batas kuantitas retur; utang vendor dan pelunasan klaim tidak dicakup. Produksi satu kesatuan pesanan. Penyesuaian stok per bahan; waste memerlukan persetujuan, stok terkendala ditangani melalui pembatalan. Laporan bukan akuntansi lengkap; rekap pengadaan di frontend berdasarkan tanggal dokumen, bukan buku kas vendor. Foto produk memakai Pexels online; hero tersedia lokal. Reservasi kedaluwarsa saat permintaan state/aksi berikutnya (belum scheduler background). Hak akses diterapkan server-side. Belum audit keamanan produksi atau uji konkurensi riil. Data test tidak mewakili bisnis aktual.

## Sumber dan riwayat
Lihat [sumber foto](docs/PHOTO_SOURCES.md), [audit desain](docs/AUDIT_UNSLOP.md) dan [catatan integrasi sebelumnya](docs/QA_INTEGRASI.md). Pertahankan atribusi sumber serta pengungkapan penggunaan alat bantu sesuai ketentuan mata kuliah.

## Docker verification - catatan baseline
- Migration successful.
- 39 routes registered.
- Automated tests: 4 passed, 39 assertions.

## QRIS dan lingkungan demo

- QRIS latihan bukan kode pembayaran sungguhan.
- Jangan melakukan transfer pada mode latihan.
- Konfirmasi latihan dilakukan oleh Kasir.
- Pembayaran tidak diverifikasi melalui payment gateway.
- Mode merchant memerlukan konfigurasi resmi dan
  verifikasi dana secara manual.
- Akun dummy hanya digunakan untuk lingkungan lokal.

## Atribusi dan penggunaan alat bantu

- Foto referensi: Pexels, lihat docs/PHOTO_SOURCES.md.
- Metode audit desain: Unslop, lihat docs/AUDIT_UNSLOP.md.
- ChatGPT digunakan untuk analisis source, penyusunan
  patch, pengujian dan bantuan dokumentasi.
- Anggota wajib memahami, mereview, menjalankan dan
  mempertanggungjawabkan perubahan masing-masing.
- Penggunaan alat bantu tidak menggantikan kontribusi
  anggota maupun penilaian dosen.

## Penamaan final Cave

- Database operasional: cave.
- Database testing: cave_test.
- PostgreSQL menggunakan user cave.
- Docker menggunakan volume cave_pg.
- Akun demo menggunakan domain cave.test.
- Pengujian integrasi dasar: CaveFlowTest.

Instalasi lama wajib mencadangkan database dan
memindahkan data ke database baru sebelum menjalankan
konfigurasi Docker hasil rebranding.

Riwayat migration harus disesuaikan pada salinan
database agar tabel tidak dibuat ulang.

Volume lama tidak boleh dihapus sebelum migrasi
dan pengujian data berhasil diverifikasi.
