<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Product;
use App\Models\ResellerAgreement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResellerPaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private ResellerAgreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('Asia/Jakarta')->setTime(10, 0));
        Storage::fake('local');
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->actingAs($cashier)->withSession(['cashier_shift' => 'pagi']);
        $member = Member::create(['name' => 'Reseller Bukti', 'phone' => '08123456789']);
        $product = Product::create([
            'sku' => 'PROOF-001', 'category' => 'Pajamas', 'supplier' => 'Test',
            'name' => 'Product', 'color' => 'Biru', 'size' => 'All Size', 'selling_price' => 100000,
        ]);
        $this->agreement = ResellerAgreement::create([
            'request_key' => (string) Str::uuid(), 'member_id' => $member->id, 'created_by' => $cashier->id,
            'pickup_date' => today()->toDateString(), 'return_due_date' => today()->toDateString(),
            'payment_schedule_type' => 'none', 'return_value_handling' => 'agreement',
        ]);
        $this->agreement->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100000]);
    }

    public static function methods(): array
    {
        return ['cash' => ['cash'], 'transfer' => ['transfer'], 'other' => ['other']];
    }

    private function data(string $method = 'cash'): array
    {
        return ['type' => 'payment', 'paid_at' => today()->toDateString(), 'amount' => 25000, 'method' => $method];
    }

    private function proof(): \Illuminate\Http\Testing\File
    {
        return UploadedFile::fake()->createWithContent('bukti.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP1sAAAAASUVORK5CYII='
        ));
    }

    private function paymentUrl(): string
    {
        return '/reseller/'.$this->agreement->id.'/pembayaran';
    }

    #[DataProvider('methods')]
    public function test_cashier_must_upload_proof_for_every_payment_method(string $method): void
    {
        $this->post($this->paymentUrl(), $this->data($method))->assertSessionHasErrors('proof');
        $this->assertDatabaseCount('reseller_payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[DataProvider('methods')]
    public function test_proof_is_saved_privately_and_included_in_printable_receipt(string $method): void
    {
        $this->post($this->paymentUrl(), [...$this->data($method), 'proof' => $this->proof()])
            ->assertSessionHasNoErrors()->assertRedirect();
        $payment = $this->agreement->payments()->sole();
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertSame(25000.0, (float) $payment->amount);
        $this->assertSame(75000.0, (float) $payment->balance_snapshot);
        $url = route('reseller.payment-proof', [$this->agreement, $payment]);
        $this->get(route('reseller.payment-receipt', [$this->agreement, $payment]))
            ->assertOk()->assertSee('LAMPIRAN BUKTI PEMBAYARAN')->assertSee($url, false);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $other = $this->agreement->replicate();
        $other->request_key = (string) Str::uuid();
        $other->save();
        $this->get(route('reseller.payment-proof', [$other, $payment]))->assertNotFound();

        DB::table('branches')->insert(['id' => 2, 'name' => 'Other Branch']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'branch_id' => 2]));
        $this->get($url)->assertNotFound();
        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    }

    public function test_invalid_and_oversized_files_are_rejected_without_recording_payment(): void
    {
        foreach ([UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'), $this->proof()->size(5121)] as $file) {
            $this->post($this->paymentUrl(), [...$this->data(), 'proof' => $file])->assertSessionHasErrors('proof');
        }
        $this->assertDatabaseCount('reseller_payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_payment_over_balance_does_not_leave_uploaded_file(): void
    {
        $this->post($this->paymentUrl(), [
            ...$this->data(), 'amount' => 100001, 'proof' => $this->proof(),
        ])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('reseller_payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_legacy_payment_without_attachment_still_has_printable_receipt(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post($this->paymentUrl(), $this->data())->assertSessionHasNoErrors();
        $payment = $this->agreement->payments()->sole();
        $this->get(route('reseller.payment-receipt', [$this->agreement, $payment]))
            ->assertOk()->assertSee('Belum ada lampiran bukti pembayaran');
        $this->get(route('reseller.payment-proof', [$this->agreement, $payment]))->assertNotFound();
    }
}
