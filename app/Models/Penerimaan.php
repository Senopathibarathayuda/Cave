<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Penerimaan extends Model
{
    protected $table = 'penerimaan';
    protected $fillable = ['pengadaan_id', 'diterima_oleh', 'request_key'];
    public function pengadaan() { return $this->belongsTo(Pengadaan::class, 'pengadaan_id'); }
    public function diterima_oleh() { return $this->belongsTo(User::class, 'diterima_oleh'); }
    public function daftarDetailPenerimaan() { return $this->hasMany(DetailPenerimaan::class, 'penerimaan_id'); }
    public function daftarRetur() { return $this->hasMany(Retur::class, 'penerimaan_id'); }
}
