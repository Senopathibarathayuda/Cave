<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Ulasan extends Model
{
    protected $table = 'ulasan';
    protected $fillable = ['detail_pesanan_id', 'rating', 'review', 'is_visible', 'dimoderasi_oleh'];
    public function dimoderasi_oleh() { return $this->belongsTo(User::class, 'dimoderasi_oleh'); }
}
