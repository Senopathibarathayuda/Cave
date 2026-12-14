<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PenyesuaianStok extends Model
{
    protected $table = 'penyesuaian_stok';
    protected $fillable = ['bahan_baku_id', 'dibuat_oleh', 'disetujui_oleh', 'jenis', 'jumlah', 'biaya', 'stok_sebelum', 'versi_stok', 'alasan', 'status', 'diputuskan_at'];
    public function bahan() { return $this->belongsTo(BahanBaku::class, 'bahan_baku_id'); }
    public function dibuat_oleh() { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function disetujui_oleh() { return $this->belongsTo(User::class, 'disetujui_oleh'); }
    public function daftarKartuStok() { return $this->hasMany(KartuStok::class, 'penyesuaian_stok_id'); }
}
