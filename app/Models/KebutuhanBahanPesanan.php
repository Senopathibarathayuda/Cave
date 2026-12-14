<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class KebutuhanBahanPesanan extends Model
{
    protected $table = 'kebutuhan_bahan_pesanan';
    protected $fillable = ['detail_pesanan_id', 'bahan_baku_id', 'jumlah_per_porsi', 'jumlah', 'biaya'];
    public function detail_pesanan() { return $this->belongsTo(DetailPesanan::class, 'detail_pesanan_id'); }
    public function bahan() { return $this->belongsTo(BahanBaku::class, 'bahan_baku_id'); }
}
