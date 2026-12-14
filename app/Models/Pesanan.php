<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Pesanan extends Model
{
    protected $table = 'pesanan';
    protected $fillable = ['customer_id', 'dibuat_oleh', 'sumber', 'layanan', 'nomor_meja', 'metode', 'catatan', 'status', 'reservasi', 'expires_at', 'selesai_at', 'checkout_key'];
    public function customer() { return $this->belongsTo(User::class, 'customer_id'); }
    public function dibuat_oleh() { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function daftarDetailPesanan() { return $this->hasMany(DetailPesanan::class, 'pesanan_id'); }
    public function daftarPembayaran() { return $this->hasMany(Pembayaran::class, 'pesanan_id'); }
    public function daftarPembatalanPesanan() { return $this->hasMany(PembatalanPesanan::class, 'pesanan_id'); }
    public function daftarKartuStok() { return $this->hasMany(KartuStok::class, 'pesanan_id'); }
    public function daftarRiwayatStatusPesanan() { return $this->hasMany(RiwayatStatusPesanan::class, 'pesanan_id'); }
}
