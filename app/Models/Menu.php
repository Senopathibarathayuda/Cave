<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Menu extends Model
{
    protected $table = 'menu';
    protected $fillable = ['kategori_menu_id', 'nama', 'harga', 'deskripsi', 'foto', 'is_active'];
    public function kategori() { return $this->belongsTo(KategoriMenu::class, 'kategori_menu_id'); }
    public function daftarResepMenu() { return $this->hasMany(ResepMenu::class, 'menu_id'); }
    public function daftarDetailPesanan() { return $this->hasMany(DetailPesanan::class, 'menu_id'); }
}
