<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\CashierTransactionNote;
use App\Models\Member;
use App\Models\Product;
use App\Models\ResellerAgreement;
use App\Models\ResellerPayment;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Services\InventoryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OperationsController extends Controller
{
    public function dashboard(Request $r)
    {
        $period = $r->validate(['period' => ['nullable', Rule::in(['week', 'month', 'year'])]])['period'] ?? 'month';
        $now = now('Asia/Jakarta');
        [$start,$end] = match ($period) {
            'week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
        $from = $start->toDateString();
        $to = $end->toDateString();
        $productSales = $this->salesQuery($from, $to)->join('products as p', 'p.id', '=', 'i.product_id');

        return Inertia::render('Dashboard', [
            'period' => $period,
            'range' => $start->format('d/m/Y').' – '.$end->format('d/m/Y'),
            'channels' => $this->salesByChannel($from, $to),
            'salesByCategory' => (clone $productSales)->addSelect('p.category as label')->groupBy('p.category')->get(),
            'salesBySize' => $productSales->addSelect('p.size as label')->groupBy('p.size')->get(),
            'categories' => Product::query()->distinct()->orderBy('category')->pluck('category'),
            'stock' => $this->stockByLocation(),
            'productCount' => Product::count(),
            'memberCount' => Member::count(),
            'recent' => Document::with('items.product', 'member')->latest('id')->limit(6)->get(),
        ]);
    }

    public function report(Request $request)
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        if ($request->user()->role === 'cashier') {
            $shift = $request->validate(['shift' => ['nullable', Rule::in(['all', 'pagi', 'sore'])]])['shift'] ?? 'all';
            $docs = Document::with(['items.product', 'member', 'creator'])
                ->whereDate('occurred_at', $today->toDateString())->whereNotNull('cashier_shift')
                ->when($shift !== 'all', fn ($query) => $query->where('cashier_shift', $shift))->latest('id')->get();
            $payments = ResellerPayment::with(['agreement.member', 'creator'])
                ->whereDate('paid_at', $today->toDateString())->whereNotNull('cashier_shift')
                ->when($shift !== 'all', fn ($query) => $query->where('cashier_shift', $shift))->latest('id')->get();

            return Inertia::render('CashierReport', [
                'date' => $today->toDateString(),
                'shift' => $shift,
                'activeShift' => $request->session()->get('cashier_shift'),
                'transactions' => $this->formatReportTransactions($docs, $payments),
            ]);
        }

        $period = $request->query('period', $request->hasAny(['from', 'to']) ? 'custom' : 'month');
        $shift = $request->query('shift', 'all');
        $filters = validator([
            'period' => $period,
            'shift' => $shift,
            'date' => $request->query('date', $today->toDateString()),
            'from' => $request->query('from', $today->startOfMonth()->toDateString()),
            'to' => $request->query('to', $today->toDateString()),
        ], [
            'period' => ['required', Rule::in(['day', 'week', 'month', 'year', 'custom'])],
            'shift' => ['required', Rule::in(['all', 'pagi', 'sore'])],
            'date' => ['exclude_if:period,custom', 'required', 'date_format:Y-m-d'],
            'from' => ['exclude_unless:period,custom', 'required', 'date_format:Y-m-d'],
            'to' => ['exclude_unless:period,custom', 'required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'period.in' => 'Pilih periode laporan yang tersedia.',
            'date.date_format' => 'Tanggal acuan tidak valid.',
            'from.date_format' => 'Tanggal awal tidak valid.',
            'to.date_format' => 'Tanggal akhir tidak valid.',
            'to.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
        ]);

        if ($filters->fails()) {
            return redirect()->route('report')->withErrors($filters);
        }

        $data = $filters->validated();
        $date = $data['date'] ?? $today->toDateString();
        $shift = $data['shift'];
        $reference = CarbonImmutable::parse($date, 'Asia/Jakarta');
        [$start, $end] = match ($period) {
            'day' => [$date, $date],
            'week' => [$reference->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $reference->endOfWeek(CarbonImmutable::SUNDAY)->toDateString()],
            'month' => [$reference->startOfMonth()->toDateString(), $reference->endOfMonth()->toDateString()],
            'year' => [$reference->startOfYear()->toDateString(), $reference->endOfYear()->toDateString()],
            'custom' => [$data['from'], $data['to']],
        };

        $shiftFilter = $shift === 'all' ? null : $shift;
        $sales = $this->salesQuery($start, $end, shift: $shiftFilter)->join('products as p', 'p.id', '=', 'i.product_id');
        $periodStart = CarbonImmutable::parse($start, 'Asia/Jakarta')->startOfDay();
        $periodEnd = CarbonImmutable::parse($end, 'Asia/Jakarta')->endOfDay();
        $documents = Document::with(['items.product', 'member', 'creator'])
            ->whereBetween('occurred_at', [$periodStart, $periodEnd])
            ->when($shiftFilter, fn ($query) => $query->where('cashier_shift', $shiftFilter))
            ->latest('occurred_at')->latest('id')->get();
        $payments = ResellerPayment::with(['agreement.member', 'creator'])
            ->whereBetween('paid_at', [$periodStart, $periodEnd])
            ->when($shiftFilter, fn ($query) => $query->where('cashier_shift', $shiftFilter))
            ->latest('paid_at')->latest('id')->get();
        $transactions = $this->formatReportTransactions($documents, $payments);
        $shiftSummary = $transactions->groupBy(fn ($row) => $row['cashier'].'|'.$row['shift'])->map(function ($rows) {
            return [
                'key' => $rows->first()['cashier'].'|'.$rows->first()['shift'],
                'cashier' => $rows->first()['cashier'], 'shift' => $rows->first()['shift'],
                'transactions' => $rows->count(),
                'sales_value' => $rows->where('kind', 'sale')->where('cancelled', false)->sum('amount'),
                'reseller_payments' => $rows->where('kind', 'payment')->sum('amount') - $rows->where('kind', 'refund')->sum('amount'),
            ];
        })->values();

        return Inertia::render('Report', [
            'period' => $period,
            'shift' => $shift,
            'date' => $date,
            'dates' => ['from' => $start, 'to' => $end],
            'channels' => $this->salesByChannel($start, $end, $shiftFilter),
            'sizes' => (clone $sales)->addSelect('p.size')->groupBy('p.size')->orderBy('p.size')->get(),
            'products' => $sales->addSelect('p.id', 'p.sku', 'p.name', 'p.category', 'p.color', 'p.size')
                ->groupBy('p.id', 'p.sku', 'p.name', 'p.category', 'p.color', 'p.size')->orderBy('p.sku')->get(),
            'resellerCount' => Member::count(),
            'resellers' => $this->salesQuery($start, $end, includeConsignmentReturns: true, shift: $shiftFilter)
                ->join('members as m', 'm.id', '=', 'd.member_id')
                ->where(function (Builder $query) {
                    $query->where('d.channel', 'member')->orWhere('d.type', 'consignment_return');
                })
                ->addSelect('m.id', 'm.name')
                ->selectRaw("SUM(CASE WHEN d.type = 'consignment_return' THEN i.quantity ELSE 0 END) as unsold_returned")
                ->groupBy('m.id', 'm.name')->orderBy('m.name')->get(),
            'stock' => $this->stockByLocation(),
            'transactions' => $transactions,
            'shiftSummary' => $shiftSummary,
        ]);
    }

    private function formatReportTransactions($documents, $payments)
    {
        $documentNotes = CashierTransactionNote::with('creator')->where('transaction_type', 'document')
            ->whereIn('transaction_id', $documents->pluck('id'))->get()->groupBy('transaction_id');
        $paymentNotes = CashierTransactionNote::with('creator')->where('transaction_type', 'reseller_payment')
            ->whereIn('transaction_id', $payments->pluck('id'))->get()->groupBy('transaction_id');
        $formatNotes = fn ($notes) => $notes->map(fn (CashierTransactionNote $note) => [
            'id' => $note->id,
            'note' => $note->note,
            'reviewer' => $note->creator?->name ?? 'Kasir',
            'shift' => $note->cashier_shift ?? 'Tidak tercatat',
            'time' => $note->created_at?->timezone('Asia/Jakarta')->format('H:i') ?? '—',
        ])->values();
        $documentRows = $documents->map(function (Document $document) use ($documentNotes, $formatNotes) {
            $quantity = (int) $document->items->sum('quantity');
            $amount = (float) $document->items->sum(fn ($item) => $item->quantity * (float) $item->unit_price);
            $saleTypes = ['retail_sale', 'buyout_sale', 'consignment_sale'];
            $returnTypes = ['sale_return', 'consignment_return'];

            return [
                'key' => 'document-'.$document->id,
                'date' => $document->occurred_at,
                'time' => $document->created_at?->timezone('Asia/Jakarta')->format('H:i') ?? '—',
                'number' => $document->number,
                'type' => $document->type,
                'party' => $document->member?->name ?? $document->customer ?? 'Pelanggan umum',
                'items' => $document->items->map(fn ($item) => $item->product->sku.' · '.$item->product->name.' × '.$item->quantity)->join(', '),
                'quantity' => $quantity,
                'amount' => $amount,
                'cashier' => $document->creator?->name ?? '—',
                'shift' => $document->cashier_shift ?? 'Tidak tercatat',
                'notes' => $document->notes,
                'kind' => in_array($document->type, $saleTypes, true) ? 'sale' : (in_array($document->type, $returnTypes, true) ? 'return' : 'document'),
                'cancelled' => $document->cancelled_at !== null,
                'reviews' => $formatNotes($documentNotes->get($document->id, collect())),
            ];
        });
        $paymentRows = $payments->map(fn (ResellerPayment $payment) => [
            'key' => 'payment-'.$payment->id,
            'date' => $payment->paid_at,
            'time' => $payment->created_at?->timezone('Asia/Jakarta')->format('H:i') ?? '—',
            'number' => 'SET-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
            'type' => $payment->type === 'payment' ? 'reseller_payment' : 'reseller_refund',
            'party' => $payment->agreement?->member?->name ?? 'Reseller',
            'items' => $payment->method.' · '.$payment->notes,
            'quantity' => 0,
            'amount' => (float) $payment->amount,
            'cashier' => $payment->creator?->name ?? '—',
            'shift' => $payment->cashier_shift ?? 'Tidak tercatat',
            'notes' => $payment->notes,
            'kind' => $payment->type === 'payment' ? 'payment' : 'refund',
            'cancelled' => false,
            'reviews' => $formatNotes($paymentNotes->get($payment->id, collect())),
        ]);

        return $documentRows->concat($paymentRows)->sortByDesc(fn ($row) => $row['date'].' '.$row['time'])->values();
    }

    public function storeCashierTransactionNote(Request $request)
    {
        abort_unless($request->user()->role === 'cashier', 403);
        $data = $request->validate([
            'transaction_type' => ['required', Rule::in(['document', 'reseller_payment'])],
            'transaction_id' => ['required', 'integer', 'min:1'],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        $transactionExists = $data['transaction_type'] === 'document'
            ? Document::whereKey($data['transaction_id'])->whereDate('occurred_at', $today)->exists()
            : ResellerPayment::whereKey($data['transaction_id'])->whereDate('paid_at', $today)->exists();
        abort_unless($transactionExists, 404);

        CashierTransactionNote::create([
            ...$data,
            'created_by' => $request->user()->id,
            'cashier_shift' => $request->session()->get('cashier_shift'),
        ]);

        return back()->with('success', 'Catatan tindak lanjut berhasil ditambahkan.');
    }

    private function salesByChannel(string $start, string $end, ?string $shift = null)
    {
        return $this->salesQuery($start, $end, shift: $shift)->addSelect('d.channel')->groupBy('d.channel')->get();
    }

    private function salesQuery(string $start, string $end, bool $includeConsignmentReturns = false, ?string $shift = null): Builder
    {
        $periodStart = CarbonImmutable::parse($start, 'Asia/Jakarta')->startOfDay();
        $periodEnd = CarbonImmutable::parse($end, 'Asia/Jakarta')->endOfDay();
        $types = ['retail_sale', 'buyout_sale', 'consignment_sale', 'sale_return'];
        if ($includeConsignmentReturns) {
            $types[] = 'consignment_return';
        }

        return DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
            ->whereBetween('d.occurred_at', [$periodStart, $periodEnd])
            ->when($shift, fn (Builder $query) => $query->where('d.cashier_shift', $shift))
            ->whereIn('d.type', $types)
            ->where('i.quantity', '>', 0)
            ->selectRaw("SUM(CASE WHEN d.type IN ('retail_sale', 'buyout_sale', 'consignment_sale') THEN i.quantity * i.unit_price ELSE 0 END) as gross, SUM(CASE WHEN d.type = 'sale_return' THEN i.quantity * i.unit_price ELSE 0 END) as returns_value, SUM(CASE WHEN d.type IN ('retail_sale', 'buyout_sale', 'consignment_sale') THEN i.quantity ELSE 0 END) as sold, SUM(CASE WHEN d.type = 'sale_return' THEN i.quantity ELSE 0 END) as returned");
    }

    private function stockByLocation()
    {
        return DB::table('stock_balances as b')->join('stock_locations as l', 'l.id', '=', 'b.stock_location_id')
            ->selectRaw('l.type, SUM(b.quantity) as quantity')
            ->groupBy('l.type')->pluck('quantity', 'type');
    }

    public function products()
    {
        $categories = ['Pajamas', 'One Set', 'Daster'];

        return Inertia::render('Products', [
            'products' => Product::withSum(['balances as warehouse_stock' => fn ($q) => $q->whereHas('location', fn ($l) => $l->where('type', 'warehouse'))], 'quantity')->orderBy('sku')->get(),
            'defaultPrices' => array_combine($categories, array_map(Product::defaultCustomerPrices(...), $categories)),
        ]);
    }

    public function storeProduct(Request $request)
    {
        $this->saveProduct($request, new Product);

        return back()->with('success', 'Produk berhasil ditambahkan.');
    }

    public function updateProduct(Request $request, Product $product)
    {
        $this->saveProduct($request, $product);

        return back()->with('success', 'Produk berhasil diperbarui.');
    }

    private function saveProduct(Request $request, Product $product): void
    {
        $sku = Rule::unique('products', 'sku');
        if ($product->exists) {
            $sku->ignore($product);
        }

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', $sku],
            'category' => ['required', Rule::in(['Pajamas', 'One Set', 'Daster'])],
            'supplier' => 'required|string|max:100',
            'name' => 'required|string|max:150',
            'color' => 'required|string|max:60',
            'size' => ['required', Rule::in(['All Size', 'Big Size'])],
            'selling_price' => 'required|numeric|min:0|max:999999999999',
            'member_price' => 'sometimes|required|numeric|min:0|max:999999999999',
            'reseller_price' => 'sometimes|required|numeric|min:0|max:999999999999',
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.uploaded' => 'Foto gagal diunggah. Pastikan ukuran file maksimal 2 MB.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'photo.image' => 'File yang dipilih harus berupa gambar.',
            'photo.mimes' => 'Pilih foto berformat JPG, PNG, atau WebP.',
        ]);
        unset($data['photo']);

        $photoPath = $request->file('photo')?->store('product-photos', 'local');
        if ($photoPath === false) {
            throw ValidationException::withMessages(['photo' => 'Foto gagal disimpan. Coba unggah lagi.']);
        }

        try {
            $oldPhoto = DB::transaction(function () use ($product, $data, $photoPath) {
                if ($product->exists) {
                    $product = Product::lockForUpdate()->findOrFail($product->id);
                }
                $oldPhoto = $product->photo_path;
                $product->fill($product->exists ? $data : $data + Product::defaultCustomerPrices($data['category']));
                if ($photoPath !== null) {
                    $product->photo_path = $photoPath;
                }
                $product->saveOrFail();

                return $oldPhoto;
            });
        } catch (\Throwable $exception) {
            if ($photoPath !== null) {
                Storage::disk('local')->delete($photoPath);
            }
            throw $exception;
        }

        if ($photoPath !== null && $oldPhoto !== null) {
            Storage::disk('local')->delete($oldPhoto);
        }
    }

    public function deleteProduct(Product $product)
    {
        $photoPath = DB::transaction(function () use ($product) {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            $used = $product->balances()->exists()
                || DocumentItem::where('product_id', $product->id)->exists()
                || DB::table('stock_movements')->where('product_id', $product->id)->exists();

            if ($used) {
                throw ValidationException::withMessages([
                    'product' => 'Produk memiliki stok atau riwayat transaksi sehingga tidak bisa dihapus.',
                ]);
            }

            $photoPath = $product->photo_path;
            $product->delete();

            return $photoPath;
        });

        if ($photoPath !== null) {
            Storage::disk('local')->delete($photoPath);
        }

        return back()->with('success', 'Produk berhasil dihapus.');
    }

    public function productPhoto(Product $product)
    {
        $disk = Storage::disk('local');
        abort_unless($product->photo_path && $disk->exists($product->photo_path), 404);

        return $disk->response($product->photo_path);
    }

    public function members()
    {
        return Inertia::render('Members', ['members' => Member::with('location')->orderBy('name')->get()]);
    }

    public function storeMember(Request $r)
    {
        $data = $this->validateMember($r);
        DB::transaction(function () use ($data) {
            $member = Member::create($data);
            $member->location()->create(['name' => 'Titipan '.$member->name, 'type' => 'consignment']);
        });

        return back()->with('success', 'Member ditambahkan; beli putus dan titip jual tersedia.');
    }

    public function updateMember(Request $request, Member $member)
    {
        $data = $this->validateMember($request);
        DB::transaction(function () use ($member, $data) {
            $member = Member::lockForUpdate()->findOrFail($member->id);
            $member->update($data);
            if ($member->wasChanged('name')) {
                $member->location()->update(['name' => 'Titipan '.$member->name]);
            }
        });

        return back()->with('success', 'Data member berhasil diperbarui.');
    }

    public function deleteMember(Member $member)
    {
        DB::transaction(function () use ($member) {
            $member = Member::lockForUpdate()->findOrFail($member->id);
            $location = $member->location()->first();
            $hasHistory = Document::where('member_id', $member->id)->exists()
                || ($location && (
                    StockBalance::where('stock_location_id', $location->id)->exists()
                    || DocumentItem::where('stock_location_id', $location->id)->exists()
                    || DB::table('stock_movements')->where('stock_location_id', $location->id)->exists()
                ));

            if ($hasHistory) {
                throw ValidationException::withMessages([
                    'member' => 'Member memiliki stok titipan atau riwayat transaksi sehingga tidak bisa dihapus.',
                ]);
            }

            $location?->delete();
            $member->delete();
        });

        return back()->with('success', 'Member berhasil dihapus.');
    }

    private function validateMember(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'address' => 'required|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ], [
            'name.required' => 'Nama member wajib diisi.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'address.required' => 'Alamat wajib diisi.',
        ]);
    }

    public function inventory()
    {
        return Inertia::render('Inventory', ['balances' => StockBalance::with('product', 'location')->where('quantity', '>', 0)->get(), 'movements' => DB::table('stock_movements as m')->join('document_items as i', 'i.id', '=', 'm.document_item_id')->join('documents as d', 'd.id', '=', 'i.document_id')->join('products as p', 'p.id', '=', 'm.product_id')->join('stock_locations as l', 'l.id', '=', 'm.stock_location_id')->select('m.id', 'p.sku', 'p.name', 'l.name as location', 'm.quantity', 'd.number', 'd.occurred_at')->orderByDesc('m.id')->limit(100)->get()]);
    }

    public function transactions(Request $request)
    {
        if ($request->user()->role === 'cashier') {
            $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
            $shift = $request->session()->get('cashier_shift');
            return Inertia::render('Cashier', [
                'products' => Product::withSum([
                    'balances as warehouse_stock' => fn ($query) => $query->whereHas('location', fn ($location) => $location->where('type', 'warehouse')),
                ], 'quantity')->orderBy('name')->orderBy('sku')->get(),
                'documents' => Document::with('items.product')
                    ->whereIn('type', InventoryService::CASHIER_TYPES)->whereDate('occurred_at', $today)
                    ->where('created_by', $request->user()->id)->where('cashier_shift', $shift)
                    ->latest('created_at')->limit(100)->get(),
                'transactionDate' => $today,
                'currentShift' => $shift,
                'savedDocumentId' => $request->session()->get('cashier_document_id'),
            ]);
        }

        return Inertia::render('Transactions', ['products' => Product::orderBy('sku')->get(), 'members' => Member::orderBy('name')->get(), 'documents' => Document::with('items.product', 'member')->latest('id')->limit(100)->get(), 'saleItems' => DocumentItem::with('product', 'document')->where('quantity', '>', 0)->whereHas('document', fn ($q) => $q->whereIn('type', ['retail_sale', 'buyout_sale', 'consignment_sale']))->latest('id')->limit(200)->get()]);
    }

    public function storeTransaction(Request $r, InventoryService $service)
    {
        $cashierDocument = in_array($r->input('type'), InventoryService::CASHIER_TYPES, true);
        $draft = in_array($r->input('type'), InventoryService::DRAFT_TYPES, true);
        $hasItems = $r->has('items');
        $tierRequired = $hasItems || $draft || ($cashierDocument && $r->user()->role === 'cashier');
        abort_unless($r->user()->can('manage-operations') || $cashierDocument, 403);

        $data = $r->validate([
            'request_key' => 'required|uuid', 'type' => ['required', Rule::in(InventoryService::TYPES)],
            'occurred_at' => 'required|date_format:Y-m-d|before_or_equal:today',
            'items' => [Rule::requiredIf($hasItems), Rule::prohibitedIf(! $cashierDocument), 'array', 'list', 'max:100'],
            'items.*' => 'required|array:product_id,quantity',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000000',
            'product_id' => [Rule::requiredIf(! $hasItems), Rule::prohibitedIf($hasItems), 'integer', 'exists:products,id'],
            'quantity' => [Rule::requiredIf(! $hasItems), Rule::prohibitedIf($hasItems), 'integer', 'min:1', 'max:1000000'], 'unit_price' => [Rule::requiredIf(! $tierRequired && ! ($cashierDocument && $r->filled('customer_tier'))), 'nullable', 'numeric', 'min:0', 'max:999999999999'],
            'customer_tier' => [Rule::requiredIf($tierRequired), 'nullable', Rule::in(array_keys(Product::CUSTOMER_TIERS))],
            'member_id' => 'nullable|integer|exists:members,id', 'customer' => [Rule::requiredIf($draft), 'nullable', 'string', 'max:150'],
            'customer_phone' => 'nullable|string|max:30',
            'customer_address' => 'nullable|string|max:2000',
            'channel' => [Rule::requiredIf(fn () => in_array($r->type, InventoryService::CASHIER_TYPES, true)), 'nullable', Rule::in(['offline', 'whatsapp', 'instagram', 'tiktok', 'shopee'])],
            'notes' => [Rule::requiredIf(fn () => in_array($r->type, ['sale_return', 'consignment_return'])), 'nullable', 'string', 'max:2000'],
            'original_item_id' => [Rule::requiredIf(fn () => $r->type === 'sale_return'), 'nullable', 'integer', 'exists:document_items,id'],
            'condition' => [Rule::requiredIf(fn () => in_array($r->type, ['sale_return', 'consignment_return'])), 'nullable', Rule::in(['sellable', 'quarantine'])],
        ]);
        if (in_array($data['type'], ['consignment_sale', 'consignment_return'], true) && ! empty($data['member_id'])) {
            $data['reseller_agreement_id'] = ResellerAgreement::where('member_id', $data['member_id'])
                ->where('status', 'active')->latest('id')->value('id');
        }
        $data['cashier_shift'] = $r->user()->role === 'cashier' ? $r->session()->get('cashier_shift') : null;
        $document = $hasItems
            ? $service->postCart($data, $r->user()->id)
            : $service->post($data, $r->user()->id);
        if ($document->reseller_agreement_id) {
            ResellerAgreement::find($document->reseller_agreement_id)?->synchronizeStatus();
        }

        return back()->with([
            'success' => $draft ? 'Dokumen disimpan dan siap dicetak.' : 'Transaksi dibukukan. Stok dan laporan diperbarui.',
            'cashier_document_id' => $document->id,
        ]);
    }

    public function updateCashierOrder(Request $request, Document $document, InventoryService $service)
    {
        abort_unless($request->user()->role === 'cashier' && $document->type === 'retail_sale', 403);
        $data = $request->validate([
            'order_revision' => 'required|integer|min:0',
            'items' => 'required|array|list|max:100',
            'items.*' => 'required|array:product_id,quantity',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000000',
        ]);
        $service->reviseCashierOrder($document->id, (int) $data['order_revision'], $data['items']);

        return back()->with('success', 'Pesanan diperbarui dan stok disesuaikan.');
    }

    public function cancelCashierOrder(Request $request, Document $document, InventoryService $service)
    {
        abort_unless($request->user()->role === 'cashier' && $document->type === 'retail_sale', 403);
        $data = $request->validate(['order_revision' => 'required|integer|min:0']);
        $service->reviseCashierOrder($document->id, (int) $data['order_revision'], []);

        return back()->with('success', 'Pesanan dibatalkan dan stok dikembalikan.');
    }

    public function print(Request $request, Document $document)
    {
        abort_unless(in_array($document->type, ['retail_sale', 'buyout_sale', 'consignment_sale', ...InventoryService::DRAFT_TYPES], true), 404);

        return view('invoice', [
            'document' => $document->load('items.product', 'member'),
            'title' => match ($document->type) {
                'quotation' => 'Surat Penawaran',
                'purchase_order' => 'Purchase Order (PO)',
                default => 'Invoice Penjualan',
            },
            'customerTier' => Product::CUSTOMER_TIERS[$document->customer_tier] ?? null,
            'isDraft' => in_array($document->type, InventoryService::DRAFT_TYPES, true),
            'isCashierInvoice' => $request->user()->role === 'cashier' && $document->type === 'retail_sale',
        ]);
    }
}
