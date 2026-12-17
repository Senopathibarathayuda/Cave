<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\User;
class CaveFlowTest extends TestCase
{
    use RefreshDatabase;
    protected $seed = true;
    protected function beforeRefreshingDatabase()
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'cave_test' || !app()->environment('testing') || config('database.connections.pgsql.host') !== 'db' || \Illuminate\Support\Facades\DB::selectOne('SELECT current_database() AS dbname')->dbname !== 'cave_test') {
            throw new \RuntimeException('Tes hanya boleh menggunakan PostgreSQL cave_test.');
        }
    }
    private function account($role){return User::where('email',$role.'@cave.test')->firstOrFail();}
    public function test_guest_cannot_access_owner_or_modify_data(): void
    {
        $this->get('/cafe/owner/dashboard')->assertRedirect('/cafe/guest/login');
        $this->postJson('/data/action/checkout',[])->assertUnauthorized();
        $this->getJson('/data/state')->assertOk()->assertJsonPath('ingredients',[]);
        $this->actingAs($this->account('customer'))->get('/cafe/owner/dashboard')->assertForbidden();
        $this->postJson('/data/category',['name'=>'X'])->assertForbidden();
    }
    public function test_checkout_and_production_are_consistent(): void
    {
        $customer=$this->account('customer');$cashier=$this->account('cashier');$menu=DB::table('menu')->where('nama','House Latte')->value('id');$milk=DB::table('bahan_baku')->where('nama','Susu segar')->value('id');
        $initial=DB::table('bahan_baku')->find($milk)->stok_fisik;
        $key=(string)Str::uuid();$data=['key'=>$key,'cart'=>[$menu=>2],'service'=>'Takeaway','payment'=>'Tunai'];
        $this->actingAs($customer)->postJson('/data/action/checkout',$data)->assertOk();
        $this->postJson('/data/action/checkout',$data)->assertOk();
        $o=DB::table('pesanan')->where('checkout_key',$key)->first();
        $this->assertEquals(300,DB::table('bahan_baku')->find($milk)->stok_reservasi);
        $this->actingAs($cashier)->postJson('/data/action/pay',['id'=>$o->id,'key'=>(string)Str::uuid()])->assertOk();
        $this->postJson('/data/action/advance',['id'=>$o->id,'expected'=>'Antrean'])->assertOk();
        $this->postJson('/data/action/advance',['id'=>$o->id,'expected'=>'Antrean'])->assertUnprocessable();
        $this->assertEquals($initial-300,DB::table('bahan_baku')->find($milk)->stok_fisik);
        $this->assertEquals(0,DB::table('bahan_baku')->find($milk)->stok_reservasi);
        $this->postJson('/data/action/advance',['id'=>$o->id,'expected'=>'Diproses'])->assertOk();
        $this->postJson('/data/action/advance',['id'=>$o->id,'expected'=>'Siap disajikan'])->assertOk();
        $this->actingAs($customer)->postJson('/data/action/review',['id'=>$o->id,'product'=>$menu,'rating'=>5])->assertOk();
        $this->assertDatabaseCount('ulasan',1);
    }
    public function test_procurement_partial_receipt_and_retur(): void
    {
        $b=DB::table('bahan_baku')->where('nama','Susu segar')->first();
        $vendor=DB::table('vendor')->first();
        $this->actingAs($this->account('warehouse'))->postJson('/data/action/purchase',['vendor'=>$vendor->id,'q'.$b->id=>1000,'c'.$b->id=>20])->assertOk();
        $po=DB::table('pengadaan')->latest('id')->first();
        $receipt=['id'=>$po->id,'q'.$b->id=>600,'key'=>(string)Str::uuid()];
        $this->postJson('/data/action/receive',$receipt)->assertUnprocessable();
        $this->actingAs($this->account('owner'))->postJson('/data/action/poapprove',['id'=>$po->id])->assertOk();
        $this->actingAs($this->account('warehouse'))->postJson('/data/action/receive',$receipt)->assertOk();
        $this->postJson('/data/action/receive',$receipt)->assertOk();
        $this->assertEquals($b->stok_fisik+600,DB::table('bahan_baku')->find($b->id)->stok_fisik);
        $source=DB::table('detail_penerimaan')->latest('id')->first();
        $this->postJson('/data/action/return',['source'=>$source->id,'qty'=>100,'reason'=>'Kemasan rusak'])->assertOk();
        $ret=DB::table('retur')->latest('id')->first();
        $this->actingAs($this->account('owner'))->postJson('/data/action/approveret',['id'=>$ret->id])->assertOk();
        $this->actingAs($this->account('warehouse'))->postJson('/data/action/replacegoods',['id'=>$ret->id,'qty'=>100,'key'=>(string)Str::uuid()])->assertOk();
        $this->assertEquals($b->stok_fisik+600,DB::table('bahan_baku')->find($b->id)->stok_fisik);
    }
    public function test_qris_checkout_waits_for_cashier(): void
    {
        $menu=DB::table('menu')->where('nama','House Latte')->value('id');
        $key=(string)Str::uuid();
        $data=['key'=>$key,'cart'=>[$menu=>1],'service'=>'Takeaway','payment'=>'QRIS'];
        $response=$this->actingAs($this->account('customer'))->postJson('/data/action/checkout',$data)->assertOk();
        $id=$response->json('order_id');
        $this->assertNotNull($id);
        $this->postJson('/data/action/checkout',$data)->assertJsonPath('order_id',$id);
        $this->assertDatabaseHas('pesanan',['id'=>$id,'status'=>'Menunggu pembayaran']);
        $this->assertDatabaseMissing('pembayaran',['pesanan_id'=>$id]);
        $pay=['id'=>$id,'key'=>(string)Str::uuid()];
        $this->postJson('/data/action/pay',$pay)->assertForbidden();

        $this->actingAs($this->account('cashier'))->postJson('/data/action/pay',$pay)->assertOk();
        $this->assertDatabaseHas('pesanan',['id'=>$id,'status'=>'Antrean']);
        $this->postJson('/data/action/pay',$pay)->assertUnprocessable();
        $this->assertDatabaseCount('pembayaran',1);
    }
}
