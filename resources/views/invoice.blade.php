<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} {{ $document->number }}</title>
    <style>
        :root {
            --blue: #182f66;
            --ink: #192a48;
            --gold: #946821;
            --gold-line: #c49647;
            --cream: #fff7e6;
            --stripe: #f0f4fa;
            --line: #d7deea;
        }

        * { box-sizing: border-box; }
        body { margin: 0; background: #edf1f7; color: var(--ink); font: 14px/1.45 Arial, sans-serif; }
        .toolbar { max-width: 210mm; margin: 24px auto 12px; display: flex; justify-content: flex-end; }
        .toolbar button { padding: 10px 16px; border: 0; border-radius: 6px; background: var(--blue); color: white; font: inherit; cursor: pointer; }
        .toolbar button:focus-visible { outline: 2px solid var(--blue); outline-offset: 3px; }
        .sheet { max-width: 210mm; margin: 0 auto 32px; padding: 12mm; background: white; box-shadow: 0 10px 30px #172d5720; }
        .invoice-header { display: grid; grid-template-columns: 1fr 1.5fr 1fr; align-items: start; gap: 12px; padding-bottom: 18px; border-bottom: 2px solid var(--gold-line); }
        .logo { display: block; width: 29mm; max-width: 100%; height: auto; }
        .brand { text-align: center; padding-top: 5px; }
        .brand strong { display: block; color: var(--gold); font-size: 19px; }
        .document-heading { text-align: right; }
        .document-heading h1 { margin: 0 0 10px; color: var(--blue); font-size: 25px; line-height: 1.1; text-transform: uppercase; }
        .status { display: inline-block; padding: 5px 8px; background: var(--cream); color: #754f14; font-size: 11px; font-weight: bold; }
        .details { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 22px 0; }
        h2 { margin: 0 0 6px; color: var(--blue); font-size: 12px; text-transform: uppercase; }
        dl { margin: 0; }
        .detail-row { display: grid; grid-template-columns: minmax(80px, .7fr) minmax(0, 1.3fr); }
        .detail-row dt, .detail-row dd { margin: 0; padding: 5px 8px; font-size: 12px; }
        .detail-row dt { padding-left: 0; font-weight: bold; }
        .detail-row dd { background: var(--cream); overflow-wrap: anywhere; }
        .customer-address { white-space: pre-line; }
        .table-wrap { overflow-x: auto; }
        .items { width: 100%; border-collapse: collapse; font-size: 12px; }
        .items th { background: var(--blue); color: white; text-align: left; white-space: nowrap; }
        .items th, .items td { padding: 7px 6px; }
        .items tbody tr:nth-child(odd) { background: var(--stripe); }
        .items .numeric, .items .currency { text-align: right; white-space: nowrap; }
        .sku { overflow-wrap: anywhere; }
        .invoice-bottom { display: grid; grid-template-columns: 1.35fr 1fr; gap: 20px; margin-top: 24px; }
        .notes { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
        .payment-note { margin: 10px 0 0; color: #4c5d77; font-size: 12px; }
        .payment-options { margin: 14px 0 0; padding: 0; border: 0; font-size: 12px; }
        .payment-options:has([name="payment-method"]:checked:not([value="transfer"])) .bank-info,
        .payment-options:has([name="payment-method"]:checked:not([value])) .payment-note,
        .payment-options:has([name="payment-status"]:first-child:checked[value="paid"]) .payment-note { display: none; }
        .payment-options legend { padding: 0; margin-bottom: 5px; color: var(--blue); font-weight: bold; }
        .payment-options fieldset { margin: 8px 0 0; padding: 0; border: 0; }
        .payment-options label { display: inline-flex; align-items: center; gap: 4px; margin-right: 8px; white-space: nowrap; cursor: pointer; }
        .payment-options input { appearance: none; width: 10px; height: 10px; margin: 0; border: 1px solid var(--blue); }
        .payment-options input:checked { background: var(--blue); box-shadow: inset 0 0 0 1px white; }
        .payment-options input:focus-visible { outline: 2px solid var(--blue); outline-offset: 2px; }
        .totals .detail-row { grid-template-columns: 1fr auto; }
        .totals .detail-row dt, .totals .detail-row dd { padding: 7px 9px; }
        .totals .detail-row dd { text-align: right; white-space: nowrap; }
        .totals .grand-total dt, .totals .grand-total dd { background: var(--blue); color: white; font-size: 14px; font-weight: bold; }
        .cashier-totals dd { min-width: 90px; }
        .totals .balance-due { margin-top: 8px; }
        .totals .balance-due dt, .totals .balance-due dd { background: #fff0ce; color: #754f14; font-weight: bold; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 24px; text-align: center; }
        .signatures p { max-width: 180px; margin: 32px auto 0; padding-top: 5px; border-top: 1px solid var(--line); font-size: 12px; }
        .tagline { margin: 20px 0 0; color: var(--gold); text-align: center; font-size: 12px; font-weight: bold; }
        .invoice-footer { margin-top: 20px; padding-top: 6px; border-top: 1px solid var(--gold-line); }
        .footer-contacts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 4px 16px; margin: 0; padding: 0; list-style: none; font-size: 11px; }
        .footer-contacts li { display: flex; align-items: center; gap: 6px; overflow-wrap: anywhere; }
        .footer-contacts img { flex: none; }
        .invoice-footer .tagline { margin-top: 8px; color: var(--blue); font-style: italic; }

        @media screen and (max-width: 640px) {
            .toolbar { margin: 12px 16px; }
            .sheet { padding: 18px; }
            .invoice-header { grid-template-columns: 60px 1fr; align-items: center; }
            .brand { text-align: left; }
            .document-heading { grid-column: 1 / -1; text-align: left; }
            .details, .invoice-bottom { grid-template-columns: 1fr; gap: 14px; }
            .footer-contacts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @page { size: A4 portrait; margin: 12mm; }

        @media print {
            html, body { background: white; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .toolbar { display: none; }
            .sheet { max-width: none; margin: 0; padding: 0; box-shadow: none; }
            .table-wrap { overflow: visible; }
            .items thead { display: table-header-group; }
            .invoice-header, .details, .items tr, .invoice-bottom, .signatures, .invoice-footer { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
    <main class="sheet">
        <header class="invoice-header">
            <img class="logo" src="{{ asset('images/logo-pertiwi.png') }}" alt="Logo Pertiwi Fashion" width="1484" height="1060">
            <div class="brand"><strong>PERTIWI FASHION</strong></div>
            <div class="document-heading">
                <h1>{{ $isDraft ? $title : 'Invoice' }}</h1>
                @if($document->cancelled_at)
                    <div class="status">Dibatalkan</div>
                @elseif(!$isDraft && !$isCashierInvoice)
                    <div class="status">Pembayaran belum dicatat</div>
                @endif
            </div>
        </header>

        <div class="details">
            <section>
                @unless($isCashierInvoice)
                    <h2>Ditagihkan kepada</h2>
                @endunless
                <dl>
                    <div class="detail-row"><dt>Pelanggan</dt><dd>{{ $document->member?->name ?? $document->customer ?? 'Pelanggan umum' }}</dd></div>
                    <div class="detail-row"><dt>WhatsApp</dt><dd>{{ $document->customer_phone ?: ($document->member?->phone ?: '—') }}</dd></div>
                    <div class="detail-row"><dt>Alamat</dt><dd class="customer-address">{{ $document->customer_address ?: ($document->member?->address ?: '—') }}</dd></div>
                    @if($document->channel)
                        <div class="detail-row"><dt>Kanal</dt><dd>{{ ['offline' => 'Offline', 'whatsapp' => 'WhatsApp', 'instagram' => 'Instagram', 'tiktok' => 'TikTok Shop', 'shopee' => 'Shopee'][$document->channel] ?? $document->channel }}</dd></div>
                    @endif
                    @if($customerTier)
                        <div class="detail-row"><dt>Kategori</dt><dd>{{ $customerTier }}</dd></div>
                    @endif
                </dl>
            </section>
            <section>
                @unless($isCashierInvoice)
                    <h2>Rincian dokumen</h2>
                @endunless
                <dl>
                    <div class="detail-row"><dt>Nomor</dt><dd>{{ $document->number }}</dd></div>
                    <div class="detail-row"><dt>Tanggal</dt><dd>{{ \Carbon\CarbonImmutable::parse($document->occurred_at)->locale('id')->translatedFormat('d M Y') }}</dd></div>
                </dl>
            </section>
        </div>

        @unless($document->cancelled_at)
        <div class="table-wrap">
            <table class="items" aria-label="Rincian barang">
                <thead>
                    <tr>
                        <th scope="col">No.</th><th scope="col">Produk</th><th scope="col">Motif / warna</th><th scope="col">Ukuran</th>
                        <th scope="col">SKU</th><th scope="col" class="numeric">Qty</th>
                        <th scope="col" class="currency">Harga satuan</th><th scope="col" class="currency">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($document->items as $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $item->product->category }}</td>
                            <td>{{ $item->product->name }}<br>{{ $item->product->color }}</td>
                            <td>{{ $item->product->size }}</td>
                            <td class="sku">{{ $item->product->sku }}</td>
                            <td class="numeric">{{ number_format($item->quantity, 0, ',', '.') }}</td>
                            <td class="currency">Rp{{ number_format($item->unit_price, 0, ',', '.') }}</td>
                            <td class="currency">Rp{{ number_format($item->quantity * $item->unit_price, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @php
            $subtotal = $document->items->sum(fn ($item) => $item->quantity * $item->unit_price);
            $formatRupiah = fn ($amount) => 'Rp'.number_format($amount, 0, ',', '.');
        @endphp
        <div class="invoice-bottom">
            <section>
                <h2>{{ $isDraft ? 'Catatan dokumen' : 'Informasi pembayaran' }}</h2>
                @if($document->notes)
                    <p class="notes">{{ $document->notes }}</p>
                @endif
                @if($isCashierInvoice)
                    <div class="payment-options">
                        <fieldset>
                            <legend>Pembayaran</legend>
                            <label><input type="radio" name="payment-method" @checked($document->payment_method === 'cash')> Tunai</label>
                            <label><input type="radio" name="payment-method" value="transfer" @checked(in_array($document->payment_method, [null, 'transfer', 'unpaid']))> Transfer</label>
                            <label><input type="radio" name="payment-method" @checked($document->payment_method === 'other')> Lainnya</label>
                        </fieldset>
                        <fieldset>
                            <legend>Status</legend>
                            <label><input type="radio" name="payment-status" value="paid" @checked(in_array($document->payment_method, ['cash','transfer','other']))> Lunas</label>
                            <label><input type="radio" name="payment-status" @checked($document->payment_method === 'unpaid')> Belum lunas</label>
                        </fieldset>
                        <div class="bank-info">
                            <p>Silakan transfer ke :</p>
                            <strong>
                                <img src="{{ asset('images/invoice/mandiri.png') }}" alt="Bank Mandiri" width="82" height="24" style="vertical-align: baseline">
                                : 134-00-0002575-8<br>
                                Maya Priyadi
                            </strong>
                        </div>
                    </div>
                @else
                    <p class="payment-note">
                        @if($isDraft)
                            Dokumen ini tidak mengurangi stok atau mencatat penjualan.
                        @else
                            Invoice ini adalah rincian penjualan. Konfirmasi pembayaran dapat disampaikan kepada admin.
                        @endif
                    </p>
                @endif
            </section>
            <dl @class(['totals', 'cashier-totals' => $isCashierInvoice])>
                <div class="detail-row">
                    <dt>Total barang:</dt><dd>{{ number_format($document->items->sum('quantity'), 0, ',', '.') }} pcs</dd>
                </div>
                @if($isCashierInvoice)
                    <div class="detail-row"><dt>Subtotal</dt><dd>{{ $formatRupiah($subtotal) }}</dd></div>
                    <div class="detail-row"><dt>Diskon</dt><dd>Rp0</dd></div>
                    <div class="detail-row"><dt>Ongkir</dt><dd>Rp0</dd></div>
                @endif
                <div class="detail-row grand-total">
                    <dt>Total</dt><dd>{{ $formatRupiah($subtotal) }}</dd>
                </div>
                @if($isCashierInvoice)
                    @php($settled = in_array($document->payment_method, ['cash', 'transfer', 'other']))
                    <div class="detail-row"><dt>Jumlah dibayar</dt><dd>{{ $formatRupiah($settled ? $subtotal : 0) }}</dd></div>
                    <div class="detail-row balance-due"><dt>Sisa tagihan</dt><dd>{{ $formatRupiah($settled ? 0 : $subtotal) }}</dd></div>
                @endif
            </dl>
        </div>

        <div class="signatures">
            <section><h2>Diterbitkan oleh</h2><p>Pertiwi Fashion</p></section>
            <section><h2>Penerima</h2><p>{{ $document->member?->name ?? $document->customer ?? 'Nama / tanda tangan' }}</p></section>
        </div>
        @endunless
        @if($isCashierInvoice)
            <footer class="invoice-footer">
                <ul class="footer-contacts">
                    <li><img src="{{ asset('images/invoice/instagram.svg') }}" alt="Instagram" width="14" height="14"> <span>@pertiwifashion8</span></li>
                    <li><img src="{{ asset('images/invoice/tiktok.svg') }}" alt="TikTok" width="14" height="14"> <span>@pertiwifashion8</span></li>
                    <li><img src="{{ asset('images/invoice/facebook.svg') }}" alt="Facebook" width="14" height="14"> <span>pertiwifashion</span></li>
                    <li><img src="{{ asset('images/invoice/globe2.svg') }}" alt="Situs web" width="14" height="14"> <span>pertiwifashion.com</span></li>
                    <li><img src="{{ asset('images/invoice/shopee.svg') }}" alt="Shopee" width="14" height="14"> <span>pertiwi fashion-crb6</span></li>
                    <li><img src="{{ asset('images/invoice/whatsapp.svg') }}" alt="WhatsApp" width="14" height="14"> <span>08211018885</span></li>
                </ul>
                <p class="tagline">Terima kasih, cantik! Semoga nyaman dipakai setiap hari.</p>
            </footer>
        @else
            <p class="tagline">Cantik dan nyaman setiap hari</p>
        @endif
    </main>
</body>
</html>
