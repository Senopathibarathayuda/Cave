<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PembatalanPesanan extends Model
{
    protected $table = 'pembatalan_pesanan';
    protected $fillable = ['pesanan_id', 'diajukan_oleh', 'diputuskan_oleh', 'alasan', 'status', 'diputuskan_at'];
    public function pesanan() { return $this->belongsTo(Pesanan::class, 'pesanan_id'); }
    public function diajukan_oleh() { return $this->belongsTo(User::class, 'diajukan_oleh'); }
    public function diputuskan_oleh() { return $this->belongsTo(User::class, 'diputuskan_oleh'); }
    public function daftarRefund() { return $this->hasMany(Refund::class, 'pembatalan_id'); }
}
