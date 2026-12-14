<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Vendor extends Model
{
    protected $table = 'vendor';
    protected $fillable = ['nama', 'kontak', 'telepon'];
    public function daftarPengadaan() { return $this->hasMany(Pengadaan::class, 'vendor_id'); }
}
