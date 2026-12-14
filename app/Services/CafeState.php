<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\Menu;

class CafeState
{
    public function get($user, CafeService $svc)
    {
        return $svc->atomic(function () use ($user,$svc) {
            $svc->expire();
            $role=$user?->role->nama ?? 'guest';
            $inventory=in_array($role,['owner','warehouse']);
            $sales=in_array($role,['owner','cashier','customer']);
            $ingredients=DB::table('bahan_baku as b')->join('satuan as s','s.id','=','b.satuan_id')->select('b.*','s.nama as unit')->orderBy('b.id')->get()->keyBy('id');
            $products=Menu::with('kategori','daftarResepMenu')->orderBy('id')->get()->filter(fn($m)=>$m->is_active||$role==='owner')->map(function($m)use($ingredients,$role){
                $recipe=$m->daftarResepMenu; $cap=$recipe->isEmpty()?0:$recipe->min(fn($r)=>floor(($ingredients[$r->bahan_baku_id]->stok_fisik-$ingredients[$r->bahan_baku_id]->stok_reservasi)/$r->jumlah));
                return ['id'=>(int)$m->id,'name'=>$m->nama,'category'=>$m->kategori->nama,'price'=>(int)$m->harga,'desc'=>$m->deskripsi,'art'=>$m->foto,'active'=>(bool)$m->is_active,'available'=>$m->is_active?max(0,$cap):0,'recipe'=>$role==='owner'?$recipe->map(fn($r)=>[(int)$r->bahan_baku_id,(float)$r->jumlah])->values():[]];
            })->values();
            $orders=[];
            if($sales){
                $q=DB::table('pesanan')->orderByDesc('id'); if($role==='customer')$q->where('customer_id',$user->id);
                foreach($q->get() as $o){
                    $items=DB::table('detail_pesanan')->where('pesanan_id',$o->id)->get()->map(fn($i)=>['id'=>(int)$i->menu_id,'name'=>$i->nama_snapshot,'price'=>(int)$i->harga,'qty'=>(int)$i->jumlah,'recipe'=>[]]);
                    $pay=$svc->payment($o->id);$cancel=DB::table('pembatalan_pesanan')->where('pesanan_id',$o->id)->latest('id')->first();
                    $payments=DB::table('pembayaran')->where('pesanan_id',$o->id)->get()->map(function($p){$back=DB::table('refund')->where('pembayaran_id',$p->id)->where('status','Dikembalikan')->sum('nominal');return ['id'=>(int)$p->id,'method'=>$p->metode,'amount'=>(int)$p->nominal,'allocated'=>(bool)$p->dialokasikan,'remaining'=>(int)($p->nominal-$back)];});
                    $refund=DB::table('refund')->whereIn('pembayaran_id',$payments->pluck('id'))->latest('id')->first();
                    $returned=$pay?DB::table('refund')->where('pembayaran_id',$pay->id)->where('status','Dikembalikan')->sum('nominal'):0;
                    $orders[]=['id'=>(int)$o->id,'channel'=>$o->sumber,'customer'=>$o->customer_id!==null,'service'=>$o->layanan,'table'=>$o->nomor_meja,'items'=>$items,'status'=>$o->status,'payment'=>$o->metode,'paid'=>$pay!==null,'reserved'=>$o->reservasi==='allocated','date'=>$o->created_at,'expires'=>$o->expires_at?\Illuminate\Support\Carbon::parse($o->expires_at)->toIso8601String():null,'completed'=>$o->selesai_at,'note'=>$o->catatan,'cost'=>$role==='owner'?(float)$svc->needs($o->id)->sum('biaya'):0,'refund'=>(int)$returned,'payments'=>$payments,'cancelRequest'=>$cancel?['status'=>$cancel->status,'reason'=>$cancel->alasan]:null,'refundRequest'=>$refund?['id'=>(int)$refund->id,'status'=>$refund->status,'qty'=>(int)$refund->nominal,'reason'=>$refund->alasan]:null];
                }
            }
            $purchases=[];$returns=[];$sources=[];$adjustments=[];$ledger=[];
            if($inventory){
                foreach(DB::table('pengadaan')->orderByDesc('id')->get() as $po){
                    $items=DB::table('detail_pengadaan')->where('pengadaan_id',$po->id)->get()->map(fn($i)=>['id'=>(int)$i->bahan_baku_id,'qty'=>(float)$i->jumlah,'cost'=>(float)$i->harga,'received'=>(float)DB::table('detail_penerimaan')->where('detail_pengadaan_id',$i->id)->whereNull('detail_retur_id')->sum('jumlah')]);
                    $purchases[]=['id'=>(int)$po->id,'vendor'=>(int)$po->vendor_id,'status'=>$po->status,'date'=>$po->created_at,'items'=>$items];
                }
                $sources=DB::table('detail_penerimaan as d')->join('detail_pengadaan as p','p.id','=','d.detail_pengadaan_id')->join('bahan_baku as b','b.id','=','p.bahan_baku_id')->select('d.id','d.penerimaan_id','d.jumlah','b.nama')->orderByDesc('d.id')->get();
                $returns=DB::table('retur as r')->join('detail_retur as d','d.retur_id','=','r.id')->join('detail_penerimaan as x','x.id','=','d.detail_penerimaan_id')->join('detail_pengadaan as p','p.id','=','x.detail_pengadaan_id')->select('r.id','r.status','p.pengadaan_id as po','p.bahan_baku_id as ingredient','d.jumlah as qty','d.alasan as reason','d.id as detail_id')->orderByDesc('r.id')->get()->map(function($r){$r->replacement_remaining=(float)$r->qty-(float)DB::table('detail_penerimaan')->where('detail_retur_id',$r->detail_id)->sum('jumlah');return $r;});
                $adjustments=DB::table('penyesuaian_stok')->select('id','bahan_baku_id as ingredient','jenis as type','jumlah as qty','status')->orderByDesc('id')->get();
                $ledger=DB::table('kartu_stok')->select('bahan_baku_id as id','jenis as reason','perubahan as delta','saldo as balance','created_at as date')->orderByDesc('kartu_stok.id')->get();
            }
            $reviews=DB::table('ulasan as u')->join('detail_pesanan as d','d.id','=','u.detail_pesanan_id')->join('pesanan as p','p.id','=','d.pesanan_id')->select('u.id','d.menu_id as product','d.pesanan_id as order','u.rating','u.review as text','u.is_visible','p.customer_id')->get()->filter(fn($r)=>$r->is_visible||$role==='owner'||($role==='customer'&&$r->customer_id==$user->id))->map(fn($r)=>['id'=>(int)$r->id,'product'=>(int)$r->product,'order'=>($role==='owner'||($role==='customer'&&$r->customer_id==$user->id))?(int)$r->order:null,'rating'=>(int)$r->rating,'text'=>$r->text,'hidden'=>!$r->is_visible])->values();
            return ['qris_live'=>is_file(public_path('cafe/photos/qris-merchant.png')),'categories'=>DB::table('kategori_menu')->orderBy('id')->pluck('nama'),'categoryRows'=>$role==='owner'?DB::table('kategori_menu')->get():[],'units'=>$inventory?DB::table('satuan')->pluck('nama'):[],'unitRows'=>$inventory?DB::table('satuan')->get():[],'products'=>$products,'ingredients'=>$inventory?$ingredients->values()->map(fn($b)=>['id'=>(int)$b->id,'name'=>$b->nama,'unit'=>$b->unit,'qty'=>(float)$b->stok_fisik,'reserved'=>(float)$b->stok_reservasi,'min'=>(float)$b->stok_minimum,'cost'=>$b->stok_fisik>0?round($b->nilai_persediaan/$b->stok_fisik,4):0]):[],'vendors'=>$inventory?DB::table('vendor')->select('id','nama as name','kontak as contact','telepon as phone')->get():[],'purchases'=>$purchases,'returns'=>$returns,'sources'=>$sources,'adjustments'=>$adjustments,'ledger'=>$ledger,'orders'=>$orders,'reviews'=>$reviews,'staff'=>$role==='owner'?DB::table('users as u')->join('roles as r','r.id','=','u.role_id')->whereIn('r.nama',['owner','cashier','warehouse'])->select('u.id','u.name','u.email','r.nama as role','u.is_active as active')->get():[],'profile'=>$user?['name'=>$user->name,'email'=>$user->email]:null,'carts'=>['customer'=>(object)[],'cashier'=>(object)[]]];
        });
    }
}
