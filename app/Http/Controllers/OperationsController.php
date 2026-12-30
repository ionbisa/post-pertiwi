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
use App\Models\Branch;
use App\Services\InventoryService;
use App\Services\ProductThumbnail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OperationsController extends Controller
{
    public function dashboard(Request $r)
    {
        $period = $r->validate(['period' => ['nullable', Rule::in(['week', 'month', 'year'])]])['period'] ?? 'month';
        $input = $r->validate(['activity' => ['sometimes', 'date_format:Y-m-d']]);
        $now = CarbonImmutable::now('Asia/Jakarta');
        $day = isset($input['activity']) ? CarbonImmutable::parse($input['activity']) : $now;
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
            'trend' => fn () => $this->monthlyTrend($now),
            'channels' => fn () => $this->salesByChannel($from, $to),
            'salesByCategory' => fn () => $this->numericSalesRows((clone $productSales)->addSelect('p.category as label')->groupBy('p.category')->get()),
            'salesBySize' => fn () => $this->numericSalesRows($productSales->addSelect('p.size as label')->groupBy('p.size')->get()),
            'categories' => fn () => Product::query()->distinct()->orderBy('category')->pluck('category'),
            'stock' => fn () => $this->stockByLocation(),
            'productCount' => fn () => Product::count(),
            'memberCount' => fn () => Member::count(),
            'activityCalendar' => fn () => $this->documentCalendar($day, $now),
            'recent' => fn () => Document::query()
                ->when($r->user()->role === 'cashier', fn ($q) => $q->where('created_by', $r->user()->id))
                ->select('id', 'number', 'type', 'occurred_at', 'customer', 'member_id')
                ->with('items:id,document_id,product_id,quantity', 'items.product:id,name,sku', 'member:id,name')
                ->where('occurred_at', $day->toDateString())->latest('id')->get(),
        ]);
    }

    public function report(Request $request)
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        if ($request->user()->role === 'cashier') {
            $shift = $request->validate(['shift' => ['nullable', Rule::in(['all', 'pagi', 'sore'])]])['shift'] ?? 'all';
            $docs = Document::with(['items.product', 'member', 'creator'])
                ->whereDate('occurred_at', $today->toDateString())->whereNotNull('cashier_shift')
                ->where('created_by', $request->user()->id)
                ->when($shift !== 'all', fn ($query) => $query->where('cashier_shift', $shift))->latest('id')->get();
            $payments = ResellerPayment::with(['agreement.member', 'creator'])
                ->whereDate('paid_at', $today->toDateString())->whereNotNull('cashier_shift')
                ->where('created_by', $request->user()->id)
                ->when($shift !== 'all', fn ($query) => $query->where('cashier_shift', $shift))->latest('id')->get();

            return Inertia::render('CashierReport', [
                'date' => $today->toDateString(),
                'cashierName' => $request->user()->name.' #'.$request->user()->id,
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
        $section = $request->query('section', 'movement');
        validator(['section' => $section], ['section' => ['required', Rule::in(['movement', 'returns', 'shifts', 'sales', 'members', 'stock'])]])->validate();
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
        $shiftSummary = $transactions->groupBy(fn ($row) => $row['operator_id'].'|'.$row['shift'])->map(function ($rows) {
            return [
                'key' => $rows->first()['operator_id'].'|'.$rows->first()['shift'],
                'cashier' => $rows->first()['cashier'].' #'.$rows->first()['operator_id'], 'shift' => $rows->first()['shift'],
                'transactions' => $rows->count(),
                'sales_value' => $rows->where('kind', 'sale')->where('cancelled', false)->sum('amount'),
                'reseller_payments' => $rows->where('kind', 'payment')->sum('amount') - $rows->where('kind', 'refund')->sum('amount'),
            ];
        })->values();

        $resellers = $this->salesQuery($start, $end, includeConsignmentReturns: true, shift: $shiftFilter)
            ->join('members as m', 'm.id', '=', 'd.member_id')
            ->where(function (Builder $query) {
                $query->where('d.channel', 'member')->orWhere('d.type', 'consignment_return');
            })
            ->addSelect('m.id', 'm.name')
            ->selectRaw("SUM(CASE WHEN d.type = 'consignment_return' THEN i.quantity ELSE 0 END) as unsold_returned")
            ->groupBy('m.id', 'm.name')->orderBy('m.name')->get();
        $resellers = $this->numericSalesRows($resellers)->keyBy('id');
        $balanceByMember = $this->resellerBalanceSummary()->keyBy('id');
        $paymentsByMember = $payments->groupBy(fn (ResellerPayment $payment) => $payment->agreement?->member_id)
            ->filter(fn ($rows, $id) => $id !== null);
        $resellerIds = $resellers->keys()->merge($balanceByMember->keys())->merge($paymentsByMember->keys())->unique();
        $resellerReport = $resellerIds->map(function ($id) use ($resellers, $balanceByMember, $paymentsByMember) {
            $sales = $resellers->get($id);
            $balance = $balanceByMember->get($id);
            $periodPayments = $paymentsByMember->get($id, collect());

            return [
                'id' => $id,
                'name' => $sales->name ?? $balance['name'] ?? $periodPayments->first()?->agreement?->member?->name ?? 'Member',
                'gross' => $sales->gross ?? 0,
                'returns_value' => $sales->returns_value ?? 0,
                'sold' => $sales->sold ?? 0,
                'returned' => $sales->returned ?? 0,
                'unsold_returned' => $sales->unsold_returned ?? 0,
                'paid_period' => $periodPayments->where('type', 'payment')->sum('amount'),
                'refunded_period' => $periodPayments->where('type', 'refund')->sum('amount'),
                'billed' => $balance['billed'] ?? 0,
                'paid_total' => $balance['paid_total'] ?? 0,
                'refunded_total' => $balance['refunded_total'] ?? 0,
                'amount_due' => $balance['amount_due'] ?? 0,
                'issued_quantity' => $balance['issued_quantity'] ?? 0,
                'remaining_quantity' => $balance['remaining_quantity'] ?? 0,
                'returned_total' => $balance['returned_total'] ?? 0,
            ];
        })->sortBy('name')->values();
        $resellerTotals = [
            'paid_period' => $resellerReport->sum('paid_period'),
            'refunded_period' => $resellerReport->sum('refunded_period'),
            'billed' => $resellerReport->sum('billed'),
            'amount_due' => $resellerReport->sum('amount_due'),
            'returned_period' => $resellerReport->sum('returned'),
            'unsold_returned' => $resellerReport->sum('unsold_returned'),
        ];

        return Inertia::render('Report', [
            'period' => $period,
            'shift' => $shift,
            'section' => $section,
            'date' => $date,
            'dates' => ['from' => $start, 'to' => $end],
            'channels' => $this->salesByChannel($start, $end, $shiftFilter),
            'sizes' => $this->numericSalesRows((clone $sales)->addSelect('p.size')->groupBy('p.size')->orderBy('p.size')->get()),
            'products' => $this->numericSalesRows($sales->addSelect('p.id', 'p.sku', 'p.name', 'p.category', 'p.color', 'p.size')
                ->groupBy('p.id', 'p.sku', 'p.name', 'p.category', 'p.color', 'p.size')->orderBy('p.sku')->get()),
            'resellerCount' => Member::count(),
            'resellers' => $resellers->values(),
            'resellerReport' => $resellerReport,
            'resellerTotals' => $resellerTotals,
            'stock' => $this->stockByLocation(),
            'transactions' => $transactions,
            'shiftSummary' => $shiftSummary,
        ]);
    }

    private function resellerBalanceSummary()
    {
        $flows = DB::table('documents as d')->where('d.branch_id', Branch::currentId())->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->whereNotNull('d.reseller_agreement_id')->whereIn('d.type', ['consignment_sale', 'consignment_return'])
            ->select('d.reseller_agreement_id', 'd.type', 'i.product_id')
            ->selectRaw('SUM(i.quantity) as quantity')->groupBy('d.reseller_agreement_id', 'd.type', 'i.product_id')->get()
            ->groupBy('reseller_agreement_id');

        return ResellerAgreement::with(['member:id,name', 'items', 'payments'])->get()
            ->groupBy('member_id')->map(function ($agreements, $memberId) use ($flows) {
                $billed = $paid = $refunded = $due = $issuedQuantity = $soldQuantity = $returnedQuantity = $remainingQuantity = 0;
                $member = $agreements->first()->member;

                foreach ($agreements as $agreement) {
                    $agreementFlows = $flows->get($agreement->id, collect());
                    $salesByProduct = $agreementFlows->where('type', 'consignment_sale')->keyBy('product_id');
                    $returnsByProduct = $agreementFlows->where('type', 'consignment_return')->keyBy('product_id');
                    $agreementIssued = (int) $agreement->items->sum('quantity');
                    $agreementValue = (float) $agreement->items->sum(fn ($item) => $item->quantity * (float) $item->unit_price);
                    $agreementSold = (int) $salesByProduct->sum('quantity');
                    $agreementReturned = (int) $returnsByProduct->sum('quantity');
                    $returnedValue = (float) $agreement->items->sum(fn ($item) => min((int) $item->quantity, (int) ($returnsByProduct->get($item->product_id)?->quantity ?? 0)) * (float) $item->unit_price);
                    $agreementBilled = max(0, $agreementValue - $returnedValue);
                    $agreementPaid = (float) $agreement->payments->where('type', 'payment')->sum('amount');
                    $agreementRefunded = (float) $agreement->payments->where('type', 'refund')->sum('amount');

                    $billed += $agreementBilled;
                    $paid += $agreementPaid;
                    $refunded += $agreementRefunded;
                    $due += max(0, $agreementBilled - $agreementPaid + $agreementRefunded);
                    $issuedQuantity += $agreementIssued;
                    $soldQuantity += $agreementSold;
                    $returnedQuantity += $agreementReturned;
                    $remainingQuantity += max(0, $agreementIssued - $agreementSold - $agreementReturned);
                }

                return [
                    'id' => $memberId,
                    'name' => $member?->name ?? 'Member',
                    'billed' => $billed,
                    'paid_total' => $paid,
                    'refunded_total' => $refunded,
                    'amount_due' => $due,
                    'issued_quantity' => $issuedQuantity,
                    'remaining_quantity' => $remainingQuantity,
                    'returned_total' => $returnedQuantity,
                ];
            })->values();
    }

    private function formatReportTransactions($documents, $payments)
    {
        $itemIds = $documents->flatMap(fn (Document $document) => $document->items->pluck('id'))->unique()->values();
        $movementDeltas = $itemIds->isEmpty() ? collect() : DB::table('stock_movements')
            ->whereIn('document_item_id', $itemIds)->select('document_item_id')
            ->selectRaw('SUM(quantity) as delta')->groupBy('document_item_id')->pluck('delta', 'document_item_id');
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
        $documentRows = $documents->map(function (Document $document) use ($documentNotes, $formatNotes, $movementDeltas) {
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
                'operator_id' => $document->created_by,
                'cashier' => $document->creator?->name ?? '—',
                'shift' => $document->cashier_shift ?? 'Tidak tercatat',
                'notes' => $document->notes,
                'condition' => $document->items->pluck('condition')->filter()->unique()->map(fn ($condition) => $condition === 'quarantine' ? 'Karantina' : 'Layak jual')->join(', ') ?: null,
                'stock_delta' => $document->type === 'stock_adjustment'
                    ? (int) $document->items->sum(fn ($item) => (int) ($movementDeltas[$item->id] ?? 0))
                    : null,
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
            'operator_id' => $payment->created_by,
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
            ? Document::whereKey($data['transaction_id'])->where('created_by', $request->user()->id)->whereDate('occurred_at', $today)->exists()
            : ResellerPayment::whereKey($data['transaction_id'])->where('created_by', $request->user()->id)->whereDate('paid_at', $today)->exists();
        abort_unless($transactionExists, 404);

        CashierTransactionNote::create([
            ...$data,
            'created_by' => $request->user()->id,
            'cashier_shift' => $request->session()->get('cashier_shift'),
        ]);

        return back()->with('success', 'Catatan tindak lanjut berhasil ditambahkan.');
    }

    private function numericSalesRows(Collection $rows): Collection
    {
        // MySQL returns SUM values as decimal strings; keep the JSON contract consistent across databases.
        return $rows->map(function ($row) {
            foreach (['sold', 'returned', 'unsold_returned'] as $field) {
                if (property_exists($row, $field)) $row->$field = (int) $row->$field;
            }
            foreach (['gross', 'returns_value'] as $field) {
                if (property_exists($row, $field)) $row->$field = (float) $row->$field;
            }
            return $row;
        });
    }

    private function salesByChannel(string $start, string $end, ?string $shift = null)
    {
        return $this->numericSalesRows($this->salesQuery($start, $end, shift: $shift)->addSelect('d.channel')->groupBy('d.channel')->get());
    }

    private function monthlyTrend(CarbonImmutable $today): array
    {
        // Keep one extra month for the first visible month's comparison.
        $first = $today->startOfMonth()->subMonths(12);
        $daily = $this->salesQuery($first->toDateString(), $today->toDateString())
            ->whereNull('d.cancelled_at')
            ->addSelect('d.occurred_at')->groupBy('d.occurred_at')->get()
            ->groupBy(fn ($row) => substr($row->occurred_at, 0, 7));

        $totals = static fn ($rows) => [
            'net' => (float) $rows->sum('gross') - (float) $rows->sum('returns_value'),
            'sold' => (int) $rows->sum('sold'),
            'returns' => (float) $rows->sum('returns_value'),
            'returned' => (int) $rows->sum('returned'),
        ];
        $months = [];
        for ($i = 0; $i <= 12; $i++) {
            $key = $first->addMonths($i)->format('Y-m');
            $months[] = ['month' => $key] + $totals($daily->get($key, collect()));
        }

        $previous = $today->subMonthNoOverflow();
        $cutoff = $today->day === $today->daysInMonth ? $previous->endOfMonth() : $previous;
        $comparison = $daily->get($previous->format('Y-m'), collect())
            ->filter(fn ($row) => $row->occurred_at <= $cutoff->toDateString());

        return [
            'months' => $months,
            'date' => $today->toDateString(),
            'previousThrough' => $cutoff->toDateString(),
            'previous' => $totals($comparison),
        ];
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
            ->where('d.branch_id', Branch::currentId())
            ->when(auth()->user()?->role === 'cashier', fn ($q) => $q->where('d.created_by', auth()->id()))
            ->whereBetween('d.occurred_at', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->when($shift, fn (Builder $query) => $query->where('d.cashier_shift', $shift))
            ->whereIn('d.type', $types)
            ->where('i.quantity', '>', 0)
            ->selectRaw("SUM(CASE WHEN d.type IN ('retail_sale', 'buyout_sale', 'consignment_sale') THEN i.quantity * i.unit_price ELSE 0 END) as gross, SUM(CASE WHEN d.type = 'sale_return' THEN i.quantity * i.unit_price ELSE 0 END) as returns_value, SUM(CASE WHEN d.type IN ('retail_sale', 'buyout_sale', 'consignment_sale') THEN i.quantity ELSE 0 END) as sold, SUM(CASE WHEN d.type = 'sale_return' THEN i.quantity ELSE 0 END) as returned");
    }

    private function stockByLocation()
    {
        return DB::table('stock_balances as b')->where('l.branch_id', Branch::currentId())->join('stock_locations as l', 'l.id', '=', 'b.stock_location_id')
            ->selectRaw('l.type, SUM(b.quantity) as quantity')
            ->groupBy('l.type')->pluck('quantity', 'type')->map(fn ($quantity) => (int) $quantity);
    }

    public function products()
    {
        $categories = Product::CATEGORIES;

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
        $withoutSize = $request->input('category') === 'Mukenah';
        $tierPrice = in_array($request->input('category'), ['Gamis', 'Mukenah'], true)
            ? 'required|numeric|min:0|max:999999999999'
            : 'sometimes|required|numeric|min:0|max:999999999999';
        $sku = Rule::unique('products', 'sku');
        if ($product->exists) {
            $sku->ignore($product);
        }

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', $sku],
            'category' => ['required', Rule::in(Product::CATEGORIES)],
            'supplier' => 'required|string|max:100',
            'name' => 'required|string|max:150',
            'color' => 'required|string|max:60',
            'size' => $withoutSize ? ['exclude'] : ['required', Rule::in(['All Size', 'Big Size'])],
            'selling_price' => 'required|numeric|min:0|max:999999999999',
            'member_price' => $tierPrice,
            'reseller_price' => $tierPrice,
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.uploaded' => 'Foto gagal diunggah. Pastikan ukuran file maksimal 2 MB.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'photo.image' => 'File yang dipilih harus berupa gambar.',
            'photo.mimes' => 'Pilih foto berformat JPG, PNG, atau WebP.',
        ]);
        unset($data['photo']);
        if ($withoutSize) {
            $data['size'] = Product::WITHOUT_SIZE;
        }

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

        if ($photoPath !== null) {
            try {
                app(ProductThumbnail::class)->generate($photoPath);
            } catch (\Throwable $error) {
                report($error);
            }
            $this->removeUnusedThumbnail($oldPhoto);
        }
    }

    private function removeUnusedThumbnail(?string $path): void
    {
        if ($path && !Product::where('photo_path', $path)->exists()) {
            Storage::disk('local')->delete(ProductThumbnail::path($path));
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

        $this->removeUnusedThumbnail($photoPath);

        return back()->with('success', 'Produk berhasil dihapus.');
    }

    public function productPhoto(Request $request, Product $product)
    {
        $disk = Storage::disk('local');
        abort_unless($product->photo_path && $disk->exists($product->photo_path), 404);

        $version = hash('sha256', $product->photo_path);
        abort_if($request->has('v') && $request->query('v') !== $version, 404);
        $thumbnail = $request->boolean('thumbnail');
        $path = $thumbnail ? ProductThumbnail::path($product->photo_path) : $product->photo_path;
        $fallback = $thumbnail && !$disk->exists($path);

        return $disk->response($fallback ? $product->photo_path : $path, null, [
            'Cache-Control' => $request->has('v') && !$fallback ? 'private, max-age=86400' : 'private, no-store',
            'Vary' => 'Cookie',
        ]);
    }

    public function members()
    {
        return redirect('/reseller');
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

    public function inventory(Request $request)
    {
        $input = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $now = CarbonImmutable::now('Asia/Jakarta');
        $day = isset($input['date']) ? CarbonImmutable::parse($input['date']) : $now;
        $ledger = DB::table('stock_movements as m')
            ->join('document_items as i', 'i.id', '=', 'm.document_item_id')
            ->join('documents as d', 'd.id', '=', 'i.document_id')->where('d.branch_id', Branch::currentId());

        return Inertia::render('Inventory', [
            'balances' => fn () => StockBalance::whereHas('location')->with('product', 'location')->get(),
            'calendar' => fn () => [
                'today' => $now->toDateString(),
                'date' => $day->toDateString(),
                'updated' => $now->format('d/m/Y H:i:s'),
                'days' => (clone $ledger)
                    ->whereBetween('d.occurred_at', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
                    ->selectRaw('d.occurred_at, count(*) as entries')
                    ->groupBy('d.occurred_at')->pluck('entries', 'occurred_at'),
            ],
            'movements' => fn () => (clone $ledger)
                ->where('d.occurred_at', $day->toDateString())
                ->join('products as p', 'p.id', '=', 'm.product_id')
                ->join('stock_locations as l', 'l.id', '=', 'm.stock_location_id')
                ->select('m.id', 'p.sku', 'p.name', 'l.name as location', 'm.quantity', 'd.number', 'd.occurred_at')
                ->orderByDesc('m.id')->get(),
        ]);
    }

    public function adjustProductStock(Request $request, Product $product, InventoryService $service)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:0|max:1000000',
            'notes' => 'required|string|max:1000',
        ], [
            'quantity.required' => 'Jumlah stok wajib diisi.',
            'notes.required' => 'Alasan koreksi wajib diisi.',
        ]);
        $warehouse = StockLocation::where('type', 'warehouse')->firstOrFail();
        $service->adjustBalance($product, $warehouse, (int) $data['quantity'], $data['notes'], $request->user()->id);

        return back()->with('success', 'Stok gudang diperbarui dan koreksi dicatat pada riwayat.');
    }

    private function documentCalendar(CarbonImmutable $day, CarbonImmutable $now): array
    {
        return [
            'date' => $day->toDateString(),
            'today' => $now->toDateString(),
            'updated' => $now->format('H:i:s'),
            'days' => Document::query()
                ->when(auth()->user()->role === 'cashier', fn ($q) => $q->where('created_by', auth()->id()))
                ->whereBetween('occurred_at', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
                ->selectRaw('occurred_at, count(*) as entries')
                ->groupBy('occurred_at')->pluck('entries', 'occurred_at'),
        ];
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
                    ->where('register_session_id', $request->session()->get('register_id'))
                    ->latest('created_at')->limit(100)->get(),
                'transactionDate' => $today,
                'currentShift' => $shift,
                'savedDocumentId' => $request->session()->get('cashier_document_id'),
            ]);
        }

        $input = $request->validate(['history' => ['sometimes', 'date_format:Y-m-d']]);
        $now = CarbonImmutable::now('Asia/Jakarta');
        $day = isset($input['history']) ? CarbonImmutable::parse($input['history']) : $now;

        return Inertia::render('Transactions', [
            'products' => fn () => Product::orderBy('sku')->get(),
            'members' => fn () => Member::orderBy('name')->get(),
            'historyCalendar' => fn () => $this->documentCalendar($day, $now),
            'documents' => fn () => Document::with('items.product', 'member')
                ->where('occurred_at', $day->toDateString())->latest('id')->get(),
            'saleItems' => fn () => DocumentItem::with('product', 'document')->where('quantity', '>', 0)
                ->whereHas('document', fn ($q) => $q->whereIn('type', ['retail_sale', 'buyout_sale', 'consignment_sale']))
                ->latest('id')->limit(200)->get(),
        ]);
    }

    public function storeTransaction(Request $r, InventoryService $service)
    {
        $cashierDocument = in_array($r->input('type'), InventoryService::CASHIER_TYPES, true);
        $draft = in_array($r->input('type'), InventoryService::DRAFT_TYPES, true);
        $hasItems = $r->has('items');
        $tierRequired = $hasItems || $draft || ($cashierDocument && $r->user()->role === 'cashier');
        abort_unless($r->user()->can('manage-operations') || $cashierDocument, 403);

        $data = $r->validate([
            'payment_method' => ['nullable', Rule::in(['cash', 'transfer', 'other', 'unpaid'])],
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
        if ($r->user()->role === 'cashier') {
            $data['occurred_at'] = today()->toDateString();
            if ($data['type'] === 'retail_sale' && $r->session()->has('register_id')) {
                $r->validate(['payment_method' => 'required']);
            }
        }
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
        abort_unless($request->user()->role === 'cashier' && $document->type === 'retail_sale' && $document->created_by === $request->user()->id && $document->register_session_id === $request->session()->get('register_id'), 403);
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
        abort_unless($request->user()->role === 'cashier' && $document->type === 'retail_sale' && $document->created_by === $request->user()->id && $document->register_session_id === $request->session()->get('register_id'), 403);
        $data = $request->validate(['order_revision' => 'required|integer|min:0']);
        $service->reviseCashierOrder($document->id, (int) $data['order_revision'], []);

        return back()->with('success', 'Pesanan dibatalkan dan stok dikembalikan.');
    }

    public function print(Request $request, Document $document)
    {
        abort_unless(in_array($document->type, ['retail_sale', 'buyout_sale', 'consignment_sale', ...InventoryService::DRAFT_TYPES], true), 404);

        abort_if($request->user()->role === 'cashier' && $document->created_by !== $request->user()->id, 403);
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
