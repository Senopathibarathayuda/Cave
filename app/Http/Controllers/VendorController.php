<?php
namespace App\Http\Controllers;
class VendorController extends MasterController
{
    protected $table = 'vendor';
    protected $model = \App\Models\Vendor::class;
}
