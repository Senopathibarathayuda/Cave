<?php
namespace App\Http\Controllers;
class MenuController extends MasterController
{
    protected $table = 'menu';
    protected $model = \App\Models\Menu::class;
}
