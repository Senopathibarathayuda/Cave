<?php
namespace App\Http\Controllers;
class KategoriController extends MasterController
{
    protected $table = 'kategori_menu';
    protected $model = \App\Models\KategoriMenu::class;
}
