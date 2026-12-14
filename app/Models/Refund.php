<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Refund extends Model
{
    protected $table = 'refund';
    protected $fillable = ['pembayaran_id', 'pembatalan_id', 'diajukan_oleh', 'disetujui_oleh', 'diproses_oleh', 'nominal', 'alasan', 'status', 'diputuskan_at', 'dikembalikan_at'];
    public function pembayaran() { return $this->belongsTo(Pembayaran::class, 'pembayaran_id'); }
    public function pembatalan() { return $this->belongsTo(PembatalanPesanan::class, 'pembatalan_id'); }
    public function diajukan_oleh() { return $this->belongsTo(User::class, 'diajukan_oleh'); }
    public function disetujui_oleh() { return $this->belongsTo(User::class, 'disetujui_oleh'); }
    public function diproses_oleh() { return $this->belongsTo(User::class, 'diproses_oleh'); }
}
