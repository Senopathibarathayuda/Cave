# Audit desain Sela — V3

Metode: Unslop, Damir Sokolovsky (@heydamir), CC BY 4.0; adaptasi edisi ChatGPT browser yang dilampirkan pengguna. Sumber: https://github.com/heydamir/unslop ; lisensi: https://creativecommons.org/licenses/by/4.0/. Audit ini adalah adaptasi untuk Sela, bukan audit resmi penulis Unslop.

## Cakupan dan arah
- Produk: café storefront untuk Guest/Customer, workspace untuk Kasir/Gudang/Owner.
- Karakter: segar, human, editorial; workspace tenang dan fungsional.
- Konteks: foto kafe nyata, nama menu, harga, pemesanan dari HP atau kasir.
- Fokus: satu hero dan pemilih produk yang bekerja; pada workspace fokus transaksi dan angka.
- Signature: blok cobalt dengan aksi kuning dan dock menu yang dapat dipilih; tidak dipaksakan ke dashboard.

Bukti: screenshot homepage pengguna, source JS/CSS/Blade dan router pada ZIP V2. Semua 25 rute dirender ulang pada 1440 dan 390 px menggunakan Chromium melalui HTML/CSS/JS yang sama; aset hero lokal disisipkan, penyimpanan dimock, jaringan eksternal tidak dipakai. Tidak ada uji Laravel runtime atau Windows. Foto produk eksternal belum bisa diverifikasi. Tidak ada penambahan fitur bisnis atau tabel.

## Sembilan tahap
| Tahap | Lokasi dan gejala V2 | Dampak | Perubahan V3 |
|---|---|---|---|
| Spacing | Hero, header, KPI dan tabel: jarak dan ukuran beragam | Ritme tidak konsisten | Token 4/8/12/16/20/24/32/48/64; sidebar 248, bar mobile 64, panel 20, grid 16–20 |
| Color | Hero gradient biru-kuning nyaris putih; workspace ikut tertint biru | Identitas lemah dan hierarki kurang jelas | Cobalt #1748CC, kuning #FFDF39 untuk momen hero, ramp netral di workspace, warna status bermakna; tanpa gradient hue/glow |
| Icons | KPI berikon dekoratif, ukuran tidak seragam | Angka dan navigasi saling bersaing | Hapus ikon KPI; navigasi 18 px stroke 1.5, ikon tindakan/status dipertahankan |
| Copy | Guest/Reset dan login ganda; deskripsi halaman mengulang judul; klaim hari ini tidak didukung filter | Gangguan navigasi dan ekspektasi salah | Akses pengujian terpisah, judul ringkas, teks bermanfaat tetap ada; label transaksi/validasi dipertahankan; pesan password/profil tidak mengklaim penyimpanan yang belum ada |
| Type | Judul 650–800 dan tracking negatif; teks kecil | Tampak berat | Satu stack Segoe UI/system-ui, 400–500, 600 untuk emphasis tertentu; angka tabular; 14–15 px body, hero 44–76 desktop, 36–48 mobile |
| Layout | Hero split pasif dan foto ruang saja; toolbar demo mengganggu | Tidak ada tindakan selain CTA | Split asimetris, foto 58% lebar, pemilih produk terhubung detail dan cart, section menu lebih dekat, navigasi mobile collapse |
| Details | KPI dekoratif, header dan angka tidak sejajar, warna status tercampur | Scanning data lambat | Angka lebih dominan, kolom angka rata kanan, radius terkendali, focus ring, status netral/positif/warning/error |
| Visuals | Foto interior benar tetapi pasif; aset produk eksternal | Produk tidak menonjol; gambar mungkin gagal saat offline | Pertahankan foto nyata, crop screenshot pengguna menjadi hero lokal, gunakan foto menu yang sama, fallback jika gagal; tidak pakai ilustrasi baru |
| Motion | Hover scale dan transisi elemen berulang | Gerak tidak membantu tugas | Hilangkan scale card dan gambar, perubahan hover warna/border, feedback klik kecil, satu entrance 320 ms, reduced motion |

## Cakupan layar
| Role | Rute (halaman) | Perubahan | Verifikasi |
|---|---|---|---|
| Guest | home, menu, login, register | Hero, katalog, auth, nav | Render 4 × 2 |
| Customer | home, menu, cart, orders, account | Hero, katalog, ringkasan, formulir, status | Render 5 × 2 |
| Kasir | dashboard, pos, orders, account | Sidebar, KPI, POS, tabel, form | Render 4 × 2 |
| Gudang | dashboard, inventory, procurement, account | Sidebar, KPI, tabel, tab, form | Render 4 × 2 |
| Owner | dashboard, menu, inventory, procurement, orders, reports, staff, account | Sidebar, KPI, tabel, tab, report | Render 8 × 2 |

Dialog detail produk, add-to-cart, pilihan hero dan buka/tutup navigasi mobile diuji. Dialog lain (order, pengadaan, penerimaan, retur, penyesuaian, refund, ulasan, edit master dan akun) memakai komponen bersama, tetapi belum semuanya diuji ulang sampai selesai. Empty state, status dan validasi tetap tersedia dari implementasi sebelumnya; belum ada async loading state nyata karena ini frontend lokal. Uji kontras token primer putih di cobalt dan teks gelap di kuning memenuhi target 4.5:1; audit aksesibilitas formal, semua tab dan keyboard end-to-end belum selesai.

## Hasil dan batasan
50 render (25 rute × 2 viewport): tidak ada error JavaScript atau overflow dokumen horizontal pada render uji. Tabel boleh scroll di area sendiri. Interaksi hero → detail → tambah produk → keranjang berhasil pada penyimpanan mock; navigasi mobile buka/tutup berhasil. Syntax app.js lolos node --check. Screenshot di folder screenshots adalah render aktual dengan jaringan eksternal diblokir, sehingga gambar produk menampilkan fallback. Tidak ada klaim transaksi asli atau keamanan RBAC; backend tetap placeholder. Kontrol role/reset berada di PILIH_ROLE.html, bukan UI pelanggan. Browser file:// dapat membatasi penyimpanan; gunakan lingkungan server lokal bila diperlukan. Font fallback berbeda menurut OS; tidak ada font yang dibundel. Ulasan dan harga contoh belum merupakan data bisnis sungguhan. Tidak ada Lighthouse/benchmark produksi.
