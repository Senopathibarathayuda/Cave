<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class KategoriMenu extends Model
{
    protected $table = 'kategori_menu';
    protected $fillable = ['nama'];
    public function daftarMenu() { return $this->hasMany(Menu::class, 'kategori_menu_id'); }
}
