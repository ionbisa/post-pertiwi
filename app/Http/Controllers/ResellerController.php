<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Document;
use App\Models\Product;
use App\Models\ResellerAgreement;
use App\Models\ResellerAgreementItem;
use App\Models\ResellerPayment;
use App\Models\StockLocation;
use App\Services\InventoryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ResellerController extends Controller
{
    public function catalog()
    {
        return Inertia::render('ResellerCatalog', [
            'products' => Product::withSum([
                'balances as warehouse_stock' => fn ($query) => $query->whereHas('location', fn ($location) => $location->where('type', 'warehouse')),
            ], 'quantity')
                ->orderByRaw("CASE category WHEN 'Pajamas' THEN 1 WHEN 'One Set' THEN 2 WHEN 'Daster' THEN 3 WHEN 'Gamis' THEN 4 WHEN 'Mukenah' THEN 5 ELSE 6 END")
                ->orderBy('sku')->get(),
        ]);
    }

    public function index()
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        $agreements = ResellerAgreement::with(['member', 'items.product', 'payments'])
            ->latest('id')->get()->map(function (ResellerAgreement $agreement) use ($today) {
                $sales = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
                    ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_sale')
                    ->selectRaw('COALESCE(SUM(i.quantity * i.unit_price), 0) as amount, COALESCE(SUM(i.quantity), 0) as quantity')->first();
                $returned = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
                    ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_return')->sum('i.quantity');
                $returnedByProduct = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
                    ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_return')
                    ->select('i.product_id')->selectRaw('SUM(i.quantity) as quantity')->groupBy('i.product_id')->pluck('quantity', 'product_id');
                $issued = $agreement->items->sum('quantity');
                $contractValue = $agreement->items->sum(fn ($item) => $item->quantity * (float) $item->unit_price);
                $returnedValue = $agreement->items->sum(fn ($item) => min($item->quantity, (int) ($returnedByProduct[$item->product_id] ?? 0)) * (float) $item->unit_price);
                $paid = (float) $agreement->payments->where('type', 'payment')->sum('amount');
                $refunded = (float) $agreement->payments->where('type', 'refund')->sum('amount');
                $netValue = max(0, $contractValue - $returnedValue);
                $balance = $netValue - $paid + $refunded;
                $amountDue = max(0, $balance);
                $surplus = max(0, -$balance);
                $remaining = max(0, $issued - (int) $sales->quantity - (int) $returned);
                $paymentDue = $this->paymentDue($agreement, $today, $amountDue > 0);
                $storedSchedule = $agreement->payment_dates ?? [];
                $paymentStartDate = isset($storedSchedule['_start_date']) ? $storedSchedule['_start_date'] : $agreement->pickup_date;
                $scheduledDates = isset($storedSchedule['_dates']) ? $storedSchedule['_dates'] : $storedSchedule;

                return [
                    'id' => $agreement->id,
                    'member' => $agreement->member->only('id', 'name', 'phone'),
                    'pickup_date' => $agreement->pickup_date,
                    'return_due_date' => $agreement->return_due_date,
                    'payment_schedule_type' => $agreement->payment_schedule_type,
                    'payment_start_date' => $paymentStartDate,
                    'payment_days' => $agreement->payment_days ?? [],
                    'payment_dates' => $scheduledDates,
                    'payment_day_of_month' => $agreement->payment_day_of_month,
                    'payment_method' => $agreement->payment_method,
                    'return_value_handling' => $agreement->return_value_handling,
                    'notes' => $agreement->notes,
                    'status' => $agreement->status,
                    'issued_quantity' => $issued,
                    'returned_quantity' => (int) $returned,
                    'sold_quantity' => (int) $sales->quantity,
                    'remaining_quantity' => $remaining,
                    'return_overdue' => $remaining > 0 && CarbonImmutable::parse($agreement->return_due_date, 'Asia/Jakarta')->lessThan($today),
                    'contract_value' => (float) $contractValue,
                    'returned_value' => (float) $returnedValue,
                    'sales_amount' => (float) $sales->amount,
                    'paid_amount' => (float) $paid,
                    'refunded_amount' => (float) $refunded,
                    'amount_due' => $amountDue,
                    'surplus_amount' => $surplus,
                    'credit_balance' => $agreement->return_value_handling === 'credit' ? $surplus : 0,
                    'refundable_amount' => $agreement->return_value_handling === 'refund' ? $surplus : 0,
                    'payment_due' => $paymentDue?->toDateString(),
                    'payment_overdue' => $paymentDue?->isBefore($today) ?? false,
                    'items' => $agreement->items->map(fn ($item) => [
                        'sku' => $item->product->sku,
                        'name' => $item->product->name,
                        'size' => $item->product->size,
                        'quantity' => $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                    ])->values(),
                    'payments' => $agreement->payments->map(fn ($payment) => [
                        'id' => $payment->id, 'type' => $payment->type, 'paid_at' => $payment->paid_at,
                        'amount' => (float) $payment->amount, 'method' => $payment->method, 'notes' => $payment->notes,
                    ])->values(),
                ];
            })->values();

        $warehouse = StockLocation::where('type', 'warehouse')->first();
        $warehouseStock = $warehouse
            ? DB::table('stock_balances')->where('stock_location_id', $warehouse->id)->pluck('quantity', 'product_id')
            : collect();

        return Inertia::render('ResellerManagement', [
            'agreements' => $agreements,
            'members' => Member::with('location')->orderBy('name')->get(),
            'products' => Product::orderBy('name')->orderBy('size')->get(['id', 'sku', 'name', 'size', 'reseller_price'])
                ->map(fn (Product $product) => [...$product->toArray(), 'warehouse_stock' => (int) ($warehouseStock[$product->id] ?? 0)]),
            'today' => $today->toDateString(),
            'createdAgreementId' => session('created_agreement_id'),
            'savedPaymentId' => session('saved_payment_id'),
        ]);
    }

    public function invoice(ResellerAgreement $agreement)
    {
        $agreement->load(['member', 'items.product', 'payments']);
        $document = $agreement->documents()->where('type', 'consignment')->with('items.product')->firstOrFail();

        return view('reseller-invoice', compact('agreement', 'document'));
    }

    public function stockCard(ResellerAgreement $agreement)
    {
        $agreement->load(['member', 'items.product', 'payments']);
        $sold = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_sale')
            ->select('i.product_id')->selectRaw('SUM(i.quantity) as quantity')->groupBy('i.product_id')->pluck('quantity', 'product_id');
        $returned = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_return')
            ->select('i.product_id')->selectRaw('SUM(i.quantity) as quantity')->groupBy('i.product_id')->pluck('quantity', 'product_id');
        $items = $agreement->items->map(function ($item) use ($sold, $returned) {
            $soldQuantity = (int) ($sold[$item->product_id] ?? 0);
            $returnedQuantity = (int) ($returned[$item->product_id] ?? 0);

            return [
                'product' => $item->product,
                'issued' => (int) $item->quantity,
                'sold' => $soldQuantity,
                'returned' => $returnedQuantity,
                'remaining' => max(0, (int) $item->quantity - $soldQuantity - $returnedQuantity),
                'unit_price' => (float) $item->unit_price,
            ];
        });

        return view('reseller-stock-card', [
            'agreement' => $agreement,
            'items' => $items,
            'products' => Product::orderBy('sku')->get(['id', 'sku', 'name', 'color', 'size', 'reseller_price']),
            'canManage' => true,
            'recentTransactions' => $agreement->documents()->where(function ($query) {
                $query->whereIn('type', ['consignment_sale', 'consignment_return'])
                    ->orWhere(fn ($query) => $query->where('type', 'consignment')->where('notes', 'like', 'Pengganti retur%'));
            })
                ->with('items.product')->latest('id')->get(),
        ]);
    }

    public function settleStock(Request $request, ResellerAgreement $agreement, InventoryService $inventory)
    {
        abort_unless($agreement->status === 'active', 422, 'Perjanjian reseller sudah selesai.');
        $data = $request->validate([
            'action' => ['required', Rule::in(['sale', 'return', 'defect', 'exchange'])],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'replacement_product_id' => ['required_if:action,exchange', 'nullable', 'integer', 'different:product_id', 'exists:products,id'],
            'occurred_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $issued = ResellerAgreementItem::where('reseller_agreement_id', $agreement->id)->where('product_id', $data['product_id'])->first();
        if (! $issued) {
            throw ValidationException::withMessages(['product_id' => 'Produk tersebut tidak tercatat pada kartu stok reseller ini.']);
        }
        $sold = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_sale')->where('i.product_id', $data['product_id'])->sum('i.quantity');
        $returned = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_return')->where('i.product_id', $data['product_id'])->sum('i.quantity');
        $remaining = (int) $issued->quantity - (int) $sold - (int) $returned;
        if ((int) $data['quantity'] > $remaining) {
            throw ValidationException::withMessages(['quantity' => "Qty melebihi sisa titipan ({$remaining} pcs)."]);
        }

        $created = DB::transaction(function () use ($request, $agreement, $inventory, $data, $issued) {
            $base = [
                'request_key' => (string) \Illuminate\Support\Str::uuid(),
                'occurred_at' => $data['occurred_at'], 'product_id' => (int) $data['product_id'],
                'quantity' => (int) $data['quantity'], 'member_id' => $agreement->member_id,
                'reseller_agreement_id' => $agreement->id,
                'cashier_shift' => $request->user()->role === 'cashier' ? $request->session()->get('cashier_shift') : null,
                'unit_price' => (float) $issued->unit_price,
                'notes' => trim(($data['notes'] ?? '').match ($data['action']) {
                    'defect' => ' · Retur rijek',
                    'exchange' => ' · Tukar motif/ukuran',
                    'return' => ' · Pengembalian produk tidak terjual',
                    default => ' · Setoran barang terjual',
                }),
            ];

            if ($data['action'] === 'sale') {
                $sale = $inventory->post($base + ['type' => 'consignment_sale'], $request->user()->id);
                return [$sale, null];
            }

            $returned = $inventory->post($base + [
                'type' => 'consignment_return',
                'condition' => $data['action'] === 'defect' ? 'quarantine' : 'sellable',
            ], $request->user()->id);

            if ($data['action'] !== 'exchange') return [$returned, null];

            $replacement = Product::findOrFail($data['replacement_product_id']);
            $replacementLine = ResellerAgreementItem::where('reseller_agreement_id', $agreement->id)->where('product_id', $replacement->id)->first();
            if ($replacementLine) {
                $replacementLine->increment('quantity', (int) $data['quantity']);
            } else {
                ResellerAgreementItem::create([
                    'reseller_agreement_id' => $agreement->id, 'product_id' => $replacement->id,
                    'quantity' => (int) $data['quantity'], 'unit_price' => $replacement->reseller_price,
                ]);
            }
            $issuedReplacement = $inventory->post([
                ...$base, 'request_key' => (string) \Illuminate\Support\Str::uuid(),
                'type' => 'consignment', 'product_id' => $replacement->id,
                'unit_price' => $replacement->reseller_price,
                'notes' => 'Pengganti retur '.$returned->number,
            ], $request->user()->id);

            return [$returned, $issuedReplacement];
        }, 3);

        $agreement->synchronizeStatus();
        $snapshot = $this->accountSnapshot($agreement);
        foreach ($created as $document) {
            if ($document) {
                DB::table('documents')->where('id', $document->id)->update([
                    'reseller_total_due_snapshot' => $snapshot['total_due'],
                    'reseller_total_paid_snapshot' => $snapshot['total_paid'],
                    'reseller_balance_snapshot' => $snapshot['balance'],
                    'reseller_fully_settled_snapshot' => $snapshot['fully_settled'],
                ]);
            }
        }
        return redirect()->route('reseller.stock-card', $agreement)->with('settlement_receipts', collect($created)->filter()->map(fn ($document) => $document->id)->values()->all());
    }

    public function settlementReceipt(ResellerAgreement $agreement, Document $document)
    {
        abort_unless((int) $document->reseller_agreement_id === (int) $agreement->id && in_array($document->type, ['consignment_sale', 'consignment_return', 'consignment'], true), 404);
        $snapshot = $document->reseller_balance_snapshot === null ? $this->accountSnapshot($agreement) : [
            'total_due' => (float) $document->reseller_total_due_snapshot,
            'total_paid' => (float) $document->reseller_total_paid_snapshot,
            'balance' => (float) $document->reseller_balance_snapshot,
            'fully_settled' => (bool) $document->reseller_fully_settled_snapshot,
        ];
        return view('reseller-settlement-receipt', ['agreement' => $agreement->load('member'), 'document' => $document->load('items.product'), 'snapshot' => $snapshot]);
    }

    public function paymentReceipt(ResellerAgreement $agreement, ResellerPayment $payment)
    {
        abort_unless((int) $payment->reseller_agreement_id === (int) $agreement->id, 404);
        $snapshot = $payment->balance_snapshot === null ? $this->accountSnapshot($agreement) : [
            'total_due' => (float) $payment->total_due_snapshot,
            'total_paid' => (float) $payment->total_paid_snapshot,
            'balance' => (float) $payment->balance_snapshot,
            'fully_settled' => (bool) $payment->fully_settled_snapshot,
        ];
        return view('reseller-payment-receipt', ['agreement' => $agreement->load('member'), 'payment' => $payment, 'snapshot' => $snapshot]);
    }

    public function paymentProof(ResellerAgreement $agreement, ResellerPayment $payment)
    {
        abort_unless((int) $payment->reseller_agreement_id === (int) $agreement->id, 404);
        $disk = Storage::disk('local');
        abort_unless($payment->proof_path && $disk->exists($payment->proof_path), 404);

        return response()->file($disk->path($payment->proof_path), [
            'Content-Type' => $disk->mimeType($payment->proof_path),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function accountSnapshot(ResellerAgreement $agreement): array
    {
        $totalIssued = (int) $agreement->items()->sum('quantity');
        $totalSold = (int) DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_sale')->sum('i.quantity');
        $totalReturned = (int) DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_return')->sum('i.quantity');
        $issuedValue = (float) $agreement->items()->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as total')->value('total');
        $returnedValue = (float) DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->join('reseller_agreement_items as ai', function ($join) use ($agreement) {
                $join->on('ai.product_id', '=', 'i.product_id')->where('ai.reseller_agreement_id', '=', $agreement->id);
            })->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_return')
            ->selectRaw('COALESCE(SUM(i.quantity * ai.unit_price), 0) as total')->value('total');
        $payments = (float) $agreement->payments()->where('type', 'payment')->sum('amount');
        $refunds = (float) $agreement->payments()->where('type', 'refund')->sum('amount');
        $totalDue = max(0, $issuedValue - $returnedValue);
        $totalPaid = max(0, $payments - $refunds);
        $balance = max(0, $totalDue - $totalPaid);

        return [
            'total_due' => $totalDue,
            'total_paid' => $totalPaid,
            'balance' => $balance,
            'fully_settled' => $totalSold + $totalReturned >= $totalIssued
                && ($agreement->return_value_handling === 'refund'
                    ? abs($totalPaid - $totalDue) < 0.01
                    : $totalPaid >= $totalDue),
        ];
    }

    public function store(Request $request, InventoryService $inventory)
    {
        // Older browser bundles may not send this newly added field yet.
        // Default the schedule independently from the agreement's pickup/return markers.
        if ($request->input('payment_schedule_type') !== 'none' && ! $request->filled('payment_start_date')) {
            $request->merge(['payment_start_date' => CarbonImmutable::today('Asia/Jakarta')->toDateString()]);
        }

        $rules = [
            'request_key' => ['required', 'uuid', 'unique:reseller_agreements,request_key'],
            'member_id' => ['nullable', 'integer', 'required_without:member_name', 'exists:members,id'],
            'member_name' => ['required_without:member_id', 'nullable', 'string', 'max:150'],
            'member_phone' => ['required_without:member_id', 'nullable', 'string', 'max:30'],
            'member_address' => ['required_without:member_id', 'nullable', 'string', 'max:2000'],
            'pickup_date' => ['required', 'date_format:Y-m-d'],
            'return_due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:pickup_date'],
            'payment_schedule_type' => ['required', Rule::in(['none', 'daily', 'weekdays', 'dates', 'monthly', 'immediate'])],
            'payment_start_date' => ['required_unless:payment_schedule_type,none', 'nullable', 'date_format:Y-m-d'],
            'payment_days' => ['required_if:payment_schedule_type,weekdays', 'array', 'min:1'],
            'payment_days.*' => ['integer', 'between:1,7'],
            'payment_dates' => ['required', 'array', 'min:1'],
            'payment_dates.*' => ['date_format:Y-m-d', 'after_or_equal:payment_start_date'],
            'payment_day_of_month' => ['nullable', 'integer', 'between:1,31'],
            'payment_method' => ['nullable', Rule::in(['cash', 'transfer', 'other'])],
            'return_value_handling' => ['required', Rule::in(['agreement', 'credit', 'refund'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];

        // Validate schedule fields only when that schedule is selected. The form
        // may retain stale values from a previous selection in the browser.
        if ($request->input('payment_schedule_type') !== 'dates') {
            unset($rules['payment_dates'], $rules['payment_dates.*']);
        }
        if ($request->input('payment_schedule_type') !== 'weekdays') {
            unset($rules['payment_days'], $rules['payment_days.*']);
        }
        if ($request->input('payment_schedule_type') === 'none') {
            unset($rules['payment_start_date']);
        }

        $data = $request->validate($rules, [
            'return_due_date.after_or_equal' => 'Tanggal retur harus sama dengan atau setelah tanggal pengambilan.',
            'payment_days.required_if' => 'Pilih minimal satu hari setoran.',
            'payment_dates.required_if' => 'Tambahkan minimal satu tanggal setoran.',
            'payment_start_date.required_unless' => 'Tanggal mulai setoran wajib diisi jika memakai jadwal setoran.',
            'payment_start_date.date_format' => 'Tanggal mulai setoran tidak valid.',
            'items.*.product_id.distinct' => 'SKU yang sama tidak boleh dipilih lebih dari sekali. Ganti atau hapus baris duplikat.',
        ]);
        $data['cashier_shift'] = $request->user()->role === 'cashier' ? $request->session()->get('cashier_shift') : null;

        $data['payment_days'] = $data['payment_schedule_type'] === 'weekdays' ? $data['payment_days'] : null;
        $scheduledDates = $data['payment_schedule_type'] === 'dates' ? $data['payment_dates'] : [];
        // Scheduled installments are bounded to one month from the payment start date.
        if ($data['payment_schedule_type'] === 'dates') {
            $scheduleEnd = CarbonImmutable::parse($data['payment_start_date'], 'Asia/Jakarta')->addMonthNoOverflow()->toDateString();
            validator(['payment_dates' => $scheduledDates], ['payment_dates.*' => ['before_or_equal:'.$scheduleEnd]])->validate();
        }
        $data['payment_dates'] = $data['payment_schedule_type'] === 'none'
            ? null
            : ['_start_date' => $data['payment_start_date'], '_dates' => $scheduledDates];
        unset($data['payment_start_date']);
        $data['payment_day_of_month'] = null;
        if ($data['payment_schedule_type'] === 'none') $data['payment_method'] = null;

        $agreement = DB::transaction(function () use (&$data, $inventory, $request) {
            if (empty($data['member_id'])) {
                $member = Member::create(['name' => $data['member_name'], 'phone' => $data['member_phone'], 'address' => $data['member_address']]);
                $member->location()->create(['name' => 'Titipan '.$member->name, 'type' => 'consignment']);
                $data['member_id'] = $member->id;
            }
            unset($data['member_name'], $data['member_phone'], $data['member_address']);
            return $inventory->createResellerAgreement($data, $request->user()->id);
        }, 3);

        return redirect('/reseller')->with('success', 'Pengambilan reseller dicatat dan stok titipan dipindahkan ke lokasi member.')
            ->with('created_agreement_id', $agreement->id);
    }

    public function payment(Request $request, ResellerAgreement $agreement)
    {
        abort_unless($agreement->status === 'active', 422);
        $data = $request->validate([
            'type' => ['required', Rule::in(['payment', 'refund'])],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'method' => ['required', Rule::in(['cash', 'transfer', 'other'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof' => [Rule::requiredIf($request->user()->role === 'cashier' && $request->input('type') === 'payment'), 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=10000,max_height=10000'],
        ], [
            'proof.required' => 'Bukti pembayaran wajib diunggah untuk setoran tunai maupun transfer.',
            'proof.image' => 'Bukti pembayaran harus berupa foto atau gambar.',
            'proof.mimes' => 'Gunakan gambar JPG, PNG, atau WebP.',
            'proof.max' => 'Ukuran bukti pembayaran maksimal 5 MB.',
        ]);
        unset($data['proof']);
        $proofPath = null;
        try {
            $payment = DB::transaction(function () use ($request, $agreement, $data, &$proofPath) {
                $agreement = ResellerAgreement::query()->lockForUpdate()->findOrFail($agreement->id);
                abort_unless($agreement->status === 'active', 422);
                $gross = (float) $agreement->items()->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as total')->value('total');
                $returned = DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
                    ->join('reseller_agreement_items as ai', function ($join) use ($agreement) {
                        $join->on('ai.product_id', '=', 'i.product_id')->where('ai.reseller_agreement_id', '=', $agreement->id);
                    })->where('d.reseller_agreement_id', $agreement->id)->where('d.type', 'consignment_return')
                    ->selectRaw('COALESCE(SUM(i.quantity * ai.unit_price), 0) as total')->value('total');
                $paid = (float) $agreement->payments()->where('type', 'payment')->sum('amount');
                $refunded = (float) $agreement->payments()->where('type', 'refund')->sum('amount');
                $netValue = max(0, $gross - (float) $returned);
                $limit = $data['type'] === 'payment'
                    ? max(0, $netValue - $paid + $refunded)
                    : ($agreement->return_value_handling === 'refund' ? max(0, $paid - $refunded - $netValue) : 0);
                validator(['amount' => $data['amount']], ['amount' => ['lte:'.$limit]])->validate();

                if ($request->hasFile('proof')) {
                    $proofPath = $request->file('proof')->store('reseller-payment-proofs/'.$agreement->id, 'local');
                    if (! $proofPath) {
                        throw ValidationException::withMessages(['proof' => 'Bukti pembayaran gagal disimpan. Silakan coba lagi.']);
                    }
                    $data['proof_path'] = $proofPath;
                }

                $payment = $agreement->payments()->create([
                    ...$data,
                    'created_by' => $request->user()->id,
                    'cashier_shift' => $request->user()->role === 'cashier' ? $request->session()->get('cashier_shift') : null,
                ]);
                $agreement->synchronizeStatus();
                $snapshot = $this->accountSnapshot($agreement);
                $payment->update([
                    'total_due_snapshot' => $snapshot['total_due'],
                    'total_paid_snapshot' => $snapshot['total_paid'],
                    'balance_snapshot' => $snapshot['balance'],
                    'fully_settled_snapshot' => $snapshot['fully_settled'],
                ]);

                return $payment;
            });
        } catch (\Throwable $exception) {
            if ($proofPath) {
                Storage::disk('local')->delete($proofPath);
            }
            throw $exception;
        }

        return back()->with('success', $data['type'] === 'payment' ? 'Setoran reseller berhasil dicatat.' : 'Pengembalian dana reseller berhasil dicatat.')
            ->with('saved_payment_id', $payment->id);
    }

    private function paymentDue(ResellerAgreement $agreement, CarbonImmutable $today, bool $hasOutstanding): ?CarbonImmutable
    {
        $type = $agreement->payment_schedule_type;
        if ($type === 'none') return null;
        $storedSchedule = $agreement->payment_dates ?? [];
        $paymentStartDate = isset($storedSchedule['_start_date']) ? $storedSchedule['_start_date'] : $agreement->pickup_date;
        if ($type === 'immediate') return CarbonImmutable::parse($paymentStartDate, 'Asia/Jakarta');

        $start = CarbonImmutable::parse($paymentStartDate, 'Asia/Jakarta');
        $end = $start->addMonthNoOverflow();
        $dates = [];
        if ($type === 'dates') {
            $customDates = isset($storedSchedule['_dates']) ? $storedSchedule['_dates'] : $storedSchedule;
            $dates = array_map(fn ($date) => CarbonImmutable::parse($date, 'Asia/Jakarta'), $customDates);
        } elseif ($type === 'daily') {
            for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) $dates[] = $date;
        } elseif ($type === 'weekdays') {
            $days = $agreement->payment_days ?? [];
            for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
                if (in_array($date->dayOfWeekIso, $days, true)) $dates[] = $date;
            }
        } elseif ($type === 'monthly') {
            $dates[] = $start->addMonthNoOverflow();
        }

        $dates = collect($dates)->filter(fn ($date) => $date->greaterThanOrEqualTo($start))->sort()->values();
        if ($hasOutstanding) {
            $lastDue = $dates->filter(fn ($date) => $date->lessThanOrEqualTo($today))->last();
            if ($lastDue) return $lastDue;
        }

        return $dates->first(fn ($date) => $date->greaterThanOrEqualTo($today));
    }
}
