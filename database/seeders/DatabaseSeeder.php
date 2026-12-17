<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Services\CafeService;
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $svc=app(CafeService::class);
        $svc->atomic(function()use($svc){
            if(DB::table('roles')->exists())return;
            $accounts=[];
            foreach(['owner'=>'Owner Cave','warehouse'=>'Petugas Gudang','cashier'=>'Kasir Cave','customer'=>'Pelanggan Cave'] as $role=>$name){
                $rid=$svc->insert('roles',['nama'=>$role]);
                $accounts[$role]=$svc->insert('users',['role_id'=>$rid,'name'=>$name,'email'=>$role.'@cave.test','password'=>Hash::make($this->seedPassword($role)),'is_active'=>true]);
            }
            $units=[];foreach(['g','ml','pcs'] as $u)$units[$u]=$svc->insert('satuan',['nama'=>$u]);
            $cats=[];foreach(['Coffee','Non-coffee','Bakery'] as $c)$cats[$c]=$svc->insert('kategori_menu',['nama'=>$c]);
            $ingredients=[];
            foreach([['Biji kopi','g',2400,600,180],['Susu segar','ml',5800,2000,20],['Gula aren','g',850,300,35],['Matcha','g',120,150,400],['Croissant','pcs',12,5,10000],['Air mineral','ml',7000,2000,2]] as [$name,$unit,$qty,$min,$cost]){
                $id=$svc->insert('bahan_baku',['nama'=>$name,'satuan_id'=>$units[$unit],'stok_minimum'=>$min]);$ingredients[]=$id;
                $adj=$svc->insert('penyesuaian_stok',['bahan_baku_id'=>$id,'dibuat_oleh'=>$accounts['warehouse'],'disetujui_oleh'=>$accounts['owner'],'jenis'=>'Saldo awal','jumlah'=>$qty,'biaya'=>$cost,'stok_sebelum'=>0,'versi_stok'=>0,'alasan'=>'Saldo awal seeder','status'=>'Dibukukan','diputuskan_at'=>now()]);
                $svc->stock($id,$qty,$cost,'Saldo awal',['penyesuaian_stok_id'=>$adj],$accounts['owner']);
            }
            foreach([
                ['House Latte','Coffee',28000,'Espresso dan susu segar.','latte',[[0,18],[1,150]]],
                ['Americano','Coffee',22000,'Espresso dengan karakter kopi yang bersih.','americano',[[0,18],[5,180]]],
                ['Matcha Cloud','Non-coffee',32000,'Matcha dengan susu segar.','matcha',[[3,5],[1,150]]],
                ['Butter Croissant','Bakery',24000,'Pastry berlapis dengan aroma butter.','croissant',[[4,1]]],
                ['Aren Latte','Coffee',30000,'Espresso, susu dan gula aren.','aren',[[0,18],[1,150],[2,20]]],
            ] as [$name,$cat,$price,$desc,$photo,$recipe]){
                $id=$svc->insert('menu',['kategori_menu_id'=>$cats[$cat],'nama'=>$name,'harga'=>$price,'deskripsi'=>$desc,'foto'=>$photo,'is_active'=>true]);
                foreach($recipe as [$i,$qty])$svc->insert('resep_menu',['menu_id'=>$id,'bahan_baku_id'=>$ingredients[$i],'jumlah'=>$qty]);
            }
            foreach(['Kebun Kopi Nusantara','Fresh Dairy Supply'] as $name)$svc->insert('vendor',['nama'=>$name,'kontak'=>'Tim penjualan']);
        });
    }

    private function seedPassword(string $role): string
    {
        if (!app()->environment('production')) {
            return 'Cave12345!';
        }

        $password = env('CAVE_' . strtoupper($role) . '_PASSWORD');

        if (!is_string($password) ||
            strlen($password) < 16 ||
            strlen($password) > 72) {
            throw new \RuntimeException(
                'Password deployment belum sesuai untuk role ' . $role
            );
        }

        return $password;
    }
}
