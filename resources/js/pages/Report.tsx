import {useTablePages} from '../components/TablePagination';
import {catalogSizes} from '../catalog';
import {Link, useForm, usePage} from '@inertiajs/react';
import type {ReactNode} from 'react';
import Layout, {Empty, Errors} from '../components/Layout';
import {labels, money} from '../types';

type Dates = {from: string; to: string};
type Quantity = string | number;
type Sales = {gross: Quantity; returns_value: Quantity; sold: Quantity; returned: Quantity};
type Channel = Sales & {channel: string | null};
type Size = Sales & {size: string};
type Product = Size & {id: number; sku: string; name: string; category: string; color: string};
type Reseller = Sales & {id: number; name: string; unsold_returned: Quantity};
type Row = Sales & {key: string | number; label: string; detail?: string; unsold_returned?: Quantity};
type Shift='all'|'pagi'|'sore';
type ReportSection='movement'|'returns'|'shifts'|'sales'|'members'|'stock';
type Transaction={key:string;date:string;time:string;number:string;type:string;party:string;items:string;quantity:number;amount:number;cashier:string;shift:string;notes:string|null;kind:string;cancelled:boolean;stock_delta?:number|null;condition?:string|null};
type ShiftRow={key:string;cashier:string;shift:string;transactions:number;sales_value:number;reseller_payments:number};
type ResellerReportRow=Reseller&{paid_period:Quantity;refunded_period:Quantity;billed:Quantity;paid_total:Quantity;refunded_total:Quantity;amount_due:Quantity;issued_quantity:Quantity;remaining_quantity:Quantity;returned_total:Quantity};
type PerformanceLevel='high'|'medium'|'low';
type RankedProduct=Product&{performance:PerformanceLevel};

const periods = {day: 'Harian', week: 'Mingguan', month: 'Bulanan', year: 'Tahunan', custom: 'Rentang khusus'};
type Period = keyof typeof periods;
const noSales = {gross: 0, returns_value: 0, sold: 0, returned: 0};
const channelNames: Record<string, string> = {
    offline: 'Offline / toko', whatsapp: 'WhatsApp Admin', tiktok: 'TikTok Shop',
    shopee: 'Shopee', instagram: 'Instagram', member: 'Reseller',
};
const number = new Intl.NumberFormat('id-ID');
const pieces = (value: Quantity) => `${number.format(Number(value))} pcs`;
const date = (value: string) => value.split('-').reverse().join('/');
const sum = <T,>(rows: T[], value: (row: T) => Quantity) =>
    rows.reduce((total, row) => total + Number(value(row)), 0);
const net = (row: Sales) => Number(row.gross) - Number(row.returns_value);
function printReportGroup(group: string) {
    const clearGroup = () => { delete document.body.dataset.reportPrintGroup; };
    document.body.dataset.reportPrintGroup = group;
    window.addEventListener('afterprint', clearGroup, {once: true});
    window.print();
}

export default function Report({period, shift, section, date: referenceDate, dates, channels, sizes, products, resellerCount, resellers, stock, transactions, shiftSummary, resellerReport, resellerTotals}: {
    period: Period;
    shift: Shift;
    section: ReportSection;
    date: string;
    dates: Dates;
    channels: Channel[];
    sizes: Size[];
    products: Product[];
    resellerCount: number;
    resellers: Reseller[];
    stock: Record<string, Quantity>;
    transactions: Transaction[];
    shiftSummary: ShiftRow[];
    resellerReport: ResellerReportRow[];
    resellerTotals: {paid_period: Quantity;refunded_period: Quantity;billed: Quantity;amount_due: Quantity;returned_period: Quantity;unsold_returned: Quantity};
}) {
    const filter = useForm({period, shift, date: referenceDate, ...dates});
    const {errors} = usePage().props;
    const channelRows = [...new Set([...Object.keys(channelNames), ...channels.map(row => row.channel ?? '')])]
        .map(key => ({
            ...(channels.find(row => (row.channel ?? '') === key) ?? noSales),
            key, label: channelNames[key] ?? labels[key] ?? (key || 'Tanpa kanal'),
        }));
    const sizeRows = [...new Set([...catalogSizes, ...sizes.map(row => row.size)])].map(size => ({
        ...(sizes.find(row => row.size === size) ?? noSales), key: size, label: size, size,
    }));
    const topProductSales = Math.max(0, ...products.map(row => Number(row.sold)));
    const rankedProducts: RankedProduct[] = products.map(row => {
        const sold = Number(row.sold);
        const performance: PerformanceLevel = topProductSales === 0 || sold < topProductSales / 3
            ? 'low'
            : sold < topProductSales * 2 / 3 ? 'medium' : 'high';
        return {...row, performance};
    }).sort((a, b) => Number(b.sold) - Number(a.sold) || a.sku.localeCompare(b.sku));
    const performanceCounts = {
        high: rankedProducts.filter(row => row.performance === 'high').length,
        medium: rankedProducts.filter(row => row.performance === 'medium').length,
        low: rankedProducts.filter(row => row.performance === 'low').length,
    };
    const rankedSizes = [...sizeRows].filter(row => Number(row.sold) > 0)
        .sort((a, b) => Number(b.sold) - Number(a.sold) || a.label.localeCompare(b.label));
    const returnRows = transactions.filter(row => row.kind === 'return');
    const warehouse = Number(stock.warehouse ?? 0);
    const consignment = Number(stock.consignment ?? 0);

    return (
        <Layout title="Report" subtitle="Laporan penjualan, retur, dan persediaan Pertiwi Fashion.">
            <div className="report-content" key={[section,period,shift,dates.from,dates.to].join()}>
                {section !== 'stock' && <section className="panel mb-4 report-controls report-filters">
                    <Errors errors={errors}/>
                    <form className="row g-3 align-items-end" onSubmit={event => {
                        event.preventDefault();
                        filter.get(`/report?section=${section}`, {replace: true});
                    }}>
                        <div className="col-12">
                            <div className="report-period-shortcuts" role="group" aria-label="Periode laporan">
                                {Object.entries(periods).map(([value, label]) =>
                                    <button key={value} type="button" aria-pressed={filter.data.period === value}
                                        className={`report-period-shortcut ${filter.data.period === value ? 'active' : ''}`}
                                        onClick={() => filter.setData('period', value as Period)}>{label}</button>
                                )}
                            </div>
                        </div>
                        <label className="form-label col-sm-6 col-lg-3 mb-0">Shift
                            <select className="form-select mt-1" value={filter.data.shift} onChange={event=>filter.setData('shift',event.target.value as Shift)}>
                                <option value="all">Semua shift / operasional</option><option value="pagi">Shift Pagi</option><option value="sore">Shift Sore</option>
                            </select>
                        </label>
                        {filter.data.period === 'custom' ? <>
                            <label className="form-label col-sm-6 col-lg-3 mb-0">Tanggal awal
                                <input type="date" className="form-control mt-1" required value={filter.data.from}
                                    onChange={event => filter.setData('from', event.target.value)}/>
                            </label>
                            <label className="form-label col-sm-6 col-lg-3 mb-0">Tanggal akhir
                                <input type="date" className="form-control mt-1" required min={filter.data.from} value={filter.data.to}
                                    onChange={event => filter.setData('to', event.target.value)}/>
                            </label>
                        </> : <label className="form-label col-sm-6 col-lg-3 mb-0">Tanggal acuan
                            <input type="date" className="form-control mt-1" required value={filter.data.date}
                                onChange={event => filter.setData('date', event.target.value)}/>
                        </label>}
                        <div className="col-sm-auto">
                            <button className="btn btn-primary" disabled={filter.processing}>Tampilkan laporan</button>
                        </div>
                    </form>
                </section>}

                {section==='movement'&&<PrintGroup group="movement" title="Produk masuk & keluar" dates={dates} period={period} shift={shift}>
                    <MovementReport rows={transactions}/>
                </PrintGroup>}

                {section==='returns'&&<PrintGroup group="returns" title="Retur & pengembalian" dates={dates} period={period} shift={shift}>
                    <Metrics values={[
                        ['Retur penjualan', pieces(sum(returnRows.filter(row => !row.cancelled && row.type === 'sale_return'), row => row.quantity))],
                        ['Pengembalian reseller', pieces(sum(returnRows.filter(row => !row.cancelled && row.type === 'consignment_return'), row => row.quantity))],
                    ]}/>
                    <TransactionTable title="Rincian retur penjualan dan pengembalian reseller" rows={returnRows}/>
                </PrintGroup>}

                {section==='shifts'&&<PrintGroup group="shifts" title="Aktivitas per shift" dates={dates} period={period} shift={shift}>
                    <ShiftTable rows={shiftSummary}/>
                    <TransactionTable title="Rincian transaksi per kasir dan shift" rows={transactions}/>
                </PrintGroup>}

                {section==='sales'&&<PrintGroup group="sales" title="Performa produk & penjualan" dates={dates} period={period} shift={shift}>
                    <Metrics values={[
                        ['Penjualan kotor', money(sum(channels, row => row.gross))],
                        ['Nilai retur penjualan', money(sum(channels, row => row.returns_value))],
                        ['Omzet bersih', money(sum(channels, net))],
                        ['Barang terjual', pieces(sum(channels, row => row.sold))],
                    ]}/>
                    <PerformanceSection products={rankedProducts} counts={performanceCounts}/>
                    <SizeRanking rows={rankedSizes}/>
                    <SalesTable title="Penjualan per ukuran" label="Ukuran" rows={sizeRows}/>
                    <SalesTable title="Penjualan per kanal" label="Kanal" rows={channelRows}/>
                </PrintGroup>}

                {section==='members'&&<PrintGroup group="members" title="Member & reseller" dates={dates} period={period} shift={shift}>
                    <Metrics values={[
                        ['Total member / reseller terdaftar', number.format(resellerCount)],
                        ['Penjualan periode ini', money(sum(resellers, row => row.gross))],
                        ['Setoran terbayar periode ini', money(resellerTotals.paid_period)],
                        ['Tagihan berjalan', money(resellerTotals.billed)],
                        ['Sisa tagihan saat ini', money(resellerTotals.amount_due)],
                        ['Retur barang periode ini', pieces(resellerTotals.returned_period)],
                        ['Barang tidak / kurang laku kembali', pieces(resellerTotals.unsold_returned)],
                    ]}/>
                    <MemberResellerTable rows={resellerReport}/>
                    <p className="report-evaluation-note"><i className="bi bi-info-circle me-2"/>Tagihan berjalan dan sisa tagihan adalah saldo terkini; penjualan, setoran, dan retur mengikuti periode laporan.</p>
                </PrintGroup>}

                {section==='stock'&&<PrintGroup group="stock" title="Stok saat ini" dates={dates} period={period} shift={shift}><section className="panel">
                    <div className="panel-heading">
                        <div><h2>Persediaan per lokasi</h2><p className="small text-muted mb-0 mt-1">Saldo terbaru, terlepas dari periode penjualan.</p></div>
                        <Link href="/stok" className="btn btn-sm btn-outline-primary report-controls">Lihat persediaan</Link>
                    </div>
                    <Metrics values={[
                        ['Gudang', pieces(warehouse)],
                        ['Titipan reseller', pieces(consignment)],
                        ['Karantina', pieces(stock.quarantine ?? 0)],
                        ['Total layak jual', pieces(warehouse + consignment)],
                    ]}/>
                </section></PrintGroup>}
            </div>
        </Layout>
    );
}

function PrintGroup({group, title, dates, period, shift, children}: {group:string;title:string;dates:Dates;period:Period;shift:Shift;children:ReactNode}) {
    return <section className="report-print-group mb-4" data-report-group={group}>
        <header className="report-group-heading">
            <div className="report-print-brand d-none d-print-flex"><img className="report-print-logo" src="/images/logo-pertiwi.png" alt="Logo Pertiwi Fashion" width={1484} height={1060}/><span><strong>PERTIWI FASHION</strong><small>REKAP OPERASIONAL TOKO</small></span></div>
            <div className="report-group-title"><h2>{title}</h2><p>{group === 'stock' ? 'Saldo terkini di seluruh lokasi' : <>{periods[period]} · {date(dates.from)} – {date(dates.to)} · {shift==='all'?'Semua shift':shift==='pagi'?'Shift Pagi':'Shift Sore'} · WIB</>}</p></div>
            <button type="button" className="btn btn-sm btn-outline-primary report-controls report-group-print-button" onClick={() => printReportGroup(group)}><i className="bi bi-printer me-2"/>Cetak / PDF</button>
        </header>
        {children}
    </section>;
}

const transactionNames:Record<string,string>={receipt:'Barang masuk',consignment:'Barang keluar ke reseller',retail_sale:'Penjualan umum',buyout_sale:'Penjualan member',consignment_sale:'Penjualan titipan',sale_return:'Retur penjualan',consignment_return:'Pengembalian reseller',stock_adjustment:'Koreksi stok',quotation:'Penawaran',purchase_order:'Purchase Order',reseller_payment:'Setoran reseller',reseller_refund:'Refund reseller'};

function MovementReport({rows}:{rows:Transaction[]}) {
    const incoming=rows.filter(row=>['receipt','sale_return','consignment_return'].includes(row.type)||(row.type==='stock_adjustment'&&Number(row.stock_delta)>0));
    const outgoing=rows.filter(row=>['consignment','retail_sale','buyout_sale','consignment_sale'].includes(row.type)||(row.type==='stock_adjustment'&&Number(row.stock_delta)<0));
    const quantity = (row: Transaction) => row.cancelled ? 0 : row.type === 'stock_adjustment' ? Math.abs(Number(row.stock_delta)) : row.quantity;
    return <>
        <Metrics values={[
            ['Barang masuk', pieces(sum(incoming, quantity))],
            ['Barang keluar', pieces(sum(outgoing, quantity))],
            ['Dokumen masuk', number.format(incoming.length)],
            ['Dokumen keluar', number.format(outgoing.length)],
        ]}/>
        <div className="movement-report-grid"><MovementTable title="Barang masuk" direction="Masuk" rows={incoming}/><MovementTable title="Barang keluar" direction="Keluar" rows={outgoing}/></div></>;
}

function MovementTable({title,direction,rows}:{title:string;direction:string;rows:Transaction[]}) {
    const pages = useTablePages(rows, title);
    return <section className="panel mb-4"><div className="panel-heading"><h2>{title} <span className="count">{rows.length}</span></h2></div>{rows.length===0?<Empty text={`Tidak ada pergerakan barang ${direction.toLowerCase()} pada periode ini.`}/>:<div className="table-responsive"><table className="table"><thead><tr><th>Tanggal / bukti</th><th>Produk / SKU</th><th>Jenis</th><th className="text-end">Jumlah</th><th>Member / pelanggan</th><th>Keterangan</th><th>Petugas</th></tr></thead><tbody>{rows.map((row, index) => <tr className={pages.rowClass(index)} key={row.key}><td>{date(row.date)}<small className="d-block text-muted">{row.number} · {row.time}</small></td><td>{row.items||'—'}</td><td>{transactionNames[row.type]??row.type}{row.cancelled&&<small className="d-block text-danger">Dibatalkan</small>}</td><td className="text-end text-nowrap">{row.type==='stock_adjustment'?`${Number(row.stock_delta)>0?'+':'−'}${pieces(Math.abs(Number(row.stock_delta??0)))}`:pieces(row.quantity)}</td><td>{row.party}</td><td>{row.notes||'—'}</td><td>{row.cashier}</td></tr>)}</tbody></table></div>}
        {pages.controls}</section>;
}

function MemberResellerTable({rows}:{rows:ResellerReportRow[]}) {
    const pages = useTablePages(rows, 'Setoran dan tagihan');
    return <section className="panel mb-4"><div className="panel-heading"><h2>Rincian penjualan, setoran, dan tagihan</h2></div>{rows.length===0?<Empty text="Belum ada aktivitas penjualan atau titipan reseller pada periode ini."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Member / reseller</th><th className="text-end">Qty terjual</th><th className="text-end">Penjualan periode</th><th className="text-end">Setoran periode</th><th className="text-end">Tagihan berjalan</th><th className="text-end">Terbayar total</th><th className="text-end">Sisa tagihan</th><th className="text-end">Barang retur total</th><th className="text-end">Sisa titipan</th></tr></thead><tbody>{rows.map((row, index) => <tr className={pages.rowClass(index)} key={row.id}><th>{row.name}<small className="d-block fw-normal text-muted">{pieces(row.sold)} terjual · {pieces(row.unsold_returned)} tidak/kurang laku kembali pada periode</small></th><td className="text-end">{pieces(row.sold)}</td><td className="text-end text-nowrap">{money(net(row))}</td><td className="text-end text-nowrap">{money(Number(row.paid_period)-Number(row.refunded_period))}</td><td className="text-end text-nowrap">{money(row.billed)}</td><td className="text-end text-nowrap">{money(Number(row.paid_total)-Number(row.refunded_total))}</td><td className="text-end text-nowrap fw-semibold">{money(row.amount_due)}</td><td className="text-end">{pieces(row.returned_total)}</td><td className="text-end">{pieces(row.remaining_quantity)}</td></tr>)}</tbody></table></div>}
        {pages.controls}</section>;
}

function ShiftTable({rows}:{rows:ShiftRow[]}){
    const pages = useTablePages(rows, 'Rekap per shift');
    return <section className="panel mb-4"><div className="panel-heading"><h2>Rekap per kasir dan shift</h2></div>{rows.length===0?<Empty text="Belum ada transaksi kasir pada periode ini."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Kasir</th><th>Shift</th><th className="text-end">Jumlah transaksi</th><th className="text-end">Nilai penjualan</th><th className="text-end">Setoran reseller bersih</th></tr></thead><tbody>{rows.map((row, index) => <tr className={pages.rowClass(index)} key={row.key}><th>{row.cashier}</th><td>{row.shift==='pagi'?'Shift Pagi':row.shift==='sore'?'Shift Sore':row.shift}</td><td className="text-end">{number.format(row.transactions)}</td><td className="text-end">{money(row.sales_value)}</td><td className="text-end">{money(row.reseller_payments)}</td></tr>)}</tbody></table></div>}
        {pages.controls}</section>;
}

function TransactionTable({rows,title='Rincian transaksi dan setoran'}:{rows:Transaction[];title?:string}){
    const pages = useTablePages(rows, title);
    return <section className="panel mb-4"><div className="panel-heading"><div><h2>{title}</h2><p className="small text-muted mb-0">Catatan transaksi dengan keterangan pada periode terpilih.</p></div></div>{rows.length===0?<Empty text="Belum ada transaksi pada periode ini."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Tanggal / waktu</th><th>Kasir / shift</th><th>Jenis / nomor</th><th>Member / pelanggan</th><th>Rincian / keterangan</th><th className="text-end">Qty</th><th className="text-end">Nilai</th></tr></thead><tbody>{rows.map((row, index) => <tr className={pages.rowClass(index)} key={row.key}><td>{date(row.date)}<small className="d-block text-muted">{row.time}</small></td><td>{row.cashier}<small className="d-block text-muted">{row.shift==='pagi'?'Shift Pagi':row.shift==='sore'?'Shift Sore':row.shift}</small></td><td>{transactionNames[row.type]??row.type}<small className="d-block text-muted">{row.number}{row.cancelled?' · Dibatalkan':''}</small></td><td>{row.party}</td><td>{row.items||'—'}{row.condition&&<small className="d-block text-muted">Kondisi: {row.condition==='quarantine'?'Karantina':'Layak jual'}</small>}{row.notes&&<small className="d-block text-muted">{row.notes}</small>}</td><td className="text-end">{row.quantity?pieces(row.quantity):'—'}</td><td className="text-end text-nowrap">{row.kind==='refund'||row.kind==='return'?`−${money(row.amount)}`:money(row.amount)}</td></tr>)}</tbody></table></div>}
        {pages.controls}</section>;
}

function Metrics({values}: {values: [string, string][]}) {
    return <div className="metrics">
        {values.map(([label, value]) => <div className="metric" key={label}>
            <div className="metric-top">{label}</div><strong>{value}</strong>
        </div>)}
    </div>;
}

function PerformanceSection({products, counts}: {products: RankedProduct[]; counts: Record<PerformanceLevel, number>}) {
    const pages = useTablePages(products, 'Performa produk');
    const labels: Record<PerformanceLevel, string> = {high: 'Tinggi', medium: 'Menengah', low: 'Rendah'};

    return <section className="panel mb-4 report-performance">
        <div className="panel-heading"><div><h2>Evaluasi performa produk</h2><p className="small text-muted mb-0 mt-1">Urutan berdasarkan jumlah pcs terjual pada periode terpilih.</p></div><span className="soft-badge"><i className="bi bi-graph-up-arrow me-1"/>Evaluasi manajemen</span></div>
        <div className="report-performance-counts">
            {(['high', 'medium', 'low'] as PerformanceLevel[]).map(level => <div className={`report-performance-count ${level}`} key={level}>
                <span>{labels[level]}</span><strong>{number.format(counts[level])}</strong><small>produk</small>
            </div>)}
        </div>
        {products.length === 0 ? <Empty text="Belum ada data produk pada periode ini."/> : <div className="table-responsive"><table className="table report-performance-table">
            <thead><tr><th>Urutan</th><th>Produk / SKU</th><th>Varian</th><th className="text-end">Terjual</th><th className="text-end">Retur</th><th className="text-end">Omzet bersih</th><th>Performa</th></tr></thead>
            <tbody>{products.map((product, index) => <tr className={pages.rowClass(index)} key={product.id}>
                <td className="text-muted">{index + 1}</td>
                <th>{product.name}<small className="d-block fw-normal text-muted">{product.sku} · {product.category}</small></th>
                <td>{product.color} · {product.size}</td>
                <td className="text-end fw-semibold">{pieces(product.sold)}</td>
                <td className="text-end">{pieces(product.returned)}</td>
                <td className="text-end text-nowrap">{money(net(product))}</td>
                <td><span className={`performance-badge ${product.performance}`}>{labels[product.performance]}</span></td>
            </tr>)}</tbody>
        </table></div>}
        {pages.controls}
        <p className="report-evaluation-note"><i className="bi bi-info-circle me-2"/>Tinggi: minimal ⅔ dari penjualan produk teratas. Menengah: minimal ⅓. Rendah: di bawah ⅓, termasuk produk yang belum terjual.</p>
    </section>;
}

function SizeRanking({rows}: {rows: Size[]}) {
    const maxSold = Math.max(1, ...rows.map(row => Number(row.sold)));

    return <section className="panel mb-4 report-size-ranking">
        <div className="panel-heading"><div><h2>Ukuran paling banyak terjual</h2><p className="small text-muted mb-0 mt-1">Peringkat berdasarkan pcs terjual.</p></div></div>
        {rows.length === 0 ? <Empty text="Belum ada penjualan ukuran pada periode ini."/> : <div className="report-size-list">
            {rows.map((row, index) => <div className="report-size-row" key={row.size}>
                <span className={`report-size-rank ${index === 0 ? 'top' : ''}`}>{index + 1}</span>
                <strong>{row.size}</strong>
                <span className="report-size-bar"><i style={{width: `${Number(row.sold) / maxSold * 100}%`}}/></span>
                <span className="report-size-value">{pieces(row.sold)}</span>
            </div>)}
        </div>}
    </section>;
}

function SalesTable({title, label, rows, reseller = false}: {title?: string; label: string; rows: Row[]; reseller?: boolean}) {
    const pages = useTablePages(rows, title ?? label);
    const table = <>{rows.length === 0 ? <Empty text="Belum ada penjualan atau retur pada periode ini."/> :
        <div className="table-responsive"><table className="table">
            <thead><tr>
                <th scope="col">{label}</th>
                {['Terjual', 'Retur penjualan', ...(reseller ? ['Titipan kembali'] : []), 'Penjualan kotor', 'Nilai retur', 'Omzet bersih'].map(column =>
                    <th className="text-end" scope="col" key={column}>{column}</th>)}
            </tr></thead>
            <tbody>{rows.map((row, index) => <tr className={pages.rowClass(index)} key={row.key}>
                <th scope="row">{row.label}{row.detail && <small className="d-block fw-normal text-muted">{row.detail}</small>}</th>
                <td className="text-end text-nowrap">{pieces(row.sold)}</td>
                <td className="text-end text-nowrap">{pieces(row.returned)}</td>
                {reseller && <td className="text-end text-nowrap">{pieces(row.unsold_returned ?? 0)}</td>}
                <td className="text-end text-nowrap">{money(row.gross)}</td>
                <td className="text-end text-nowrap">{money(row.returns_value)}</td>
                <td className="text-end text-nowrap fw-semibold">{money(net(row))}</td>
            </tr>)}</tbody>
        </table></div>}{pages.controls}</>;

    return title ? <section className="panel mb-4">
        <div className="panel-heading"><h2>{title}</h2></div>{table}
    </section> : table;
}
