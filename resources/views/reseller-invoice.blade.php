<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice Pengambilan Reseller {{ $document->number }}</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#edf1f7;color:#1b2d4b;font:14px/1.45 Arial,sans-serif}.toolbar{max-width:210mm;margin:18px auto 10px;text-align:right}.toolbar button{padding:9px 15px;border:0;border-radius:5px;background:#1b376f;color:white;font:inherit;cursor:pointer}.sheet{max-width:210mm;min-height:270mm;margin:0 auto 24px;padding:14mm;background:#fff}.header{display:grid;grid-template-columns:28mm 1fr 1fr;gap:12px;align-items:center;border-bottom:2px solid #bd9142;padding-bottom:14px}.logo{width:27mm}.brand{text-align:center}.brand strong{display:block;color:#956c22;font-size:19px}.heading{text-align:right}.heading h1{margin:0;color:#1b376f;font-size:22px}.heading small{display:block;margin-top:5px}.details{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin:20px 0}.details h2{font-size:12px;color:#1b376f;text-transform:uppercase}.details p{display:grid;grid-template-columns:132px minmax(0,1fr);column-gap:10px;align-items:start;margin:5px 0}.details b{min-width:0}.items{width:100%;border-collapse:collapse;font-size:12px}.items th{background:#1b376f;color:#fff;text-align:left}.items th,.items td{border:1px solid #d8dfeb;padding:7px}.right{text-align:right;white-space:nowrap}.total{text-align:right;margin-top:14px;font-weight:bold;font-size:15px}.account-summary{margin-top:14px;padding:12px;border:1px solid #d8dfeb;border-radius:5px}.account-summary p{display:flex;justify-content:space-between;gap:16px;margin:5px 0}.account-summary .balance{border-top:1px solid #d8dfeb;margin-top:8px;padding-top:10px;font-size:15px;font-weight:bold}.account-summary .status{text-align:right;color:#1b376f;font-weight:bold}.note{margin-top:20px;padding:12px;background:#f7f3e9;font-size:12px}.sign{display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:45px;text-align:center}.sign div:after{content:"";display:block;border-bottom:1px solid #9ca8b9;margin:55px 20px 4px}@media(max-width:600px){.sheet{padding:18px}.details{grid-template-columns:1fr}.details p{grid-template-columns:120px minmax(0,1fr)}.account-summary p{display:block}.account-summary p strong{float:right}}@media print{body{background:#fff}.toolbar{display:none}.sheet{max-width:none;min-height:0;margin:0;padding:0}.items tr{break-inside:avoid}}
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
    @php
        $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
        $scheduleDates = $agreement->payment_dates['_dates'] ?? $agreement->payment_dates ?? [];
        $scheduleLabel = match ($agreement->payment_schedule_type) {
            'daily' => 'Setiap hari (maksimal 1 bulan)',
            'weekdays' => 'Setiap '.collect($agreement->payment_days ?? [])->map(fn($day) => $dayNames[$day] ?? '')->filter()->join(', '),
            'dates' => 'Tanggal '.collect($scheduleDates)->join(', '),
            'monthly' => 'Lunas dalam 1 bulan',
            'immediate' => 'Lunas saat mulai setoran',
            default => 'Belum dijadwalkan',
        };
        $paymentStart = $agreement->payment_dates['_start_date'] ?? $agreement->pickup_date;
        $invoiceTotal = (float) ($document->reseller_total_due_snapshot ?? $document->items->sum(fn($item) => $item->quantity * $item->unit_price));
        $invoicePaid = (float) ($document->reseller_total_paid_snapshot ?? 0);
        $invoiceBalance = (float) ($document->reseller_balance_snapshot ?? max(0, $invoiceTotal - $invoicePaid));
        $invoiceSettled = (bool) ($document->reseller_fully_settled_snapshot ?? false);
    @endphp
    <main class="sheet">
        <header class="header"><img class="logo" src="{{ asset('images/logo-pertiwi.png') }}" alt="Pertiwi Fashion"><div class="brand"><strong>PERTIWI FASHION</strong><small>Dokumen pengambilan barang reseller</small></div><div class="heading"><h1>Invoice Pengambilan</h1><small>{{ $document->number }}</small></div></header>
        <section class="details">
            <div><h2>Reseller</h2><p><b>Nama</b><span>{{ $agreement->member->name }}</span></p><p><b>WhatsApp</b><span>{{ $agreement->member->phone ?: '—' }}</span></p><p><b>Alamat</b><span>{{ $agreement->member->address ?: '—' }}</span></p></div>
            <div><h2>Perjanjian</h2><p><b>Tanggal pengambilan</b><span>{{ \Carbon\CarbonImmutable::parse($agreement->pickup_date)->locale('id')->translatedFormat('d M Y') }}</span></p><p><b>Batas retur</b><span>{{ \Carbon\CarbonImmutable::parse($agreement->return_due_date)->locale('id')->translatedFormat('d M Y') }}</span></p><p><b>Jadwal setoran</b><span>{{ $scheduleLabel }}</span></p>@if($agreement->payment_schedule_type !== 'none')<p><b>Mulai setoran</b><span>{{ \Carbon\CarbonImmutable::parse($paymentStart)->locale('id')->translatedFormat('d M Y') }}</span></p>@endif</div>
        </section>
        <table class="items"><thead><tr><th>No.</th><th>SKU</th><th>Produk / ukuran</th><th class="right">Qty</th><th class="right">Harga reseller</th><th class="right">Total</th></tr></thead><tbody>
            @foreach($document->items as $item)<tr><td>{{ $loop->iteration }}</td><td>{{ $item->product->sku }}</td><td>{{ $item->product->name }} · {{ $item->product->size }}</td><td class="right">{{ number_format($item->quantity, 0, ',', '.') }}</td><td class="right">Rp{{ number_format($item->unit_price, 0, ',', '.') }}</td><td class="right">Rp{{ number_format($item->quantity * $item->unit_price, 0, ',', '.') }}</td></tr>@endforeach
        </tbody></table>
        <p class="total">JUMLAH: Rp{{ number_format($document->items->sum(fn($item) => $item->quantity * $item->unit_price), 0, ',', '.') }}</p>
        <section class="account-summary"><p><span>Total kewajiban pembayaran saat pengambilan</span><strong>Rp{{ number_format($invoiceTotal,0,',','.') }}</strong></p><p><span>Pembayaran diterima saat invoice diterbitkan</span><strong>Rp{{ number_format($invoicePaid,0,',','.') }}</strong></p><p class="balance"><span>Saldo terutang saat invoice diterbitkan</span><strong>Rp{{ number_format($invoiceBalance,0,',','.') }}</strong></p><p class="status">{{ $invoiceSettled?'LUNAS':'BELUM LUNAS' }}</p></section>
        <div class="note">Invoice ini mencatat nilai awal barang yang diserahterimakan dan kewajiban pembayaran saat pengambilan. Pembayaran, pengembalian produk, dan penukaran dicatat pada bukti transaksi masing-masing. Retur rijek yang diterima mengurangi kewajiban pembayaran dan tidak ditagihkan.</div>
        <div class="sign"><div>Reseller</div><div>Petugas</div></div>
    </main>
@include('reseller-pagination')
</body>
</html>
