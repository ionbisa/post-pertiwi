<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BranchRegistersTest extends TestCase
{
    use RefreshDatabase;

    public function test_simultaneous_cashiers_have_private_reconciliations_and_branch_stock(): void
    {
        $this->withoutVite();
        $this->travelTo(today()->setTime(10, 0));
        $this->seed(DatabaseSeeder::class);
        $master = User::factory()->create(['role'=>'master_admin']);
        $this->actingAs($master)->post('/cabang', ['name'=>'Kuningan'])->assertSessionHasNoErrors();
        $east = DB::table('branches')->where('name','Kuningan')->value('id');
        $admin = User::factory()->create(['role'=>'admin','branch_id'=>$east]);
        $this->actingAs($admin)->post('/cabang', ['name'=>'Cabang lain'])->assertForbidden();
        $product = Product::create(['sku'=>'TRIAL','category'=>'Gamis','supplier'=>'Tes','name'=>'A','color'=>'Biru','size'=>'All Size','selling_price'=>100000]);
        foreach ([$master,$admin] as $manager) {
            $this->actingAs($manager)->post('/transaksi', [
                'type'=>'receipt','occurred_at'=>today()->toDateString(),'quantity'=>5,'unit_price'=>100000,
                'product_id'=>$product->id,'request_key'=>(string) Str::uuid(),
            ])->assertSessionHasNoErrors();
        }
        $staff = [];
        foreach ([1,1,$east] as $index=>$branch) {
            $person = $staff[] = User::factory()->create(['role'=>'cashier','branch_id'=>$branch,'name'=>'Siti']);
            $this->flushSession();
            $this->actingAs($person)->post('/pilih-sift',['shift'=>'pagi'])->assertRedirect('/transaksi');
            $this->post('/transaksi',[
                'type'=>'retail_sale','occurred_at'=>today()->toDateString(),'channel'=>'offline',
                'customer_tier'=>'public','items'=>[['product_id'=>$product->id,'quantity'=>1]],
                'payment_method'=>$index===1?'transfer':'cash','request_key'=>(string) Str::uuid(),
            ])->assertSessionHasNoErrors();
            $this->get('/rekap-kasir')->assertInertia(fn ($page)=>$page->has('sessions',1)
                ->where('sessions.0.expected',$index===1?0:100000)->where('sessions.0.status','active'));
        }
        $this->assertSame(3,DB::table('register_sessions')->whereNotNull('active_user')->count());
        $foreign = DB::table('documents')->where('created_by',$staff[0]->id)->value('id');
        $this->get('/invoice/'.$foreign)->assertNotFound();
        $this->get('/stok')->assertInertia(fn ($page)=>$page->has('balances',1)->where('balances.0.quantity',4));
        $this->post('/shift/tutup')->assertRedirect('/report');
        $session = DB::table('register_sessions')->where('user_id',$person->id)->value('id');
        $this->post('/rekap-kasir/'.$session,['deposited'=>95000,'notes'=>'Cek kembalian'])->assertSessionHasNoErrors();
        $this->post('/rekap-kasir/'.$session,['deposited'=>100000])->assertStatus(409);
        $this->post('/rekap-kasir/1',['deposited'=>0])->assertNotFound();
        $this->actingAs($admin)->get('/rekap-kasir?branch=1')->assertInertia(fn ($page)=>$page->has('sessions',1)
            ->where('sessions.0.difference',-5000)->where('sessions.0.notes','Cek kembalian'));
        $this->get('/transaksi')->assertInertia(fn ($page)=>$page->has('documents',2));
        $this->actingAs($master)->get('/rekap-kasir')->assertInertia(fn ($page)=>$page->has('sessions',3));
        $this->get('/rekap-kasir?branch=1&status=active')->assertInertia(fn ($page)=>$page->has('sessions',2));
        $this->get('/report?section=shifts')->assertInertia(fn ($page)=>$page->has('shiftSummary',3));
    }
}
