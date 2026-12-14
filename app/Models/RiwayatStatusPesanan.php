<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class RiwayatStatusPesanan extends Model
{
    protected $table = 'riwayat_status_pesanan';
    protected $fillable = ['pesanan_id', 'diubah_oleh', 'status', 'catatan'];
    public function pesanan() { return $this->belongsTo(Pesanan::class, 'pesanan_id'); }
    public function diubah_oleh() { return $this->belongsTo(User::class, 'diubah_oleh'); }
}
