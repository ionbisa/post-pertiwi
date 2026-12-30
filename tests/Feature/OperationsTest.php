<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Member;
use App\Models\Product;
use App\Models\ResellerAgreement;
use App\Models\StockLocation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use App\Services\InventoryService;
use App\Services\ProductThumbnail;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::factory()->create();
        $this->product = Product::create(['sku' => 'PF-PJ-02-M001-HJA-AS', 'category' => 'Pajamas', 'supplier' => 'Citra', 'name' => 'Floral Blue', 'color' => 'Biru', 'size' => 'All Size', 'selling_price' => 185000]);
    }

    private function record(string $type, int $qty, array $extra = [])
    {
        return $this->actingAs($this->owner)->post('/transaksi', array_merge(['request_key' => (string) Str::uuid(), 'type' => $type, 'occurred_at' => today()->toDateString(), 'product_id' => $this->product->id, 'quantity' => $qty, 'unit_price' => 125000, 'channel' => 'whatsapp', 'notes' => 'Catatan pengujian'], $extra));
    }

    private function member(): Member
    {
        $m = Member::create(['name' => 'Member A']);
        StockLocation::create(['name' => 'Titipan A', 'type' => 'consignment', 'member_id' => $m->id]);

        return $m;
    }

    public function test_guest_cannot_read_or_write_operations(): void
    {
        foreach (['/', '/produk', '/member', '/stok', '/transaksi'] as $route) {
            $this->get($route)->assertRedirect('/login');
        }
        $this->post('/produk', [])->assertRedirect('/login');
    }

    public function test_member_requires_contact_details_but_notes_are_optional(): void
    {
        $this->actingAs($this->owner)->post('/member', [])
            ->assertSessionHasErrors(['name', 'phone', 'address']);
        $this->assertDatabaseCount('members', 0);

        $data = ['name' => 'Member baru', 'phone' => '08123456789', 'address' => 'Jakarta'];
        $this->post('/member', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('members', [...$data, 'notes' => null]);
    }

    public function test_admins_can_manage_members_and_cannot_delete_transaction_history(): void
    {
        $data = ['name' => 'Member baru', 'phone' => '08123456789', 'address' => 'Jakarta'];
        foreach (['admin', 'master_admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->post('/member', $data)->assertSessionHasNoErrors();
            $member = Member::where('name', $data['name'])->sole();
            $location = $member->location;
            $url = '/member/'.$member->id;

            $this->patch($url, [...$data, 'name' => 'Nama baru'])->assertSessionHasNoErrors();
            $this->assertSame('Nama baru', $member->refresh()->name);
            $this->assertSame('Titipan Nama baru', $location->refresh()->name);

            $this->delete($url)->assertSessionHasNoErrors();
            $this->assertModelMissing($member);
            $this->assertModelMissing($location);
        }

        $member = $this->member();
        $url = '/member/'.$member->id;
        $this->actingAs(User::factory()->create(['role' => 'cashier']))
            ->withSession(['cashier_shift' => 'pagi'])
            ->patch($url, $data)->assertForbidden();
        $this->delete($url)->assertForbidden();

        $this->record('receipt', 5)->assertSessionHasNoErrors();
        $this->record('consignment', 2, ['member_id' => $member->id])->assertSessionHasNoErrors();
        $this->delete($url)->assertSessionHasErrors('member');
        $this->assertModelExists($member);
    }

    public function test_duplicate_sku_is_rejected(): void
    {
        $master = User::factory()->create(['role' => 'master_admin']);
        $this->actingAs($master)->post('/produk', $this->product->only('sku', 'category', 'supplier', 'name', 'color', 'size', 'selling_price'))->assertSessionHasErrors('sku');
    }

    public function test_defect_return_reduces_reseller_bill_to_zero_and_prints_lunas_snapshot(): void
    {
        $product = Product::create(['sku' => 'RESELLER-DEFECT-1', 'category' => 'Pajamas', 'supplier' => 'Citra', 'name' => 'Floral', 'color' => 'Biru', 'size' => 'All Size', 'selling_price' => 150000, 'reseller_price' => 100000]);
        $agreement = $this->createResellerAgreement($product, 1);

        $this->actingAs($this->owner)->post("/reseller/{$agreement->id}/setoran-retur", [
            'action' => 'defect', 'product_id' => $product->id, 'quantity' => 1,
            'occurred_at' => today()->toDateString(), 'notes' => 'Jahitan rusak',
        ])->assertRedirect(route('reseller.stock-card', $agreement));

        $return = $agreement->documents()->where('type', 'consignment_return')->firstOrFail();
        $this->assertSame(0.0, (float) $return->reseller_total_due_snapshot);
        $this->assertSame(0.0, (float) $return->reseller_balance_snapshot);
        $this->assertTrue((bool) $return->reseller_fully_settled_snapshot);
        $this->assertSame('completed', $agreement->fresh()->status);
        $this->get(route('reseller.settlement-receipt', [$agreement, $return]))->assertOk()->assertSee('LUNAS')->assertSee('tidak ditagihkan');
    }

    public function test_unsold_product_return_is_recorded_as_sellable_return_and_reduces_bill(): void
    {
        $product = Product::create(['sku' => 'RESELLER-RETURN-1', 'category' => 'Pajamas', 'supplier' => 'Citra', 'name' => 'Floral', 'color' => 'Biru', 'size' => 'All Size', 'selling_price' => 150000, 'reseller_price' => 100000]);
        $agreement = $this->createResellerAgreement($product, 2);

        $this->actingAs($this->owner)->post("/reseller/{$agreement->id}/setoran-retur", [
            'action' => 'return', 'product_id' => $product->id, 'quantity' => 1,
            'occurred_at' => today()->toDateString(), 'notes' => 'Sisa barang tidak terjual',
        ])->assertRedirect(route('reseller.stock-card', $agreement));

        $return = $agreement->documents()->where('type', 'consignment_return')->firstOrFail();
        $this->assertSame('sellable', $return->items()->firstOrFail()->condition);
        $this->assertSame(100000.0, (float) $return->reseller_total_due_snapshot);
        $this->assertSame(100000.0, (float) $return->reseller_balance_snapshot);
        $this->get(route('reseller.settlement-receipt', [$agreement, $return]))->assertOk()->assertSee('BUKTI PENGEMBALIAN PRODUK');
    }

    public function test_exchange_snapshot_charges_only_the_replacement_price(): void
    {
        $original = Product::create(['sku' => 'RESELLER-EXCHANGE-OLD', 'category' => 'Pajamas', 'supplier' => 'Citra', 'name' => 'Motif Lama', 'color' => 'Biru', 'size' => 'All Size', 'selling_price' => 150000, 'reseller_price' => 100000]);
        $replacement = Product::create(['sku' => 'RESELLER-EXCHANGE-NEW', 'category' => 'Pajamas', 'supplier' => 'Citra', 'name' => 'Motif Baru', 'color' => 'Hijau', 'size' => 'All Size', 'selling_price' => 180000, 'reseller_price' => 120000]);
        $agreement = $this->createResellerAgreement($original, 1);
        app(InventoryService::class)->post([
            'request_key' => (string) Str::uuid(), 'type' => 'receipt', 'occurred_at' => today()->toDateString(),
            'product_id' => $replacement->id, 'quantity' => 1, 'unit_price' => 0,
        ], $this->owner->id);

        $this->actingAs($this->owner)->post("/reseller/{$agreement->id}/setoran-retur", [
            'action' => 'exchange', 'product_id' => $original->id, 'replacement_product_id' => $replacement->id,
            'quantity' => 1, 'occurred_at' => today()->toDateString(), 'notes' => 'Tukar motif',
        ])->assertRedirect(route('reseller.stock-card', $agreement));

        $replacementIssue = $agreement->documents()->where('type', 'consignment')->where('notes', 'like', 'Pengganti retur%')->firstOrFail();
        $this->assertSame(120000.0, (float) $replacementIssue->reseller_total_due_snapshot);
        $this->assertSame(120000.0, (float) $replacementIssue->reseller_balance_snapshot);
    }

    public function test_setoran_invoice_keeps_cumulative_payment_and_closes_only_when_goods_and_balance_are_settled(): void
    {
        $product = Product::create(['sku' => 'RESELLER-PAID-1', 'category' => 'Pajamas', 'supplier' => 'Citra', 'name' => 'Floral', 'color' => 'Biru', 'size' => 'All Size', 'selling_price' => 150000, 'reseller_price' => 100000]);
        $agreement = $this->createResellerAgreement($product, 2);
        $actor = $this->actingAs($this->owner);

        $actor->post("/reseller/{$agreement->id}/setoran-retur", [
            'action' => 'sale', 'product_id' => $product->id, 'quantity' => 1,
            'occurred_at' => today()->toDateString(),
        ])->assertRedirect();
        $firstSale = $agreement->documents()->where('type', 'consignment_sale')->latest('id')->firstOrFail();
        $this->assertSame(200000.0, (float) $firstSale->reseller_total_due_snapshot);
        $this->assertFalse((bool) $firstSale->reseller_fully_settled_snapshot);

        $actor->post("/reseller/{$agreement->id}/pembayaran", [
            'type' => 'payment', 'paid_at' => today()->toDateString(), 'amount' => 50000, 'method' => 'cash',
        ])->assertRedirect();
        $firstPayment = $agreement->payments()->latest('id')->firstOrFail();
        $this->assertSame(50000.0, (float) $firstPayment->total_paid_snapshot);
        $this->assertSame(150000.0, (float) $firstPayment->balance_snapshot);
        $this->assertFalse((bool) $firstPayment->fully_settled_snapshot);

        $actor->post("/reseller/{$agreement->id}/setoran-retur", [
            'action' => 'sale', 'product_id' => $product->id, 'quantity' => 1,
            'occurred_at' => today()->toDateString(),
        ])->assertRedirect();
        $actor->post("/reseller/{$agreement->id}/pembayaran", [
            'type' => 'payment', 'paid_at' => today()->toDateString(), 'amount' => 150000, 'method' => 'transfer',
        ])->assertRedirect();
        $lastPayment = $agreement->payments()->latest('id')->firstOrFail();
        $this->assertSame(200000.0, (float) $lastPayment->total_paid_snapshot);
        $this->assertSame(0.0, (float) $lastPayment->balance_snapshot);
        $this->assertTrue((bool) $lastPayment->fully_settled_snapshot);
        $this->assertSame('completed', $agreement->fresh()->status);
    }

    public function test_cashier_daily_log_and_report_are_scoped_to_the_active_shift(): void
    {
        $this->record('receipt', 1)->assertSessionHasNoErrors();
        $cashier = User::factory()->create(['role' => 'cashier', 'name' => 'Kasir Pagi']);
        $this->actingAs($cashier)->withSession(['cashier_shift' => 'pagi'])->post('/transaksi', [
            'request_key' => (string) Str::uuid(), 'type' => 'retail_sale',
            'occurred_at' => today()->toDateString(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_tier' => 'public', 'channel' => 'offline', 'payment_method' => 'cash',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('documents', ['created_by' => $cashier->id, 'cashier_shift' => 'pagi', 'type' => 'retail_sale']);
        $this->get('/transaksi')->assertInertia(fn ($page) => $page->component('Cashier')
            ->where('currentShift', 'pagi')->has('documents', 1));
        $this->get('/report')->assertInertia(fn ($page) => $page->component('CashierReport')
            ->where('shift', 'all')->where('activeShift', 'pagi')->has('transactions', 1)
            ->where('transactions.0.cashier', 'Kasir Pagi'));
    }

    public function test_cashier_report_is_open_without_active_shift_and_shift_change_choices_are_saved(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier', 'name' => 'Kasir Shift']);
        $this->actingAs($cashier)->withSession(['cashier_shift_closed' => true])
            ->get('/report')->assertOk()->assertInertia(fn ($page) => $page
                ->component('CashierReport')->where('shift', 'all'));
        $this->withSession(['cashier_shift' => 'sore'])
            ->get('/report')->assertOk()->assertInertia(fn ($page) => $page
                ->component('CashierReport')->where('shift', 'all')->where('activeShift', 'sore'));

        $now = Carbon::now('Asia/Jakarta')->setTime(15, 5);
        Carbon::setTestNow($now);
        try {
            $endAt = $now->copy()->startOfDay()->setTime(15, 0)->toIso8601String();
            $this->withSession([
                'cashier_shift' => 'pagi',
                'cashier_shift_started_at' => $now->copy()->subHours(6)->toIso8601String(),
                'cashier_shift_end_at' => $endAt,
                'cashier_shift_closed' => false,
            ])->post('/shift/lanjutkan', ['action' => 'replace', 'replacement_shift' => 'sore'])
                ->assertRedirect('/transaksi')->assertSessionHas('cashier_shift', 'sore');

            Carbon::setTestNow($now->copy()->setTime(22, 5));
            $tomorrowAtThree = $now->copy()->addDay()->setTime(15, 0)->toIso8601String();
            $this->post('/shift/lanjutkan', ['action' => 'overtime'])
                ->assertSessionHas('cashier_shift_overtime', true)
                ->assertSessionHas('cashier_shift_end_at', $tomorrowAtThree);

            $this->post('/shift/tutup')->assertRedirect('/report')
                ->assertSessionMissing('cashier_shift')->assertSessionHas('cashier_shift_closed', true);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cashier_cannot_access_or_annotate_another_cashiers_transactions(): void
    {
        $this->record('receipt', 1)->assertSessionHasNoErrors();
        $morningCashier = User::factory()->create(['role' => 'cashier', 'name' => 'Kasir Pagi']);
        $this->actingAs($morningCashier)->withSession(['cashier_shift' => 'pagi'])->post('/transaksi', [
            'request_key' => (string) Str::uuid(), 'type' => 'retail_sale',
            'occurred_at' => today()->toDateString(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_tier' => 'public', 'channel' => 'offline', 'payment_method' => 'cash',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $document = Document::where('created_by', $morningCashier->id)->where('type', 'retail_sale')->sole();

        $afternoonCashier = User::factory()->create(['role' => 'cashier', 'name' => 'Kasir Sore']);
        $this->flushSession();
        $this->actingAs($afternoonCashier)->withSession(['cashier_shift' => 'sore'])
            ->get('/report')->assertInertia(fn ($page) => $page->component('CashierReport')
                ->where('shift', 'all')->where('activeShift', 'sore')->has('transactions', 0));
        $this->post('/report/catatan-transaksi', [
            'transaction_type' => 'document', 'transaction_id' => $document->id,
            'note' => 'Pesanan sudah diperiksa bersama pelanggan.',
        ])->assertNotFound();
        $this->get('/invoice/'.$document->id)->assertForbidden();
        $this->delete('/transaksi/'.$document->id, ['order_revision' => 0])->assertForbidden();
        $this->get('/report?shift=pagi')->assertInertia(fn ($page) => $page->has('transactions', 0));
    }

    private function createResellerAgreement(Product $product, int $quantity): ResellerAgreement
    {
        app(InventoryService::class)->post([
            'request_key' => (string) Str::uuid(), 'type' => 'receipt', 'occurred_at' => today()->toDateString(),
            'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => 0,
        ], $this->owner->id);
        $member = $this->member();

        return app(InventoryService::class)->createResellerAgreement([
            'request_key' => (string) Str::uuid(), 'member_id' => $member->id,
            'pickup_date' => today()->toDateString(), 'return_due_date' => today()->toDateString(),
            'payment_schedule_type' => 'none', 'return_value_handling' => 'agreement',
            'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
        ], $this->owner->id);
    }

    public function test_mukenah_has_no_clothing_size_and_gamis_uses_standard_sizes(): void
    {
        $this->owner = User::factory()->create(["role" => "master_admin"]);
        $data = ['category' => 'Mukenah', 'name' => 'Melati', 'sku' => 'TEST-MK', 'color' => 'Putih',
            'supplier' => 'Citra', 'selling_price' => 150000, 'member_price' => 100000, 'reseller_price' => 120000];
        $this->actingAs($this->owner)->post('/produk', $data)->assertSessionHasNoErrors();
        $product = Product::where('sku', 'TEST-MK')->sole();
        $this->assertSame('Tanpa ukuran', $product->size);
        $this->record('receipt', 4, ['product_id' => $product->id])->assertSessionHasNoErrors();
        $this->record('retail_sale', 1, ['product_id' => $product->id])->assertSessionHasNoErrors();
        $this->get('/stok')->assertInertia(fn ($page) => $page
            ->where('balances.0.product.size', 'Tanpa ukuran')->where('balances.0.quantity', 3));
        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('salesBySize.0.label', 'Tanpa ukuran')->where('salesByCategory.0.label', 'Mukenah'));

        $gamis = [...$data, 'category' => 'Gamis', 'sku' => 'TEST-GM'];
        $this->post('/produk', $gamis)->assertSessionHasErrors('size');
        $this->post('/produk', $gamis + ['size' => 'Big Size'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['sku' => 'TEST-GM', 'size' => 'Big Size']);
        $this->patch('/produk/'.$product->id, $data + ['size' => 'All Size'])->assertSessionHasNoErrors();
        $this->assertSame('Tanpa ukuran', $product->refresh()->size);
    }

    public function test_product_photo_can_be_uploaded_and_viewed_by_staff(): void
    {
        $this->owner = User::factory()->create(['role' => 'master_admin']);
        Storage::fake('local');
        $data = $this->product->only('category', 'supplier', 'name', 'color', 'size', 'selling_price');
        $data['sku'] = 'PHOTO-SKU';
        $data['photo'] = UploadedFile::fake()->create('motif.txt', 1, 'text/plain');
        $this->actingAs($this->owner)->post('/produk', $data)->assertSessionHasErrors('photo');

        $data['photo'] = UploadedFile::fake()->createWithContent(
            'motif.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZ1sAAAAASUVORK5CYII='),
        );
        $this->post('/produk', $data)->assertSessionHasNoErrors();

        $product = Product::where('sku', 'PHOTO-SKU')->sole();
        Storage::disk('local')->assertExists($product->photo_path);
        $this->actingAs(User::factory()->create(['role' => 'cashier']))
            ->withSession(['cashier_shift' => 'pagi'])
            ->get($product->photo_url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->app['auth']->forgetGuards();
        $this->get($product->photo_url)->assertRedirect('/login');
    }

    public function test_private_thumbnails_and_catalog_follow_photo_replacement(): void
    {
        $disk = Storage::fake('local');
        $master = User::factory()->create(['role' => 'master_admin']);
        $data = $this->product->only('sku', 'category', 'supplier', 'name', 'color', 'size', 'selling_price');
        $data['sku'] = 'AAA-PHOTO';
        $this->actingAs($master)->post('/produk', $data + [
            'photo' => UploadedFile::fake()->image('large.jpg', 1200, 600),
        ])->assertSessionHasNoErrors();
        $product = Product::whereSku($data['sku'])->sole();
        $original = $product->photo_path;
        $bytes = $disk->get($original);
        $url = $product->thumbnail_url;
        $thumb = ProductThumbnail::path($original);
        $this->assertSame([400, 200], array_slice(getimagesize($disk->path($thumb)), 0, 2));
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertSame(86400, $response->baseResponse->getMaxAge());
        $this->assertSame($disk->get($thumb), $response->streamedContent());

        for ($i = 0; $i < 11; $i++) {
            Product::create(['sku' => "ZZ-$i"] + $data);
        }
        $this->get('/katalog-reseller')->assertInertia(fn ($page) => $page
            ->component('ResellerCatalog')->has('products', Product::count())
            ->where('products.0.thumbnail_url', $url)->missing('products.0.photo_path'));

        $this->patch('/produk/'.$product->id, $data + [
            'photo' => UploadedFile::fake()->image('small.png', 70, 90),
        ])->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertNotSame($url, $product->thumbnail_url);
        $this->get($url)->assertNotFound();
        $this->assertSame($bytes, $disk->get($original));
        $disk->assertMissing($thumb);
        $newThumb = ProductThumbnail::path($product->photo_path);
        $this->assertSame([70, 90], array_slice(getimagesize($disk->path($newThumb)), 0, 2));

        $this->app['auth']->forgetGuards();
        $this->get($product->thumbnail_url)->assertRedirect('/login');
        $this->actingAs($master)->delete('/produk/'.$product->id)->assertRedirect();
        $disk->assertMissing($newThumb);
        $disk->assertExists($product->photo_path);
    }

    public function test_legacy_thumbnail_command_is_repeatable_and_keeps_original(): void
    {
        $disk = Storage::fake('local');
        $source = UploadedFile::fake()->image('legacy.png', 600, 900)->store('product-photos', 'local');
        $this->product->update(['photo_path' => $source]);
        $bytes = $disk->get($source);
        $this->actingAs($this->owner)->get($this->product->thumbnail_url)
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->artisan('products:thumbnails')->expectsOutputToContain('Dibuat: 1')->assertSuccessful();
        $this->artisan('products:thumbnails')->expectsOutputToContain('dilewati: 1')->assertSuccessful();
        $this->assertSame($bytes, $disk->get($source));
        $this->assertSame($source, $this->product->refresh()->photo_path);
        $disk->assertExists(ProductThumbnail::path($source));
    }

    public function test_catalog_permissions_and_deletion_preserve_stock_history(): void
    {
        $url = '/produk/'.$this->product->id;
        $data = $this->product->only('sku', 'category', 'supplier', 'name', 'color', 'size', 'selling_price');
        $data['name'] = 'Motif baru';

        $this->actingAs(User::factory()->create(['role' => 'cashier']))
            ->withSession(['cashier_shift' => 'pagi'])
            ->get('/stok')->assertOk();
        $this->patch($url, $data)->assertForbidden();
        $this->delete($url)->assertForbidden();

        $this->actingAs($this->owner)->patch($url, $data)->assertForbidden();
        $master = User::factory()->create(['role' => 'master_admin']);
        $this->actingAs($master)->post($url, [...$data, '_method' => 'PATCH'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Motif baru', $this->product->refresh()->name);
        $this->actingAs($this->owner)->delete($url)->assertForbidden();

        $master = User::factory()->create(['role' => 'master_admin']);
        $unused = Product::create([...$data, 'sku' => 'BELUM-DIPAKAI']);
        $this->actingAs($master)->delete('/produk/'.$unused->id)->assertRedirect();
        $this->assertModelMissing($unused);

        $this->record('receipt', 3)->assertSessionHasNoErrors();
        $this->actingAs($master)->delete($url)->assertSessionHasErrors('product');
        $this->assertModelExists($this->product);
    }

    public function test_admin_transaction_calendar_filters_history_without_reloading_form_options(): void
    {
        $this->owner = User::factory()->create(['role' => 'admin']);
        $this->record('receipt', 3)->assertSessionHasNoErrors();
        $previous = today()->subMonthNoOverflow()->toDateString();
        Document::query()->update(['occurred_at' => $previous]);
        $this->get('/transaksi')->assertInertia(fn ($page) => $page
            ->component('Transactions')->has('documents', 0)->has('products'));
        $this->get('/transaksi?history='.$previous, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) \Inertia\Inertia::getVersion(),
            'X-Inertia-Partial-Component' => 'Transactions',
            'X-Inertia-Partial-Data' => 'historyCalendar,documents',
        ])->assertOk()->assertJsonPath('props.historyCalendar.date', $previous)
            ->assertJsonPath("props.historyCalendar.days.$previous", 1)
            ->assertJsonPath('props.documents.0.items.0.quantity', 3)
            ->assertJsonMissingPath('props.products')->assertJsonMissingPath('props.saleItems');
    }

    public function test_monthly_trend_compares_matching_dates_across_years_and_deducts_returns(): void
    {
        $this->travelTo(Carbon::parse('2026-01-15 10:00:00', 'Asia/Jakarta'));
        $this->record('receipt', 20)->assertSessionHasNoErrors();
        foreach (['2025-12-01' => 2, '2025-12-16' => 1, '2026-01-01' => 4] as $day => $qty) {
            $this->record('retail_sale', $qty)->assertSessionHasNoErrors();
            $sale = Document::latest('id')->first();
            $sale->update(['occurred_at' => $day]);
        }
        $this->record('sale_return', 1, ['original_item_id' => $sale->items()->sole()->id, 'condition' => 'sellable'])
            ->assertSessionHasNoErrors();
        $price = (int) $sale->items()->sole()->unit_price;
        $this->get('/?period=week')->assertInertia(fn ($page) => $page
            ->has('trend.months', 13)
            ->where('trend.months.10.net', 0)
            ->where('trend.months.11.month', '2025-12')
            ->where('trend.months.11.sold', 3)
            ->where('trend.months.12.sold', 4)
            ->where('trend.months.12.returned', 1)
            ->where('trend.months.12.net', 3 * $price)
            ->where('trend.previousThrough', '2025-12-15')
            ->where('trend.previous.net', 2 * $price));
    }

    public function test_dashboard_calendar_filters_activities_independently_of_sales_period(): void
    {
        $this->record('receipt', 3)->assertSessionHasNoErrors();
        $today = today()->toDateString();
        $previous = today()->subMonthNoOverflow()->toDateString();
        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('activityCalendar.date', $today)
            ->where("activityCalendar.days.$today", 1)
            ->where('recent.0.items.0.product.name', $this->product->name));
        Document::query()->update(['occurred_at' => $previous]);
        $this->get('/')->assertInertia(fn ($page) => $page->has('recent', 0));
        $this->get('/?period=week&activity='.$previous)->assertInertia(fn ($page) => $page
            ->where('period', 'week')->where("activityCalendar.days.$previous", 1)
            ->where('recent.0.occurred_at', $previous));
        $this->get('/?activity=2026-02-30')->assertSessionHasErrors('activity');
    }

    public function test_inventory_calendar_separates_daily_history_and_monthly_counts(): void
    {
        $this->record('receipt', 5)->assertSessionHasNoErrors();
        $this->record('retail_sale', 2)->assertSessionHasNoErrors();
        $today = today()->toDateString();
        $this->get('/stok')->assertInertia(fn ($page) => $page
            ->where('calendar.date', $today)->where("calendar.days.$today", 2)
            ->has('movements', 2)->where('movements.0.quantity', -2));
        $this->get('/stok?date='.today()->subMonthNoOverflow()->toDateString())
            ->assertInertia(fn ($page) => $page->has('calendar.days', 0)->has('movements', 0));
        $this->get('/stok?date=2026-02-30')->assertSessionHasErrors('date');
    }

    public function test_negative_stock_rolls_back_document_and_movements(): void
    {
        $this->record('receipt', 5)->assertSessionHasNoErrors();
        $this->record('retail_sale', 6)->assertSessionHasErrors('quantity');
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_balances', ['quantity' => 5]);
    }

    public function test_consignment_remains_owned_until_sale_and_returns_are_separate(): void
    {
        $m = $this->member();
        $this->record('receipt', 100)->assertSessionHasNoErrors();
        $this->record('consignment', 20, ['member_id' => $m->id])->assertSessionHasNoErrors();
        $this->record('buyout_sale', 10, ['member_id' => $m->id])->assertSessionHasNoErrors();
        $this->record('consignment_sale', 8, ['member_id' => $m->id])->assertSessionHasNoErrors();
        $this->record('consignment_return', 2, ['member_id' => $m->id, 'condition' => 'sellable'])->assertSessionHasNoErrors();
        $warehouse = StockLocation::where('type', 'warehouse')->first();
        $this->assertDatabaseHas('stock_balances', ['stock_location_id' => $warehouse->id, 'quantity' => 72]);
        $this->assertDatabaseHas('stock_balances', ['stock_location_id' => $m->location->id, 'quantity' => 10]);
        $this->get('/?period=month')->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->has('channels', 1)
            ->where('channels.0.sold', fn ($value) => (int) $value === 18)
            ->where('channels.0.gross', fn ($value) => (float) $value === 2250000.0)
            ->where('salesByCategory.0.label', 'Pajamas')
            ->where('salesByCategory.0.sold', fn ($value) => (int) $value === 18)
            ->where('salesBySize.0.label', 'All Size')
            ->where('salesBySize.0.sold', fn ($value) => (int) $value === 18));
    }

    public function test_sale_return_inherits_original_price_and_cannot_exceed_sale(): void
    {
        $this->record('receipt', 10);
        $this->record('retail_sale', 3, ['unit_price' => 165000]);
        $sale = Document::where('type', 'retail_sale')->first()->items()->first();
        $this->record('sale_return', 2, ['original_item_id' => $sale->id, 'condition' => 'quarantine', 'unit_price' => 1])->assertSessionHasNoErrors();
        $return = Document::where('type', 'sale_return')->first()->items()->first();
        $this->assertEquals(165000, $return->unit_price);
        $this->assertDatabaseHas('stock_balances', ['stock_location_id' => StockLocation::where('type', 'quarantine')->first()->id, 'quantity' => 2]);
        $this->record('sale_return', 2, ['original_item_id' => $sale->id, 'condition' => 'sellable'])->assertSessionHasErrors('quantity');
        $this->get('/?period=year')->assertInertia(fn ($p) => $p->where('channels.0.gross', fn ($v) => (float) $v === 495000.0)->where('channels.0.returns_value', fn ($v) => (float) $v === 330000.0));
    }

    public function test_duplicate_submission_does_not_double_stock(): void
    {
        $key = (string) Str::uuid();
        $this->record('receipt', 10, ['request_key' => $key]);
        $this->record('receipt', 10, ['request_key' => $key]);
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseHas('stock_balances', ['quantity' => 10]);
    }

    public function test_consignment_sale_requires_member_and_available_stock(): void
    {
        $this->record('consignment_sale', 1)->assertSessionHasErrors('member_id');
        $m = $this->member();
        $this->record('consignment_sale', 1, ['member_id' => $m->id])->assertSessionHasErrors('quantity');
    }

    public function test_return_reason_and_condition_are_required(): void
    {
        $this->record('consignment_return', 1, ['notes' => ''])->assertSessionHasErrors(['notes', 'condition']);
    }

    public function test_period_filter_does_not_include_old_sales(): void
    {
        $this->record('receipt', 10);
        $this->record('retail_sale', 2, ['occurred_at' => today()->subYear()->toDateString()]);
        foreach (['week', 'month', 'year'] as $period) {
            $this->get('/?period='.$period)->assertInertia(fn ($p) => $p->has('channels', 0)->has('salesByCategory', 0)->has('salesBySize', 0));
        }
    }

    public function test_report_filters_sales_and_shows_current_stock_for_admins(): void
    {
        $today = today('Asia/Jakarta')->toDateString();
        $this->record('receipt', 10)->assertSessionHasNoErrors();
        $this->record('retail_sale', 2, ['occurred_at' => today('Asia/Jakarta')->subDay()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->record('retail_sale', 3, ['occurred_at' => $today])->assertSessionHasNoErrors();

        $url = '/report?from='.$today.'&to='.$today;
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->component('Report')
            ->where('dates.from', $today)
            ->has('channels', 1)
            ->where('channels.0.sold', 3)
            ->where('stock.warehouse', 5));

        $this->get('/report?from=invalid')->assertRedirect('/report')->assertSessionHasErrors('from');
        $this->actingAs(User::factory()->create(['role' => 'cashier']))->get($url)
            ->assertOk()->assertInertia(fn ($page) => $page->component('CashierReport')->has('transactions', 0));
    }

    public function test_report_groups_sizes_and_distinguishes_reseller_returns(): void
    {
        $today = today('Asia/Jakarta')->toDateString();
        $member = $this->member();
        $this->record('receipt', 12)->assertSessionHasNoErrors();
        $this->record('retail_sale', 2, ['channel' => 'shopee'])->assertSessionHasNoErrors();
        $this->record('consignment', 6, ['member_id' => $member->id])->assertSessionHasNoErrors();
        $this->record('consignment_sale', 3, ['member_id' => $member->id])->assertSessionHasNoErrors();
        $sale = Document::where('type', 'consignment_sale')->sole();
        $this->record('sale_return', 1, ['original_item_id' => $sale->items()->sole()->id, 'condition' => 'sellable'])
            ->assertSessionHasNoErrors();
        $this->record('consignment_return', 2, ['member_id' => $member->id, 'condition' => 'sellable'])
            ->assertSessionHasNoErrors();

        $this->get('/report?period=day&date='.$today)->assertInertia(fn ($page) => $page
            ->component('Report')
            ->where('dates', ['from' => $today, 'to' => $today])
            ->has('channels', 2)
            ->where('sizes.0.size', 'All Size')
            ->where('sizes.0.sold', 5)
            ->where('sizes.0.returned', 1)
            ->where('products.0.sku', $this->product->sku)
            ->where('resellerCount', 1)
            ->where('resellers.0.sold', 3)
            ->where('resellers.0.returned', 1)
            ->where('resellers.0.unsold_returned', 2));

        foreach ([
            'week' => ['from' => '2026-11-16', 'to' => '2026-11-22'],
            'month' => ['from' => '2026-11-01', 'to' => '2026-11-30'],
            'year' => ['from' => '2026-01-01', 'to' => '2026-12-31'],
        ] as $period => $dates) {
            $this->get('/report?period='.$period.'&date=2026-11-19')->assertInertia(fn ($page) => $page
                ->where('dates', $dates));
        }
    }

    public function test_cashier_documents_use_catalog_prices_without_repricing_existing_items(): void
    {
        $this->product->update(['member_price' => 125000, 'reseller_price' => 140000, 'selling_price' => 185000]);
        $this->record('receipt', 5)->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => 'cashier']));
        $this->withSession(['cashier_shift' => 'pagi']);
        $data = [
            'payment_method' => 'transfer',
            'occurred_at' => today()->toDateString(),
            'product_id' => $this->product->id,
            'quantity' => 2,
            'customer' => 'Pelanggan uji',
            'channel' => 'offline',
            'unit_price' => 1,
        ];

        foreach (['quotation' => 'member', 'purchase_order' => 'reseller', 'retail_sale' => 'public'] as $type => $tier) {
            $this->post('/transaksi', [...$data, 'type' => $type, 'customer_tier' => $tier, 'request_key' => (string) Str::uuid()])
                ->assertSessionHasNoErrors();

            $document = Document::where('type', $type)->sole();
            $this->assertSame($tier, $document->customer_tier);
            $this->assertEquals($this->product->priceFor($tier), $document->items()->sole()->unit_price);
            $this->get('/invoice/'.$document->id)->assertOk()->assertSee('Pelanggan uji');
        }
        $this->assertDatabaseHas('stock_balances', ['product_id' => $this->product->id, 'quantity' => 3]);
        $this->assertDatabaseCount('stock_movements', 2);

        $this->product->update(['member_price' => 129000]);
        $this->assertEquals(125000, Document::where('type', 'quotation')->sole()->items()->sole()->unit_price);
    }

    public function test_cashier_cart_is_one_document_and_rolls_back_if_any_sku_lacks_stock(): void
    {
        $first = $this->product;
        $first->update(['member_price' => 125000]);
        $second = Product::create([
            ...$first->only('supplier', 'color', 'size', 'selling_price'),
            'sku' => 'DASTER-UJI', 'name' => 'Daster Melati', 'category' => 'Daster', 'member_price' => 62000,
        ]);
        $this->record('receipt', 5)->assertSessionHasNoErrors();
        $this->record('receipt', 3, ['product_id' => $second->id])->assertSessionHasNoErrors();
        $this->withSession(['cashier_shift' => 'pagi']);
        $this->actingAs(User::factory()->create(['role' => 'cashier']));
        $sale = [
            'type' => 'retail_sale',
            'customer_tier' => 'member',
            'customer' => 'Pelanggan uji',
            'channel' => 'offline', 'payment_method' => 'unpaid',
            'customer_phone' => '081234567890',
            'customer_address' => 'Jalan Melati 12',
            'occurred_at' => today()->toDateString(),
            'request_key' => (string) Str::uuid(),
            'items' => [
                ['product_id' => $first->id, 'quantity' => 2],
                ['product_id' => $second->id, 'quantity' => 4],
            ],
        ];

        $this->post('/transaksi', $sale)->assertSessionHasErrors('items');
        $this->assertDatabaseMissing('documents', ['type' => 'retail_sale']);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $first->id, 'quantity' => 5]);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $second->id, 'quantity' => 3]);
        $this->assertDatabaseCount('stock_movements', 2);

        $sale['items'][1]['quantity'] = 3;
        $this->post('/transaksi', $sale)->assertSessionHasNoErrors();
        $this->post('/transaksi', $sale)->assertSessionHasNoErrors();
        $document = Document::where('type', 'retail_sale')->sole();
        $this->assertMatchesRegularExpression('~^PF/INVOICE-SALES/[IVX]+/\d{4}/001$~', $document->number);
        $this->assertDatabaseHas('sales_invoice_sequences', [
            'period' => substr($sale['occurred_at'], 0, 7),
            'last_number' => 1,
        ]);
        $this->assertCount(2, $document->items);
        $this->assertEquals(125000, $document->items->firstWhere('product_id', $first->id)->unit_price);
        $this->assertEquals(62000, $document->items->firstWhere('product_id', $second->id)->unit_price);
        $this->get('/invoice/'.$document->id)->assertOk()
            ->assertSee($first->name)->assertSee($second->name)
            ->assertSee('<dt>WhatsApp</dt><dd>081234567890</dd>', false)
            ->assertSee('<dt>Alamat</dt><dd class="customer-address">Jalan Melati 12</dd>', false)
            ->assertSee('<dt>Total barang:</dt><dd>5 pcs</dd>', false)
            ->assertDontSee('1342806451')->assertDontSee('QRIS')->assertDontSee('images/qris-pertiwi.jpeg')
            ->assertSeeInOrder(['Silakan transfer ke :', 'images/invoice/mandiri.png', '134-00-0002575-8', 'Maya Priyadi'])
            ->assertDontSee('Referensi pembayaran')
            ->assertSeeInOrder(['Pembayaran', 'Tunai', 'Transfer', 'Lainnya', 'Status', 'Lunas', 'Belum lunas'])
            ->assertSee('@pertiwifashion8')->assertSee('pertiwifashion.com')
            ->assertSee('images/invoice/instagram.svg')
            ->assertSee('Terima kasih, cantik! Semoga nyaman dipakai setiap hari.')
            ->assertSee('<dt>Total</dt><dd>Rp436.000</dd>', false)
            ->assertSee('<dt>Sisa tagihan</dt><dd>Rp436.000</dd>', false)
            ->assertDontSee('Pembayaran belum dicatat')
            ->assertDontSee('Ditagihkan kepada')
            ->assertDontSee('Rincian dokumen');
        $this->assertDatabaseHas('stock_balances', ['product_id' => $first->id, 'quantity' => 3]);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $second->id, 'quantity' => 0]);
        $this->assertDatabaseCount('stock_movements', 4);

        foreach (['quotation', 'purchase_order'] as $type) {
            $this->post('/transaksi', [...$sale, 'type' => $type, 'request_key' => (string) Str::uuid()])
                ->assertSessionHasNoErrors();
            $this->assertCount(2, Document::where('type', $type)->sole()->items);
        }
        $this->assertDatabaseCount('stock_movements', 4);

        $orderUrl = '/transaksi/'.$document->id;
        $replacement = [
            'order_revision' => 0,
            'items' => [['product_id' => $first->id, 'quantity' => 6]],
        ];
        $this->patch($orderUrl, $replacement)->assertSessionHasErrors('items');
        $this->assertSame(0, $document->fresh()->order_revision);
        $this->assertDatabaseCount('stock_movements', 4);

        $replacement['items'][0]['quantity'] = 4;
        $this->patch($orderUrl, $replacement)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_balances', ['product_id' => $first->id, 'quantity' => 1]);
        $this->assertDatabaseHas('stock_balances', ['product_id' => $second->id, 'quantity' => 3]);
        $this->get('/invoice/'.$document->id)->assertOk()
            ->assertSee($document->number)->assertSee('Rp500.000')->assertDontSee($second->name);
        $this->delete($orderUrl, ['order_revision' => 0])->assertSessionHasErrors('order_revision');
        $this->delete($orderUrl, ['order_revision' => 1])->assertSessionHasNoErrors();
        $this->delete($orderUrl, ['order_revision' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_balances', ['product_id' => $first->id, 'quantity' => 5]);
        $this->assertDatabaseCount('stock_movements', 7);
        $this->get('/invoice/'.$document->id)->assertOk()
            ->assertSee('Dibatalkan')->assertDontSee('Sisa tagihan');
    }

    public function test_cashier_lands_on_a_dedicated_point_of_sale_with_warehouse_stock(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setTime(10, 0));
        $this->record('receipt', 5)->assertSessionHasNoErrors();
        $member = $this->member();
        $this->record('consignment', 2, ['member_id' => $member->id])->assertSessionHasNoErrors();
        $this->post('/logout');

        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->post('/login', ['email' => $cashier->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Dashboard'));
        $this->get('/transaksi')->assertRedirect('/');
        $this->post('/pilih-sift', ['shift' => 'pagi'])->assertRedirect('/transaksi')->assertSessionHasNoErrors();
        $this->get('/transaksi')->assertInertia(fn ($page) => $page
            ->component('Cashier')
            ->where('products.0.sku', $this->product->sku)
            ->where('products.0.warehouse_stock', 3)
            ->has('documents', 0));

        $this->actingAs($this->owner)->get('/transaksi')
            ->assertInertia(fn ($page) => $page->component('Transactions'));
    }

    public function test_owner_can_access_all_pages_and_print_invoice(): void
    {
        $this->record('receipt', 3);
        $this->record('retail_sale', 1);
        foreach (['/', '/produk', '/reseller', '/stok', '/transaksi'] as $route) {
            $this->get($route)->assertOk();
        }
        $this->get('/member')->assertRedirect('/reseller');
        $id = Document::where('type', 'retail_sale')->first()->id;
        $this->get('/invoice/'.$id)->assertOk()->assertSee('125.000', false);
    }

    public function test_login_rate_limit_and_logout(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login',['email' => $this->owner->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        $this->actingAs($this->owner)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
