<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Services\CafeService;
use App\Services\CafeState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CafeController extends Controller
{
    public function home(Request $r){return redirect($this->landing($r->user()));}
    private function landing($u){$role=$u?->role->nama??'guest';return '/cafe/'.$role.'/'.(in_array($role,['guest','customer'])?'home':'dashboard');}
    public function page(Request $r,$role,$page){
        $pages=['guest'=>['home','menu','login','register'],'customer'=>['home','menu','cart','orders','account'],'cashier'=>['dashboard','pos','orders','account'],'warehouse'=>['dashboard','inventory','procurement','account'],'owner'=>['dashboard','menu','inventory','procurement','orders','reports','staff','account']];
        abort_unless(isset($pages[$role])&&in_array($page,$pages[$role],true),404);
        if($role!=='guest'){
            if(!$r->user())return redirect('/cafe/guest/login');
            abort_unless($r->user()->is_active&&$r->user()->role->nama===$role,403);
        }elseif($r->user())return redirect($this->landing($r->user()));
        return view('preview.'.$role.'.'.$page,compact('role','page'));
    }
    public function state(Request $r,CafeState $state,CafeService $svc){abort_if($r->user()&&!$r->user()->is_active,403);return response()->json($state->get($r->user(),$svc))->header('Cache-Control','no-store');}
    public function login(Request $r){$v=$r->validate(['email'=>'required|email','password'=>'required|string|max:72']);if(!Auth::attempt(['email'=>strtolower($v['email']),'password'=>$v['password'],'is_active'=>true]))throw ValidationException::withMessages(['email'=>'Email atau password salah, atau akun tidak aktif.']);$r->session()->regenerate();return ['redirect'=>$this->landing($r->user())];}
    public function register(Request $r){$v=$r->validate(['name'=>'required|string|max:100','email'=>'required|email|max:255','password'=>'required|string|min:8|max:72','confirm'=>'required|same:password']);$email=strtolower($v['email']);if(User::where('email',$email)->exists())throw ValidationException::withMessages(['email'=>'Email sudah terdaftar.']);$u=User::create(['name'=>$v['name'],'email'=>$email,'password'=>Hash::make($v['password']),'role_id'=>DB::table('roles')->where('nama','customer')->value('id'),'is_active'=>true]);Auth::login($u);$r->session()->regenerate();return ['redirect'=>$this->landing($u)];}
    public function logout(Request $r){Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return ['redirect'=>'/'];}
    public function profile(Request $r){$v=$r->validate(['name'=>'required|string|max:100','email'=>'required|email|max:255']);$v['email']=strtolower($v['email']);if(User::where('email',$v['email'])->where('id','<>',$r->user()->id)->exists())throw ValidationException::withMessages(['email'=>'Email sudah dipakai.']);$r->user()->update($v);return ['ok'=>true];}
    public function password(Request $r){$v=$r->validate(['current'=>'required|string','password'=>'required|string|min:8|max:72','confirm'=>'required|same:password']);if(!Hash::check($v['current'],$r->user()->password))throw ValidationException::withMessages(['current'=>'Password saat ini salah.']);$r->user()->update(['password'=>Hash::make($v['password'])]);$r->session()->regenerate();return ['ok'=>true];}
    public function action(Request $r,CafeService $svc,$action){$result=$svc->action($action,$r->all(),$r->user());return ['ok'=>true]+($result??[]);}
    public function report(Request $r){
        $v=$r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $filter=function($q,$col)use($v){if(!empty($v['from']))$q->whereDate($col,'>=',$v['from']);if(!empty($v['to']))$q->whereDate($col,'<=',$v['to']);return $q;};
        $sales=$filter(DB::table('detail_pesanan as d')->join('pesanan as p','p.id','=','d.pesanan_id')->where('p.status','Selesai'),'p.selesai_at');
        $gross=(int)(clone $sales)->selectRaw('COALESCE(SUM(d.harga*d.jumlah),0) as total')->value('total');
        $cost=(float)$filter(DB::table('kebutuhan_bahan_pesanan as k')->join('detail_pesanan as d','d.id','=','k.detail_pesanan_id')->join('pesanan as p','p.id','=','d.pesanan_id')->where('p.status','Selesai'),'p.selesai_at')->sum('k.biaya');
        $refund=(int)$filter(DB::table('refund as r')->join('pembayaran as b','b.id','=','r.pembayaran_id')->join('pesanan as p','p.id','=','b.pesanan_id')->where('p.status','Selesai')->where('r.status','Dikembalikan'),'r.dikembalikan_at')->sum('r.nominal');
        $menu=(clone $sales)->join('menu as m','m.id','=','d.menu_id')->groupBy('m.id','m.nama')->selectRaw('m.nama as name, SUM(d.jumlah) as qty, SUM(d.harga*d.jumlah) as gross')->orderByDesc('qty')->get();
        return ['gross'=>$gross,'refund'=>$refund,'cost'=>$cost,'net'=>$gross-$refund,'margin'=>$gross-$refund-$cost,'menu'=>$menu];
    }
}
