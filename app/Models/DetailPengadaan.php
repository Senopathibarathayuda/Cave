<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DetailPengadaan extends Model
{
    protected $table = 'detail_pengadaan';
    protected $fillable = ['pengadaan_id', 'bahan_baku_id', 'jumlah', 'harga'];
    public function pengadaan() { return $this->belongsTo(Pengadaan::class, 'pengadaan_id'); }
    public function bahan() { return $this->belongsTo(BahanBaku::class, 'bahan_baku_id'); }
    public function daftarDetailPenerimaan() { return $this->hasMany(DetailPenerimaan::class, 'detail_pengadaan_id'); }
}
