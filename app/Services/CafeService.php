<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class CafeService
{
    public function fail($message)
    {
        throw ValidationException::withMessages(['data' => $message]);
    }

    public function check($condition, $message)
    {
        if (!$condition) $this->fail($message);
    }

    public function row($table, $id)
    {
        $row = DB::table($table)->where('id', $id)->first();
        if (!$row) abort(404);
        return $row;
    }

    public function insert($table, $data)
    {
        return DB::table($table)->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    public function update($table, $id, $data)
    {
        DB::table($table)->where('id', $id)->update($data + ['updated_at' => now()]);
    }

    public function atomic($fn)
    {
        // Satu outlet: serialisasi mutasi untuk mencegah race antara stok, pembayaran dan pengadaan.
        return DB::transaction(function () use ($fn) {
            DB::select('SELECT pg_advisory_xact_lock(?)', [461820]);
            return $fn();
        }, 3);
    }

    public function validate($data, $rules)
    {
        return Validator::make($data, $rules)->validate();
    }

    public function quantity($n, $positive = false)
    {
        $this->check(is_numeric($n) && is_finite((float)$n) && $n >= 0 && $n <= 100000000 && abs((float)$n - round((float)$n, 4)) < 0.00000001 && (!$positive || $n > 0), 'Jumlah atau biaya tidak valid.');
        return round((float)$n, 4);
    }

    public function history($id, $status, $actor = null, $note = null)
    {
        $this->insert('riwayat_status_pesanan', ['pesanan_id'=>$id,'status'=>$status,'diubah_oleh'=>$actor,'catatan'=>$note]);
    }

    public function needs($id)
    {
        return DB::table('kebutuhan_bahan_pesanan as k')->join('detail_pesanan as d','d.id','=','k.detail_pesanan_id')->where('d.pesanan_id',$id)->select('k.*')->orderBy('k.id')->get();
    }

    public function release($o, $status, $actor = null)
    {
        if ($o->reservasi === 'allocated') {
            foreach ($this->needs($o->id)->groupBy('bahan_baku_id') as $id=>$rows) {
                $b=$this->row('bahan_baku',$id);
                $this->update('bahan_baku',$id,['stok_reservasi'=>round($b->stok_reservasi-$rows->sum('jumlah'),4)]);
            }
        }
        $this->update('pesanan',$o->id,['status'=>$status,'reservasi'=>$o->reservasi==='used'?'used':'released']);
        $this->history($o->id,$status,$actor);
    }

    public function expire()
    {
        foreach (DB::table('pesanan')->where('status','Menunggu pembayaran')->where('expires_at','<=',now())->get() as $o) {
            $this->release($o,'Kedaluwarsa');
        }
    }

    public function stock($id, $delta, $unitCost, $kind, $source, $actor, $consume = 0)
    {
        $b=$this->row('bahan_baku',$id);
        $after=round($b->stok_fisik+$delta,4);
        $reserved=round($b->stok_reservasi-$consume,4);
        $this->check($after>=0 && $reserved>=0 && $reserved<=$after,'Stok tersedia tidak mencukupi.');
        $avg=$b->stok_fisik>0?$b->nilai_persediaan/$b->stok_fisik:0;
        $value=round($delta*($delta>0?$unitCost:$avg),4);
        if ($after==0) $value=-(float)$b->nilai_persediaan;
        $balance=round($b->nilai_persediaan+$value,4);
        $this->update('bahan_baku',$id,['stok_fisik'=>$after,'stok_reservasi'=>$reserved,'nilai_persediaan'=>$balance,'versi_stok'=>$b->versi_stok+1]);
        $this->insert('kartu_stok', $source+['bahan_baku_id'=>$id,'jenis'=>$kind,'perubahan'=>$delta,'saldo'=>$after,'perubahan_nilai'=>$value,'nilai_saldo'=>$balance,'dicatat_oleh'=>$actor]);
        return abs($value);
    }

    public function total($id)
    {
        return (int)DB::table('detail_pesanan')->where('pesanan_id',$id)->selectRaw('COALESCE(SUM(harga * jumlah),0) as total')->value('total');
    }

    public function payment($id)
    {
        return DB::table('pembayaran')->where('pesanan_id',$id)->where('dialokasikan',true)->first();
    }

    public function pendingCancel($id)
    {
        return DB::table('pembatalan_pesanan')->where('pesanan_id',$id)->where('status','Diajukan')->first();
    }

    public function action($a, $d, $user)
    {
        $allowed=[
            'customer'=>['checkout','cancel','review'],
            'cashier'=>['checkout','pay','recordextra','advance','cancel','refund','refundpost'],
            'warehouse'=>['purchase','receive','replacegoods','return','adjust'],
            'owner'=>['poapprove','poreject','poclose','approveret','rejectret','approveadj','rejectadj','cancelapprove','cancelreject','refundapprove','refundreject','moderate','staff'],
        ];
        $role=$user->role->nama; $uid=$user->id;
        abort_unless(in_array($a,$allowed[$role]??[],true),403);
        return $this->atomic(function () use ($a,$d,$role,$uid) {
            $this->expire();
            $id=(int)($d['id']??0);
            $reason=fn()=> $this->validate($d,['reason'=>'required|string|max:500'])['reason'];
            if ($a==='checkout') {
                $v=$this->validate($d,['key'=>'required|uuid','service'=>'required|in:Dine-in,Takeaway','table'=>'nullable|string|max:12|required_if:service,Dine-in','payment'=>'required|in:Tunai,QRIS','note'=>'nullable|string|max:200','cart'=>'required|array|min:1|max:50','cart.*'=>'required|integer|min:1|max:100','customer_email'=>'nullable|email']);
                $old=DB::table('pesanan')->where('checkout_key',$v['key'])->first();
                if ($old) {abort_unless((int)$old->dibuat_oleh===(int)$uid,403);return ['order_id'=>(int)$old->id];}
                if ($v['payment']==='QRIS') $this->check(is_file(public_path('cafe/photos/qris-merchant.png')) || app()->environment('local', 'testing'), 'QRIS merchant belum dikonfigurasi.');
                $customer=$role==='customer'?$uid:null;
                if ($role==='cashier'&&!empty($v['customer_email'])) {
                    $customer=DB::table('users')->join('roles','roles.id','=','users.role_id')->where('roles.nama','customer')->where('users.email',strtolower($v['customer_email']))->where('users.is_active',true)->value('users.id');
                    $this->check($customer!==null,'Akun customer tidak ditemukan.');
                }
                $oid=$this->insert('pesanan',['customer_id'=>$customer,'dibuat_oleh'=>$uid,'sumber'=>$role==='cashier'?'POS':'HP','layanan'=>$v['service'],'nomor_meja'=>$v['service']==='Dine-in'?trim($v['table']):null,'metode'=>$v['payment'],'catatan'=>$v['note']??null,'status'=>'Menunggu pembayaran','reservasi'=>'allocated','expires_at'=>now()->addMinutes(15),'checkout_key'=>$v['key']]);
                foreach ($v['cart'] as $mid=>$qty) {
                    $m=$this->row('menu',(int)$mid);
                    $recipe=DB::table('resep_menu')->where('menu_id',$m->id)->get();
                    $this->check($m->is_active&&$recipe->isNotEmpty(),'Menu tidak tersedia.');
                    $line=$this->insert('detail_pesanan',['pesanan_id'=>$oid,'menu_id'=>$m->id,'nama_snapshot'=>$m->nama,'harga'=>$m->harga,'jumlah'=>$qty]);
                    foreach($recipe as $r) $this->insert('kebutuhan_bahan_pesanan',['detail_pesanan_id'=>$line,'bahan_baku_id'=>$r->bahan_baku_id,'jumlah_per_porsi'=>$r->jumlah,'jumlah'=>round($r->jumlah*$qty,4)]);
                }
                foreach($this->needs($oid)->groupBy('bahan_baku_id') as $bid=>$rows){
                    $b=$this->row('bahan_baku',$bid); $n=round($rows->sum('jumlah'),4);
                    $this->check(round($b->stok_fisik-$b->stok_reservasi,4)>=$n,'Stok gabungan tidak cukup.');
                    $this->update('bahan_baku',$bid,['stok_reservasi'=>round($b->stok_reservasi+$n,4)]);
                }
                $this->history($oid,'Menunggu pembayaran',$uid); return ['order_id'=>(int)$oid];
            }
            if (in_array($a,['pay','recordextra','advance','cancel','cancelapprove','cancelreject','refund','refundapprove','refundreject','refundpost','review'])) {
                $o=$this->row('pesanan',$id);
                if ($role==='customer') abort_unless((int)$o->customer_id===(int)$uid,403);
                $payment=$this->payment($id); $cancel=$this->pendingCancel($id);
                if ($a==='pay') {
                    $this->check(!$payment && !$cancel && $o->status==='Menunggu pembayaran' && $o->reservasi==='allocated','Pesanan tidak dapat dibayar.');
                    $v=$this->validate($d,['key'=>'required|uuid','reference'=>'nullable|string|max:100']);
                    // QRIS statis: kasir memeriksa dana di aplikasi merchant sebelum konfirmasi.
                    // Kode latihan hanya boleh dikonfirmasi pada lingkungan lokal.
                    if ($o->metode==='QRIS') $this->check(is_file(public_path('cafe/photos/qris-merchant.png')) || app()->environment('local', 'testing'), 'QRIS merchant belum dikonfigurasi.');
                    if (!empty($v['reference'])) $this->check(!DB::table('pembayaran')->where('metode',$o->metode)->where('referensi',$v['reference'])->exists(),'Referensi sudah dipakai.');
                    $this->insert('pembayaran',['pesanan_id'=>$id,'dicatat_oleh'=>$uid,'metode'=>$o->metode,'nominal'=>$this->total($id),'dialokasikan'=>true,'referensi'=>$v['reference']??null,'diterima_at'=>now(),'request_key'=>$v['key']]);
                    $this->update('pesanan',$id,['status'=>'Antrean','expires_at'=>null]); $this->history($id,'Antrean',$uid); return;
                }
                if ($a==='recordextra') {
                    $this->check($payment!==null||in_array($o->status,['Kedaluwarsa','Dibatalkan','Terkendala stok']),'Gunakan konfirmasi pembayaran biasa untuk pesanan aktif.');
                    $v=$this->validate($d,['key'=>'required|uuid','method'=>'required|in:Tunai,QRIS','qty'=>'required|integer|min:1|max:1000000000','reference'=>'nullable|string|max:100']);
                    if(DB::table('pembayaran')->where('request_key',$v['key'])->exists())return;
                    $this->check($v['method']!=='QRIS'||!empty($v['reference']),'Masukkan referensi QRIS aktual.');
                    if(!empty($v['reference']))$this->check(!DB::table('pembayaran')->where('metode',$v['method'])->where('referensi',$v['reference'])->exists(),'Referensi sudah dipakai.');
                    $this->insert('pembayaran',['pesanan_id'=>$id,'dicatat_oleh'=>$uid,'metode'=>$v['method'],'nominal'=>$v['qty'],'dialokasikan'=>false,'referensi'=>$v['reference']??null,'diterima_at'=>now(),'request_key'=>$v['key']]);
                    return;
                }
                if ($a==='advance') {
                    $this->check($payment&&!$cancel,'Pembayaran atau pembatalan belum selesai.');
                    $next=['Antrean'=>'Diproses','Diproses'=>'Siap disajikan','Siap disajikan'=>'Selesai'][$o->status]??null;
                    $this->check($next!==null && ($d['expected']??null)===$o->status,'Status berubah, muat ulang pesanan.');
                    $values=['status'=>$next];
                    if ($o->status==='Antrean') {
                        $this->check($o->reservasi==='allocated','Reservasi tidak tersedia.');
                        foreach($this->needs($id)->groupBy('bahan_baku_id') as $bid=>$rows){
                            $n=round($rows->sum('jumlah'),4); $cost=$this->stock($bid,-$n,0,'Produksi',['pesanan_id'=>$id],$uid,$n);
                            $left=$cost; foreach($rows->values() as $i=>$r){$part=$i===$rows->count()-1?$left:min($left,round($cost*$r->jumlah/$n,4));$this->update('kebutuhan_bahan_pesanan',$r->id,['biaya'=>$part]);$left=round($left-$part,4);}
                        }
                        $values['reservasi']='used';
                    }
                    if ($next==='Selesai') $values['selesai_at']=now();
                    $this->update('pesanan',$id,$values);$this->history($id,$next,$uid);return;
                }
                if ($a==='cancel') {
                    $this->check(!$cancel&&!in_array($o->status,['Selesai','Dibatalkan','Kedaluwarsa']),'Pesanan tidak bisa dibatalkan.');
                    if ($role==='customer') $this->check(!$payment&&$o->status==='Menunggu pembayaran','Hubungi kasir untuk pembatalan.');
                    $direct=!$payment;
                    $this->insert('pembatalan_pesanan',['pesanan_id'=>$id,'diajukan_oleh'=>$uid,'alasan'=>$reason(),'status'=>$direct?'Disetujui':'Diajukan','diputuskan_oleh'=>$direct?$uid:null,'diputuskan_at'=>$direct?now():null]);
                    if($direct)$this->release($o,'Dibatalkan',$uid);return;
                }
                if(in_array($a,['cancelapprove','cancelreject'])){
                    $this->check($cancel!==null,'Tidak ada pengajuan aktif.');
                    $yes=$a==='cancelapprove'; $this->update('pembatalan_pesanan',$cancel->id,['status'=>$yes?'Disetujui':'Ditolak','diputuskan_oleh'=>$uid,'diputuskan_at'=>now()]);
                    if($yes)$this->release($o,'Dibatalkan',$uid); return;
                }
                if($a==='review'){
                    $this->check($o->status==='Selesai','Pesanan belum selesai.');
                    $v=$this->validate($d,['product'=>'required|integer','rating'=>'required|integer|between:1,5','text'=>'nullable|string|max:500']);
                    $line=DB::table('detail_pesanan')->where('pesanan_id',$id)->where('menu_id',$v['product'])->first();abort_unless($line,404);
                    $old=DB::table('ulasan')->where('detail_pesanan_id',$line->id)->first();$values=['rating'=>$v['rating'],'review'=>$v['text']??''];
                    if($old)$this->update('ulasan',$old->id,$values);else $this->insert('ulasan',$values+['detail_pesanan_id'=>$line->id]);return;
                }
                $paymentIds=DB::table('pembayaran')->where('pesanan_id',$id)->pluck('id');
                $allRefund=DB::table('refund')->whereIn('pembayaran_id',$paymentIds);
                if($a==='refund'){
                    $pid=$this->validate($d,['payment_id'=>'required|integer','qty'=>'required|integer|min:1'])['payment_id'];
                    $pay=$this->row('pembayaran',$pid);$this->check((int)$pay->pesanan_id===$id,'Pembayaran tidak sesuai pesanan.');
                    $this->check(!$pay->dialokasikan||in_array($o->status,['Selesai','Dibatalkan']),'Pesanan belum memenuhi syarat refund.');
                    $n=(int)$d['qty'];$returned=DB::table('refund')->where('pembayaran_id',$pid)->where('status','Dikembalikan')->sum('nominal');
                    $this->check(!(clone $allRefund)->whereIn('status',['Diajukan','Disetujui'])->exists()&&$n+$returned<=$pay->nominal,'Nominal refund melebihi sisa pembayaran atau masih ada pengajuan.');
                    $cid=DB::table('pembatalan_pesanan')->where('pesanan_id',$id)->where('status','Disetujui')->latest('id')->value('id');
                    $this->insert('refund',['pembayaran_id'=>$pid,'pembatalan_id'=>$cid,'diajukan_oleh'=>$uid,'nominal'=>$n,'alasan'=>$reason(),'status'=>'Diajukan']);return;
                }
                $r=$allRefund->where('id',(int)($d['refund_id']??0))->where('status',$a==='refundpost'?'Disetujui':'Diajukan')->first();$this->check($r!==null,'Tidak ada refund yang sesuai.');
                $this->update('refund',$r->id,$a==='refundpost'?['status'=>'Dikembalikan','diproses_oleh'=>$uid,'dikembalikan_at'=>now()]:['status'=>$a==='refundapprove'?'Disetujui':'Ditolak','disetujui_oleh'=>$uid,'diputuskan_at'=>now()]);return;
            }
            if($a==='purchase'){
                $vendor=$this->row('vendor',(int)($d['vendor']??0));
                $po=$this->insert('pengadaan',['vendor_id'=>$vendor->id,'dibuat_oleh'=>$uid,'status'=>'Diajukan']);$count=0;
                foreach(DB::table('bahan_baku')->get() as $b){$q=$this->quantity($d['q'.$b->id]??0);if(!$q)continue;$c=$this->quantity($d['c'.$b->id]??0);$this->insert('detail_pengadaan',['pengadaan_id'=>$po,'bahan_baku_id'=>$b->id,'jumlah'=>$q,'harga'=>$c]);$count++;}
                $this->check($count>0,'Isi minimal satu bahan.');return;
            }
            if(in_array($a,['poapprove','poreject','poclose','receive'])){
                $po=$this->row('pengadaan',$id);
                if($a!=='receive'){
                    $this->check($po->status===($a==='poclose'?'Diterima sebagian':'Diajukan'),'Status pengadaan tidak sesuai.');
                    $this->update('pengadaan',$id,['status'=>['poapprove'=>'Disetujui','poreject'=>'Ditolak','poclose'=>'Ditutup sebagian'][$a],'diputuskan_oleh'=>$uid,'diputuskan_at'=>now(),'alasan'=>$a==='poapprove'?null:$reason()]);return;
                }
                $key=$this->validate($d,['key'=>'required|uuid'])['key'];
                $oldRequest=DB::table('penerimaan')->where('request_key',$key)->first();
                if($oldRequest){$this->check((int)$oldRequest->pengadaan_id===$id&&(int)$oldRequest->diterima_oleh===(int)$uid,'Kunci penerimaan sudah digunakan.');return;}
                $this->check(in_array($po->status,['Disetujui','Diterima sebagian']),'Pengadaan belum disetujui atau sudah ditutup.');
                $rec=$this->insert('penerimaan',['pengadaan_id'=>$id,'diterima_oleh'=>$uid,'request_key'=>$key]);$count=0;$complete=true;
                foreach(DB::table('detail_pengadaan')->where('pengadaan_id',$id)->get() as $i){
                    $old=DB::table('detail_penerimaan')->where('detail_pengadaan_id',$i->id)->whereNull('detail_retur_id')->sum('jumlah');$q=$this->quantity($d['q'.$i->bahan_baku_id]??0);
                    $this->check(round($old+$q,4)<=(float)$i->jumlah,'Penerimaan melebihi pengadaan.');
                    if($q){$rid=$this->insert('detail_penerimaan',['penerimaan_id'=>$rec,'detail_pengadaan_id'=>$i->id,'jumlah'=>$q,'harga'=>$i->harga]);$this->stock($i->bahan_baku_id,$q,$i->harga,'Penerimaan',['detail_penerimaan_id'=>$rid],$uid);$count++;}
                    if(round($old+$q,4)<(float)$i->jumlah)$complete=false;
                }
                $this->check($count>0,'Isi jumlah penerimaan.');$this->update('pengadaan',$id,['status'=>$complete?'Selesai':'Diterima sebagian']);return;
            }
            if($a==='replacegoods'){
                $r=$this->row('retur',$id);$this->check($r->status==='Dibukukan','Retur belum disetujui.');
                $line=DB::table('detail_retur')->where('retur_id',$id)->first();abort_unless($line,404);
                $key=$this->validate($d,['key'=>'required|uuid'])['key'];if(DB::table('penerimaan')->where('request_key',$key)->exists())return;
                $n=$this->quantity($d['qty']??null,true);$old=DB::table('detail_penerimaan')->where('detail_retur_id',$line->id)->sum('jumlah');
                $this->check(round($old+$n,4)<=(float)$line->jumlah,'Penggantian melebihi retur.');
                $src=$this->row('detail_penerimaan',$line->detail_penerimaan_id);$item=$this->row('detail_pengadaan',$src->detail_pengadaan_id);
                $receipt=$this->insert('penerimaan',['pengadaan_id'=>$item->pengadaan_id,'diterima_oleh'=>$uid,'request_key'=>$key]);
                $new=$this->insert('detail_penerimaan',['penerimaan_id'=>$receipt,'detail_pengadaan_id'=>$item->id,'detail_retur_id'=>$line->id,'jumlah'=>$n,'harga'=>$src->harga]);
                $this->stock($item->bahan_baku_id,$n,$src->harga,'Pengganti retur',['detail_penerimaan_id'=>$new],$uid);return;
            }
            if($a==='return'){
                $v=$this->validate($d,['source'=>'required|integer','qty'=>'required|numeric|gt:0','reason'=>'required|string|max:500']);
                $line=$this->row('detail_penerimaan',$v['source']);$q=$this->quantity($v['qty'],true);
                $r=$this->insert('retur',['penerimaan_id'=>$line->penerimaan_id,'dibuat_oleh'=>$uid,'status'=>'Diajukan']);
                $this->insert('detail_retur',['retur_id'=>$r,'detail_penerimaan_id'=>$line->id,'jumlah'=>$q,'alasan'=>$v['reason'],'nilai_klaim'=>round($q*$line->harga,4)]);return;
            }
            if(in_array($a,['approveret','rejectret'])){
                $r=$this->row('retur',$id);$this->check($r->status==='Diajukan','Retur sudah diputuskan.');
                if($a==='approveret')foreach(DB::table('detail_retur')->where('retur_id',$id)->get() as $line){
                    $src=$this->row('detail_penerimaan',$line->detail_penerimaan_id);$item=$this->row('detail_pengadaan',$src->detail_pengadaan_id);
                    $used=DB::table('detail_retur as d')->join('retur as r','r.id','=','d.retur_id')->where('r.status','Dibukukan')->where('d.detail_penerimaan_id',$src->id)->sum('d.jumlah');
                    $this->check(round($used+$line->jumlah,4)<=(float)$src->jumlah,'Retur melebihi penerimaan.');
                    $this->stock($item->bahan_baku_id,-$line->jumlah,0,'Retur',['detail_retur_id'=>$line->id],$uid);
                }
                $this->update('retur',$id,['status'=>$a==='approveret'?'Dibukukan':'Ditolak','disetujui_oleh'=>$uid,'diputuskan_at'=>now()]);return;
            }
            if($a==='adjust'){
                $v=$this->validate($d,['ingredient'=>'required|integer','type'=>'required|in:Waste,Opname surplus,Opname minus,Saldo awal','qty'=>'required|numeric|gt:0','cost'=>'required|numeric|min:0','reason'=>'required|string|max:500']);$b=$this->row('bahan_baku',$v['ingredient']);
                $this->insert('penyesuaian_stok',['bahan_baku_id'=>$b->id,'dibuat_oleh'=>$uid,'jenis'=>$v['type'],'jumlah'=>$this->quantity($v['qty'],true),'biaya'=>$this->quantity($v['cost']),'stok_sebelum'=>$b->stok_fisik,'versi_stok'=>$b->versi_stok,'alasan'=>$v['reason'],'status'=>'Diajukan']);return;
            }
            if(in_array($a,['approveadj','rejectadj'])){
                $r=$this->row('penyesuaian_stok',$id);$this->check($r->status==='Diajukan','Penyesuaian sudah diputuskan.');
                if($a==='approveadj'){
                    $b=$this->row('bahan_baku',$r->bahan_baku_id);$this->check((int)$b->versi_stok===(int)$r->versi_stok,'Stok berubah. Tolak dan ajukan ulang.');
                    $delta=in_array($r->jenis,['Waste','Opname minus'])?-$r->jumlah:$r->jumlah;
                    if($r->jenis==='Saldo awal')$this->check(!DB::table('kartu_stok')->where('bahan_baku_id',$b->id)->exists(),'Saldo awal hanya sekali.');
                    $this->check($b->stok_fisik+$delta>=0,'Jumlah melebihi stok fisik.');
                    // Jika stok rusak, lepaskan pesanan terdampak terbaru sampai saldo cukup.
                    if($b->stok_fisik+$delta<$b->stok_reservasi){
                        $orders=DB::table('pesanan')->where('reservasi','allocated')->whereIn('id',DB::table('detail_pesanan as d')->join('kebutuhan_bahan_pesanan as k','k.detail_pesanan_id','=','d.id')->where('k.bahan_baku_id',$b->id)->select('d.pesanan_id'))->orderByDesc('id')->get();
                        foreach($orders as $o){if($this->row('bahan_baku',$b->id)->stok_reservasi<=$b->stok_fisik+$delta)break;$this->release($o,'Terkendala stok',$uid);}
                    }
                    $this->stock($b->id,$delta,$r->biaya,$r->jenis,['penyesuaian_stok_id'=>$id],$uid);
                }
                $this->update('penyesuaian_stok',$id,['status'=>$a==='approveadj'?'Dibukukan':'Ditolak','disetujui_oleh'=>$uid,'diputuskan_at'=>now()]);return;
            }
            if($a==='moderate'){$r=$this->row('ulasan',$id);$this->update('ulasan',$id,['is_visible'=>!$r->is_visible,'dimoderasi_oleh'=>$uid]);return;}
            if($a==='staff'){
                $v=$this->validate($d,['name'=>'required|string|max:100','email'=>'required|email|max:255','role'=>'required|in:warehouse,cashier','active'=>'required|in:0,1','password'=>$id?'nullable|string|min:8|max:72':'required|string|min:8|max:72']);
                if($id){$u=$this->row('users',$id);$this->check(in_array($this->row('roles',$u->role_id)->nama,['warehouse','cashier']),'Akun ini tidak dapat diubah.');}
                $email=strtolower($v['email']);$this->check(!DB::table('users')->where('email',$email)->where('id','<>',$id)->exists(),'Email sudah dipakai.');
                $data=['name'=>$v['name'],'email'=>$email,'role_id'=>DB::table('roles')->where('nama',$v['role'])->value('id'),'is_active'=>$v['active']==='1'];
                if(!empty($v['password']))$data['password']=Hash::make($v['password']);
                if($id)$this->update('users',$id,$data);else $this->insert('users',$data);return;
            }
        });
    }
}
