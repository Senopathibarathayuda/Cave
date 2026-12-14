<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Retur extends Model
{
    protected $table = 'retur';
    protected $fillable = ['penerimaan_id', 'dibuat_oleh', 'disetujui_oleh', 'status', 'diputuskan_at'];
    public function penerimaan() { return $this->belongsTo(Penerimaan::class, 'penerimaan_id'); }
    public function dibuat_oleh() { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function disetujui_oleh() { return $this->belongsTo(User::class, 'disetujui_oleh'); }
    public function daftarDetailRetur() { return $this->hasMany(DetailRetur::class, 'retur_id'); }
}
