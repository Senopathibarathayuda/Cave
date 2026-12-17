<?php
namespace App\Http\Controllers;
use App\Services\CafeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class MasterController extends Controller
{
    protected $table;
    protected $model;
    protected $nameMax = 100;
    public function index(Request $r){return ($this->model)::query()->when($r->filled('q'),fn($q)=>$q->where('nama','ilike','%'.$r->input('q').'%'))->orderBy('id')->paginate(8);}
    public function show($id){return ($this->model)::findOrFail($id);}
    public function store(Request $r,CafeService $svc){return $this->write($r,$svc,0);}
    public function update(Request $r,CafeService $svc,$id){return $this->write($r,$svc,(int)$id);}
    private function write($r,$svc,$id){
        return $svc->atomic(function()use($r,$svc,$id){
            $v=$r->validate(['name'=>'required|string|max:'.$this->nameMax]);$name=trim($v['name']);$svc->check($name!=='','Nama wajib diisi.');
            $svc->check(!DB::table($this->table)->whereRaw('lower(nama) = ?', [strtolower($name)])->where('id','<>',$id)->exists(),'Nama sudah dipakai.');
            if($id)$svc->row($this->table,$id);
            $data=['nama'=>$name];
            if($this->table==='vendor'){$v=$r->validate(['contact'=>'nullable|string|max:100','phone'=>'nullable|string|max:30']);$data+=['kontak'=>$v['contact']??null,'telepon'=>$v['phone']??null];}
            if($this->table==='bahan_baku'){
                $data['stok_minimum']=$svc->quantity($r->input('min',0));
                if(!$id){$unit=DB::table('satuan')->where('nama',$r->input('unit'))->value('id');$svc->check($unit!==null,'Satuan tidak valid.');$data['satuan_id']=$unit;}
            }
            if($this->table==='menu'){
                $v=$r->validate(['category'=>'required|string','price'=>'required|integer|min:1|max:100000000','desc'=>'required|string|max:1000','art'=>'required|in:latte,americano,matcha,croissant,aren','active'=>'required|in:0,1']);
                $cat=DB::table('kategori_menu')->where('nama',$v['category'])->value('id');$svc->check($cat!==null,'Kategori tidak valid.');
                $data+=['kategori_menu_id'=>$cat,'harga'=>$v['price'],'deskripsi'=>$v['desc'],'foto'=>$v['art'],'is_active'=>(bool)$v['active']];
                $recipe=[];foreach(DB::table('bahan_baku')->get() as $b){$qty=$svc->quantity($r->input('r'.$b->id,0));if($qty)$recipe[]=['bahan_baku_id'=>$b->id,'jumlah'=>$qty];}
                $svc->check(!$data['is_active']||count($recipe)>0,'Menu aktif harus memiliki resep.');
            }
            if($id){$model=($this->model)::findOrFail($id);$model->update($data);}else{$model=($this->model)::create($data);$id=$model->id;}
            if($this->table==='menu'){DB::table('resep_menu')->where('menu_id',$id)->delete();foreach($recipe as $row)$svc->insert('resep_menu',$row+['menu_id'=>$id]);}
            return ['ok'=>true,'id'=>$id];
        });
    }
    public function destroy(CafeService $svc,$id){
        try{return $svc->atomic(function()use($svc,$id){
            if($this->table==='bahan_baku'){$b=$svc->row($this->table,$id);$svc->check($b->stok_fisik==0&&$b->stok_reservasi==0,'Bahan masih memiliki stok.');}
            ($this->model)::findOrFail($id)->delete();return ['ok'=>true];
        });}catch(QueryException $e){if($e->getCode()==='23503')$svc->fail('Data sudah digunakan dan tidak dapat dihapus.');throw $e;}
    }
}
