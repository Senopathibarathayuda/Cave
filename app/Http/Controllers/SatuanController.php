<?php
namespace App\Http\Controllers;
class SatuanController extends MasterController
{
    protected $table = 'satuan';
    protected $model = \App\Models\Satuan::class;

    public function store(\Illuminate\Http\Request $r, \App\Services\CafeService $svc)
    {
        $r->validate(['name' => 'required|string|max:40']);
        return parent::store($r, $svc);
    }

    public function update(\Illuminate\Http\Request $r, \App\Services\CafeService $svc, $id)
    {
        $r->validate(['name' => 'required|string|max:40']);
        return parent::update($r, $svc, $id);
    }
}
