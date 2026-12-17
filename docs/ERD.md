# ERD Cave - 24 tabel dan 49 foreign key
```mermaid
erDiagram
    roles ||..o{ users : role_id
    satuan ||..o{ bahan_baku : satuan_id
    kategori_menu ||..o{ menu : kategori_menu_id
    menu ||..o{ resep_menu : menu_id
    bahan_baku ||..o{ resep_menu : bahan_baku_id
    vendor ||..o{ pengadaan : vendor_id
    users ||..o{ pengadaan : dibuat_oleh
    users o|..o{ pengadaan : diputuskan_oleh
    pengadaan ||..o{ detail_pengadaan : pengadaan_id
    bahan_baku ||..o{ detail_pengadaan : bahan_baku_id
    pengadaan ||..o{ penerimaan : pengadaan_id
    users ||..o{ penerimaan : diterima_oleh
    penerimaan ||..o{ detail_penerimaan : penerimaan_id
    detail_pengadaan ||..o{ detail_penerimaan : detail_pengadaan_id
    penerimaan ||..o{ retur : penerimaan_id
    users ||..o{ retur : dibuat_oleh
    users o|..o{ retur : disetujui_oleh
    retur ||..o{ detail_retur : retur_id
    detail_penerimaan ||..o{ detail_retur : detail_penerimaan_id
    users o|..o{ pesanan : customer_id
    users ||..o{ pesanan : dibuat_oleh
    pesanan ||..o{ detail_pesanan : pesanan_id
    menu ||..o{ detail_pesanan : menu_id
    detail_pesanan ||..o{ kebutuhan_bahan_pesanan : detail_pesanan_id
    bahan_baku ||..o{ kebutuhan_bahan_pesanan : bahan_baku_id
    pesanan ||..o{ pembayaran : pesanan_id
    users ||..o{ pembayaran : dicatat_oleh
    pesanan ||..o{ pembatalan_pesanan : pesanan_id
    users ||..o{ pembatalan_pesanan : diajukan_oleh
    users o|..o{ pembatalan_pesanan : diputuskan_oleh
    pembayaran ||..o{ refund : pembayaran_id
    pembatalan_pesanan o|..o{ refund : pembatalan_id
    users ||..o{ refund : diajukan_oleh
    users o|..o{ refund : disetujui_oleh
    users o|..o{ refund : diproses_oleh
    detail_pesanan ||..o| ulasan : detail_pesanan_id
    users o|..o{ ulasan : dimoderasi_oleh
    bahan_baku ||..o{ penyesuaian_stok : bahan_baku_id
    users ||..o{ penyesuaian_stok : dibuat_oleh
    users o|..o{ penyesuaian_stok : disetujui_oleh
    bahan_baku ||..o{ kartu_stok : bahan_baku_id
    detail_penerimaan o|..o| kartu_stok : detail_penerimaan_id
    detail_retur o|..o| kartu_stok : detail_retur_id
    pesanan o|..o{ kartu_stok : pesanan_id
    penyesuaian_stok o|..o| kartu_stok : penyesuaian_stok_id
    users ||..o{ kartu_stok : dicatat_oleh
    pesanan ||..o{ riwayat_status_pesanan : pesanan_id
    users o|..o{ riwayat_status_pesanan : diubah_oleh
    detail_retur o|..o{ detail_penerimaan : detail_retur_id
```
Lihat database/schema.sql untuk nullability, unique dan check constraint. Relasi nullable dan UNIQUE ditampilkan sesuai schema.

## Aturan integritas

- Setiap tabel memiliki primary key id.
- Foreign key nullable mengizinkan parent kosong.
- Detail pesanan memiliki maksimal satu ulasan.
- Rating dibatasi antara 1 dan 5.
- Menu tidak memiliki bahan resep duplikat.
- Stok fisik tidak boleh negatif.
- Stok reservasi tidak boleh melebihi stok fisik.
- Kartu stok memiliki tepat satu sumber transaksi.
- Penerimaan pengganti dapat merujuk detail retur.
- Satu pesanan memiliki maksimal satu pembayaran dialokasikan.
- Satu pesanan memiliki maksimal satu pembatalan aktif.

Schema PostgreSQL merupakan sumber definisi constraint.
