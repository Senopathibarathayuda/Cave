<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DetailPesanan extends Model
{
    protected $table = 'detail_pesanan';
    protected $fillable = ['pesanan_id', 'menu_id', 'nama_snapshot', 'harga', 'jumlah'];
    public function pesanan() { return $this->belongsTo(Pesanan::class, 'pesanan_id'); }
    public function menu() { return $this->belongsTo(Menu::class, 'menu_id'); }
    public function daftarKebutuhanBahanPesanan() { return $this->hasMany(KebutuhanBahanPesanan::class, 'detail_pesanan_id'); }
}
