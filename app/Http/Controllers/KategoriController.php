<?php
namespace App\Http\Controllers;
class KategoriController extends MasterController
{
    protected $table = 'kategori_menu';
    protected $nameMax = 80;
    protected $model = \App\Models\KategoriMenu::class;
}
