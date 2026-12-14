<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Pengadaan extends Model
{
    protected $table = 'pengadaan';
    protected $fillable = ['vendor_id', 'dibuat_oleh', 'diputuskan_oleh', 'diputuskan_at', 'status', 'alasan'];
    public function vendor() { return $this->belongsTo(Vendor::class, 'vendor_id'); }
    public function dibuat_oleh() { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function diputuskan_oleh() { return $this->belongsTo(User::class, 'diputuskan_oleh'); }
    public function daftarDetailPengadaan() { return $this->hasMany(DetailPengadaan::class, 'pengadaan_id'); }
    public function daftarPenerimaan() { return $this->hasMany(Penerimaan::class, 'pengadaan_id'); }
}
