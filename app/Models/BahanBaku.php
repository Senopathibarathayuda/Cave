<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BahanBaku extends Model
{
    protected $table = 'bahan_baku';
    protected $fillable = ['satuan_id', 'nama', 'stok_fisik', 'stok_reservasi', 'stok_minimum', 'nilai_persediaan', 'versi_stok'];
    public function satuan() { return $this->belongsTo(Satuan::class, 'satuan_id'); }
    public function daftarResepMenu() { return $this->hasMany(ResepMenu::class, 'bahan_baku_id'); }
    public function daftarDetailPengadaan() { return $this->hasMany(DetailPengadaan::class, 'bahan_baku_id'); }
    public function daftarKebutuhanBahanPesanan() { return $this->hasMany(KebutuhanBahanPesanan::class, 'bahan_baku_id'); }
    public function daftarPenyesuaianStok() { return $this->hasMany(PenyesuaianStok::class, 'bahan_baku_id'); }
    public function daftarKartuStok() { return $this->hasMany(KartuStok::class, 'bahan_baku_id'); }
}
