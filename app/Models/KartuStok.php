<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class KartuStok extends Model
{
    protected $table = 'kartu_stok';
    protected $fillable = ['bahan_baku_id', 'detail_penerimaan_id', 'detail_retur_id', 'pesanan_id', 'penyesuaian_stok_id', 'dicatat_oleh', 'jenis', 'perubahan', 'saldo', 'perubahan_nilai', 'nilai_saldo'];
    public function bahan() { return $this->belongsTo(BahanBaku::class, 'bahan_baku_id'); }
    public function detail_penerimaan() { return $this->belongsTo(DetailPenerimaan::class, 'detail_penerimaan_id'); }
    public function detail_retur() { return $this->belongsTo(DetailRetur::class, 'detail_retur_id'); }
    public function pesanan() { return $this->belongsTo(Pesanan::class, 'pesanan_id'); }
    public function penyesuaian_stok() { return $this->belongsTo(PenyesuaianStok::class, 'penyesuaian_stok_id'); }
    public function dicatat_oleh() { return $this->belongsTo(User::class, 'dicatat_oleh'); }
}
