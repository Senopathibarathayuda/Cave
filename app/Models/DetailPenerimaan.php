<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DetailPenerimaan extends Model
{
    protected $table = 'detail_penerimaan';
    protected $fillable = ['penerimaan_id', 'detail_pengadaan_id', 'jumlah', 'harga', 'detail_retur_id'];
    public function penerimaan() { return $this->belongsTo(Penerimaan::class, 'penerimaan_id'); }
    public function detail_pengadaan() { return $this->belongsTo(DetailPengadaan::class, 'detail_pengadaan_id'); }
    public function daftarDetailRetur() { return $this->hasMany(DetailRetur::class, 'detail_penerimaan_id'); }
    public function daftarKartuStok() { return $this->hasMany(KartuStok::class, 'detail_penerimaan_id'); }
    public function returAsal() { return $this->belongsTo(DetailRetur::class, 'detail_retur_id'); }
}
