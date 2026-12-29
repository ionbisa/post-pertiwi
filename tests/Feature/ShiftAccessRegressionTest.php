<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\ResellerAgreement;
use App\Models\ResellerPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShiftAccessRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('Asia/Jakarta')->setTime(10, 0));
    }

    public function test_cashier_must_start_a_shift_before_accessing_operations(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->actingAs($cashier);
        $this->get('/')->assertOk();
        $this->get('/transaksi')->assertRedirect('/');
        $this->get('/stok')->assertRedirect('/');
        $this->post('/transaksi', ['type' => 'retail_sale'])->assertRedirect('/');
        $this->assertDatabaseCount('documents', 0);

        $this->post('/pilih-sift', ['shift' => 'sore'])->assertSessionHasErrors('shift');
        $this->assertDatabaseCount('register_sessions', 0);
        $this->post('/pilih-sift', ['shift' => 'pagi'])->assertSessionHasNoErrors()->assertRedirect('/transaksi');
        $this->get('/transaksi')->assertOk();
        $this->assertDatabaseCount('register_sessions', 1);

        $this->post('/shift/tutup')->assertRedirect('/report');
        $this->get('/transaksi')->assertRedirect('/');
        $this->post('/pilih-sift', ['shift' => 'pagi'])->assertForbidden();
    }

    public function test_a_second_device_cannot_take_over_an_active_cashier_shift(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->actingAs($cashier)->post('/pilih-sift', ['shift' => 'pagi'])->assertSessionHasNoErrors();
        $register = DB::table('register_sessions')->sole();
        $this->flushSession();

        $this->actingAs($cashier)->post('/pilih-sift', ['shift' => 'pagi'])->assertSessionHasErrors('shift');
        $this->assertDatabaseCount('register_sessions', 1);
        $this->assertDatabaseHas('register_sessions', ['id' => $register->id, 'active_user' => $cashier->id, 'ended_at' => null]);
    }

    public function test_cashier_cannot_annotate_another_cashiers_payment_but_can_annotate_their_own(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $member = Member::create(['name' => 'Reseller Test']);
        $agreement = ResellerAgreement::create([
            'request_key' => (string) Str::uuid(), 'member_id' => $member->id, 'created_by' => $owner->id,
            'pickup_date' => today()->toDateString(), 'return_due_date' => today()->toDateString(),
            'payment_schedule_type' => 'none', 'return_value_handling' => 'agreement',
        ]);
        $payment = $agreement->payments()->create([
            'created_by' => $owner->id, 'type' => 'payment', 'amount' => '10000.00',
            'method' => 'cash', 'paid_at' => today()->toDateString(),
        ]);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->actingAs($cashier)->post('/pilih-sift', ['shift' => 'pagi'])->assertSessionHasNoErrors();
        $note = ['transaction_type' => 'reseller_payment', 'transaction_id' => $payment->id, 'note' => 'Pembayaran sudah diperiksa.'];
        $this->post('/report/catatan-transaksi', $note)->assertNotFound();
        $this->assertDatabaseCount('cashier_transaction_notes', 0);

        $payment->update(['created_by' => $cashier->id]);
        $this->post('/report/catatan-transaksi', $note)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cashier_transaction_notes', [...$note, 'created_by' => $cashier->id]);
    }
}
