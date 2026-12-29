<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\Member;
use App\Models\Product;
use App\Models\ResellerAgreement;
use App\Models\ResellerAgreementItem;
use App\Models\StockBalance;
use App\Models\StockLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public const DRAFT_TYPES = ['quotation', 'purchase_order'];

    public const CASHIER_TYPES = ['retail_sale', ...self::DRAFT_TYPES];

    public const TYPES = ['receipt', 'consignment', 'retail_sale', 'buyout_sale', 'consignment_sale', 'sale_return', 'consignment_return', ...self::DRAFT_TYPES];

    public function adjustBalance(Product $product, StockLocation $location, int $quantity, string $notes, int $userId): void
    {
        DB::transaction(function () use ($product, $location, $quantity, $notes, $userId) {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $balance = StockBalance::firstOrCreate([
                'product_id' => $product->id,
                'stock_location_id' => $location->id,
            ], ['quantity' => 0]);
            $locked = StockBalance::whereKey($balance->id)->lockForUpdate()->firstOrFail();
            $delta = $quantity - (int) $locked->quantity;
            if ($delta === 0) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah baru sama dengan stok saat ini.']);
            }

            $document = Document::create([
                'request_key' => (string) Str::uuid(),
                'number' => 'PF-KOREKSI-'.Str::upper((string) Str::ulid()),
                'type' => 'stock_adjustment',
                'occurred_at' => CarbonImmutable::today('Asia/Jakarta')->toDateString(),
                'created_by' => $userId,
                'notes' => $notes,
            ]);
            $item = $document->items()->create([
                'product_id' => $product->id,
                'stock_location_id' => $locked->stock_location_id,
                'quantity' => abs($delta),
            ]);

            $locked->quantity = $quantity;
            $locked->save();
            DB::table('stock_movements')->insert([
                'document_item_id' => $item->id,
                'product_id' => $product->id,
                'stock_location_id' => $locked->stock_location_id,
                'quantity' => $delta,
                'created_at' => now(),
            ]);
        }, 3);
    }

    public function createResellerAgreement(array $data, int $userId): ResellerAgreement
    {
        return DB::transaction(function () use ($data, $userId) {
            if ($existing = ResellerAgreement::where('request_key', $data['request_key'])->first()) {
                return $existing;
            }

            $lines = $data['items'];
            $products = Product::whereKey(array_column($lines, 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== count($lines)) {
                throw ValidationException::withMessages(['items' => 'Ada SKU yang sudah tidak tersedia. Muat ulang katalog dan coba lagi.']);
            }
            $member = Member::lockForUpdate()->findOrFail($data['member_id']);
            $warehouse = StockLocation::where('type', 'warehouse')->firstOrFail();
            $memberLocation = StockLocation::where('member_id', $member->id)->firstOrFail();
            $agreementData = $data;
            unset($agreementData['items']);
            $agreement = ResellerAgreement::create([...$agreementData, 'created_by' => $userId]);
            $document = Document::create([
                'request_key' => (string) Str::uuid(),
                'number' => 'PF-TITIP-'.Str::upper((string) Str::ulid()),
                'type' => 'consignment',
                'occurred_at' => $data['pickup_date'],
                'channel' => 'member',
                'member_id' => $member->id,
                'reseller_agreement_id' => $agreement->id,
                'customer' => $member->name,
                'customer_phone' => $member->phone,
                'customer_address' => $member->address,
                'created_by' => $userId,
                'cashier_shift' => $data['cashier_shift'] ?? null,
                'payment_method' => ($data['type'] ?? null) === 'retail_sale' ? ($data['payment_method'] ?? null) : null,
                'notes' => 'Pengambilan reseller · kembali paling lambat '.$data['return_due_date'],
                'reseller_total_due_snapshot' => collect($lines)->sum(fn ($line) => (int) $line['quantity'] * (float) $products->get($line['product_id'])->reseller_price),
                'reseller_total_paid_snapshot' => 0,
                'reseller_balance_snapshot' => collect($lines)->sum(fn ($line) => (int) $line['quantity'] * (float) $products->get($line['product_id'])->reseller_price),
                'reseller_fully_settled_snapshot' => false,
            ]);

            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                $quantity = (int) $line['quantity'];
                $price = $product->reseller_price;
                ResellerAgreementItem::create([
                    'reseller_agreement_id' => $agreement->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                ]);
                $item = $document->items()->create([
                    'product_id' => $product->id,
                    'stock_location_id' => $warehouse->id,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                ]);
                $this->transfer($item, $warehouse, $memberLocation, $quantity, $product->sku);
            }

            return $agreement;
        }, 3);
    }

    public function post(array $data, int $userId): Document
    {
        return DB::transaction(function () use ($data, $userId) {
            // Semua penulisan stok mengunci baris produk yang sama terlebih dahulu.
            $product = Product::whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            if ($existing = Document::where('request_key', $data['request_key'])->first()) {
                return $existing;
            }
            $type = $data['type'];
            $qty = (int) $data['quantity'];
            $member = ! empty($data['member_id']) ? Member::lockForUpdate()->findOrFail($data['member_id']) : null;
            $warehouse = StockLocation::where('type', 'warehouse')->firstOrFail();
            $quarantine = StockLocation::where('type', 'quarantine')->firstOrFail();
            $source = $warehouse;
            $customerTier = in_array($type, self::CASHIER_TYPES, true) ? ($data['customer_tier'] ?? null) : null;
            $price = $customerTier !== null ? $product->priceFor($customerTier) : ($data['unit_price'] ?? 0);
            $original = null;
            if (in_array($type, ['consignment', 'buyout_sale', 'consignment_sale', 'consignment_return']) && ! $member) {
                throw ValidationException::withMessages(['member_id' => 'Pilih member untuk transaksi ini.']);
            }
            if (in_array($type, ['consignment', 'consignment_sale', 'consignment_return'])) {
                $memberLocation = StockLocation::where('member_id', $member->id)->firstOrFail();
            }
            if (in_array($type, ['consignment_sale', 'consignment_return'])) {
                $source = $memberLocation;
            }
            if ($type === 'sale_return') {
                $original = DocumentItem::with('document')->whereKey($data['original_item_id'] ?? null)->lockForUpdate()->first();
                if (! $original?->document || ! in_array($original->document->type, ['retail_sale', 'buyout_sale', 'consignment_sale']) || $original->product_id !== $product->id) {
                    throw ValidationException::withMessages(['original_item_id' => 'Pilih item penjualan asal dengan SKU yang sesuai.']);
                }
                if ($data['occurred_at'] < $original->document->occurred_at) {
                    throw ValidationException::withMessages(['occurred_at' => 'Tanggal retur tidak boleh mendahului penjualan asal.']);
                }
                $returned = DocumentItem::where('original_item_id', $original->id)->sum('quantity');
                if ($returned + $qty > $original->quantity) {
                    throw ValidationException::withMessages(['quantity' => 'Jumlah melebihi sisa barang yang dapat diretur.']);
                }
                $price = $original->unit_price;
                $member = $original->document->member;
                $customerTier = $original->document->customer_tier;
            }
            $document = Document::create([
                'request_key' => $data['request_key'], 'number' => 'PF-'.strtoupper(str_replace('_', '-', $type)).'-'.Str::upper((string) Str::ulid()),
                'type' => $type, 'occurred_at' => $data['occurred_at'],
                'channel' => $type === 'sale_return' ? $original->document->channel : (in_array($type, ['buyout_sale', 'consignment_sale']) ? 'member' : (in_array($type, self::CASHIER_TYPES, true) ? ($data['channel'] ?? null) : null)),
                'member_id' => $member?->id, 'customer' => $type === 'sale_return' ? $original->document->customer : ($data['customer'] ?? null),
                'reseller_agreement_id' => $data['reseller_agreement_id'] ?? null,
                'cashier_shift' => $data['cashier_shift'] ?? null,
                'payment_method' => ($data['type'] ?? null) === 'retail_sale' ? ($data['payment_method'] ?? null) : null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'customer_address' => $data['customer_address'] ?? null,
                'customer_tier' => $customerTier,
                'created_by' => $userId, 'notes' => $data['notes'] ?? null,
            ]);
            $this->assignSalesInvoiceNumber($document, $data['occurred_at']);
            $item = $document->items()->create([
                'product_id' => $product->id, 'stock_location_id' => $source->id, 'quantity' => $qty,
                'unit_price' => $price, 'original_item_id' => $original?->id,
                'condition' => in_array($type, ['sale_return', 'consignment_return']) ? $data['condition'] : null,
            ]);
            match ($type) {
                'quotation', 'purchase_order' => null,
                'receipt' => $this->move($item, $warehouse, $qty),
                'consignment' => $this->transfer($item, $warehouse, $memberLocation, $qty),
                'retail_sale','buyout_sale','consignment_sale' => $this->move($item, $source, -$qty),
                'consignment_return' => $this->transfer($item, $source, $data['condition'] === 'sellable' ? $warehouse : $quarantine, $qty),
                'sale_return' => $this->move($item, $data['condition'] === 'sellable' ? $warehouse : $quarantine, $qty),
            };

            return $document;
        }, 3);
    }

    public function postCart(array $data, int $userId): Document
    {
        return DB::transaction(function () use ($data, $userId) {
            $lines = $data['items'];
            $products = Product::whereKey(array_column($lines, 'product_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== count($lines)) {
                throw ValidationException::withMessages(['items' => 'Ada SKU yang sudah tidak tersedia. Muat ulang katalog dan coba lagi.']);
            }

            $type = $data['type'];
            $document = Document::createOrFirst(['request_key' => $data['request_key']], [
                'number' => 'PF-'.strtoupper(str_replace('_', '-', $type)).'-'.Str::upper((string) Str::ulid()),
                'type' => $type,
                'occurred_at' => $data['occurred_at'],
                'channel' => in_array($type, self::CASHIER_TYPES, true) ? ($data['channel'] ?? null) : null,
                'customer' => $data['customer'] ?? null,
                'reseller_agreement_id' => $data['reseller_agreement_id'] ?? null,
                'cashier_shift' => $data['cashier_shift'] ?? null,
                'payment_method' => ($data['type'] ?? null) === 'retail_sale' ? ($data['payment_method'] ?? null) : null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'customer_address' => $data['customer_address'] ?? null,
                'customer_tier' => $data['customer_tier'],
                'created_by' => $userId,
                'notes' => $data['notes'] ?? null,
            ]);

            if (! $document->wasRecentlyCreated) {
                abort_unless((int) $document->created_by === $userId && $document->type === $type, 409);

                return $document;
            }

            $this->assignSalesInvoiceNumber($document, $data['occurred_at']);
            $warehouse = StockLocation::where('type', 'warehouse')->firstOrFail();
            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                $quantity = (int) $line['quantity'];
                $item = $document->items()->create([
                    'product_id' => $product->id,
                    'stock_location_id' => $warehouse->id,
                    'quantity' => $quantity,
                    'unit_price' => $product->priceFor($data['customer_tier']),
                ]);

                if ($type === 'retail_sale') {
                    $this->move($item, $warehouse, -$quantity, $product->sku);
                }
            }

            return $document;
        }, 3);
    }

    public function reviseCashierOrder(int $documentId, int $revision, array $lines): void
    {
        DB::transaction(function () use ($documentId, $revision, $lines) {
            $document = Document::whereKey($documentId)->lockForUpdate()->firstOrFail();
            if ($lines === [] && $document->cancelled_at) {
                return;
            }
            if ($document->cancelled_at || (int) $document->order_revision !== $revision) {
                throw ValidationException::withMessages(['order_revision' => 'Pesanan sudah berubah. Buka kembali pesanan dari daftar dokumen.']);
            }

            // Pertahankan baris lama agar riwayat pergerakan stok tetap terhubung.
            $existing = DocumentItem::where('document_id', $documentId)->get()->keyBy('product_id');
            $requested = collect($lines)->pluck('quantity', 'product_id');
            $productIds = $existing->keys()->merge($requested->keys())->unique();
            $products = Product::whereKey($productIds->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages(['items' => 'Ada produk yang sudah tidak tersedia. Muat ulang katalog dan coba lagi.']);
            }

            $returned = DocumentItem::whereIn('original_item_id', $existing->pluck('id'))
                ->lockForUpdate()->get(['original_item_id', 'quantity'])
                ->groupBy('original_item_id')->map(fn ($items) => $items->sum('quantity'));
            $warehouse = StockLocation::where('type', 'warehouse')->firstOrFail();

            foreach ($products as $product) {
                $item = $existing->get($product->id);
                $quantity = (int) $requested->get($product->id, 0);
                $previousQuantity = $item?->quantity ?? 0;
                if ($quantity === $previousQuantity) {
                    continue;
                }
                if ($item && $quantity < $returned->get($item->id, 0)) {
                    throw ValidationException::withMessages(['items' => "Jumlah {$product->sku} tidak boleh kurang dari jumlah yang sudah diretur."]);
                }
                if ($item) {
                    $item->update(['quantity' => $quantity]);
                } else {
                    $item = $document->items()->create([
                        'product_id' => $product->id, 'stock_location_id' => $warehouse->id,
                        'quantity' => $quantity, 'unit_price' => $product->priceFor($document->customer_tier ?? 'public'),
                    ]);
                }
                $this->move($item, $warehouse, $previousQuantity - $quantity, $product->sku);
            }

            $document->order_revision++;
            if ($lines === []) {
                $document->cancelled_at = now();
            }
            $document->save();
        }, 3);
    }

    private function assignSalesInvoiceNumber(Document $document, string $occurredAt): void
    {
        if ($document->type !== 'retail_sale') {
            return;
        }

        $date = CarbonImmutable::parse($occurredAt);
        $period = $date->format('Y-m');
        $months = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

        DB::table('sales_invoice_sequences')->insertOrIgnore(['period' => $period, 'last_number' => 0]);
        $sequence = DB::table('sales_invoice_sequences')->where('period', $period);
        $sequence->increment('last_number');
        $number = $sequence->lockForUpdate()->value('last_number');

        $document->update([
            'number' => sprintf('PF/INVOICE-SALES/%s/%s/%03d', $months[$date->month], $date->year, $number),
        ]);
    }

    private function transfer(DocumentItem $item, StockLocation $from, StockLocation $to, int $qty, ?string $sku = null): void
    {
        $this->move($item, $from, -$qty, $sku);
        $this->move($item, $to, $qty);
    }

    private function move(DocumentItem $item, StockLocation $location, int $delta, ?string $sku = null): void
    {
        $balance = StockBalance::firstOrCreate(['product_id' => $item->product_id, 'stock_location_id' => $location->id], ['quantity' => 0]);
        $balance = StockBalance::whereKey($balance->id)->lockForUpdate()->firstOrFail();
        if ($balance->quantity + $delta < 0) {
            $subject = $sku === null ? "Stok {$location->name}" : "Stok {$location->name} untuk SKU {$sku}";
            throw ValidationException::withMessages([
                $sku === null ? 'quantity' : 'items' => "{$subject} tidak cukup. Tersedia {$balance->quantity} pcs.",
            ]);
        }
        $balance->quantity += $delta;
        $balance->save();
        DB::table('stock_movements')->insert(['document_item_id' => $item->id, 'product_id' => $item->product_id, 'stock_location_id' => $location->id, 'quantity' => $delta, 'created_at' => now()]);
    }
}
