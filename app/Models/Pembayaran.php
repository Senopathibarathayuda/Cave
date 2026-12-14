<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Pembayaran extends Model
{
    protected $table = 'pembayaran';
    protected $fillable = ['pesanan_id', 'dicatat_oleh', 'metode', 'nominal', 'referensi', 'dialokasikan', 'diterima_at', 'request_key'];
    public function pesanan() { return $this->belongsTo(Pesanan::class, 'pesanan_id'); }
    public function dicatat_oleh() { return $this->belongsTo(User::class, 'dicatat_oleh'); }
    public function daftarRefund() { return $this->hasMany(Refund::class, 'pembayaran_id'); }
}
