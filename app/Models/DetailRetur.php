<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DetailRetur extends Model
{
    protected $table = 'detail_retur';
    protected $fillable = ['retur_id', 'detail_penerimaan_id', 'jumlah', 'alasan', 'nilai_klaim'];
    public function retur() { return $this->belongsTo(Retur::class, 'retur_id'); }
    public function detail_penerimaan() { return $this->belongsTo(DetailPenerimaan::class, 'detail_penerimaan_id'); }
    public function daftarKartuStok() { return $this->hasMany(KartuStok::class, 'detail_retur_id'); }
}
