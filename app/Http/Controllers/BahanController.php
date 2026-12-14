<?php
namespace App\Http\Controllers;
class BahanController extends MasterController
{
    protected $table = 'bahan_baku';
    protected $model = \App\Models\BahanBaku::class;
}
