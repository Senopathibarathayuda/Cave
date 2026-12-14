<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable
{
    protected $table = 'users';
    protected $fillable = ['role_id', 'name', 'email', 'password', 'is_active', 'remember_token'];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['is_active' => 'boolean'];
    public function role() { return $this->belongsTo(Role::class, 'role_id'); }
    public function daftarPesanan() { return $this->hasMany(Pesanan::class, 'customer_id'); }
}
