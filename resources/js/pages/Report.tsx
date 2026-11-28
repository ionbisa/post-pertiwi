import {Link, useForm, usePage} from '@inertiajs/react';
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
type Transaction={key:string;date:string;time:string;number:string;type:string;party:string;items:string;quantity:number;amount:number;cashier:string;shift:string;notes:string|null;kind:string;cancelled:boolean};
type ShiftRow={key:string;cashier:string;shift:string;transactions:number;sales_value:number;reseller_payments:number};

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

export default function Report({period, shift, date: referenceDate, dates, channels, sizes, products, resellerCount, resellers, stock, transactions, shiftSummary}: {
    period: Period;
    shift: Shift;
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
}) {
    const filter = useForm({period, shift, date: referenceDate, ...dates});
    const {errors} = usePage().props;
    const channelRows = [...new Set([...Object.keys(channelNames), ...channels.map(row => row.channel ?? '')])]
        .map(key => ({
            ...(channels.find(row => (row.channel ?? '') === key) ?? noSales),
            key, label: channelNames[key] ?? labels[key] ?? (key || 'Tanpa kanal'),
        }));
    const sizeRows = [...new Set(['All Size', 'Big Size', ...sizes.map(row => row.size)])].map(size => ({
        ...(sizes.find(row => row.size === size) ?? noSales), key: size, label: size,
    }));
    const warehouse = Number(stock.warehouse ?? 0);
    const consignment = Number(stock.consignment ?? 0);

    return (
        <Layout title="Report" subtitle="Laporan penjualan, retur, dan persediaan Pertiwi Fashion.">
            <div className="report-content">
                <section className="panel mb-4 report-controls">
                    <div className="panel-heading"><h2>Periode laporan</h2></div>
                    <Errors errors={errors}/>
                    <form className="row g-3 align-items-end" onSubmit={event => {
                        event.preventDefault();
                        filter.get('/report', {replace: true});
                    }}>
                        <label className="form-label col-sm-6 col-lg-3 mb-0">Jenis periode
                            <select className="form-select mt-1" value={filter.data.period}
                                onChange={event => filter.setData('period', event.target.value as Period)}>
                                {Object.entries(periods).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                            </select>
                        </label>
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
                </section>

                <header className="section-heading report-heading">
                    <div>
                        <img className="report-print-logo d-none d-print-block" src="/images/logo-pertiwi.png"
                            alt="Logo Pertiwi Fashion" width={1484} height={1060}/>
                        <h2>Laporan {periods[period].toLowerCase()} · LIPAT by Pertiwi Fashion</h2>
                        <p>{date(dates.from)} – {date(dates.to)} · {shift==='all'?'Semua shift':shift==='pagi'?'Shift Pagi':'Shift Sore'} · WIB</p>
                    </div>
                    <button type="button" className="btn btn-outline-primary report-controls" disabled={filter.processing}
                        onClick={() => window.print()}>
                        <i className="bi bi-printer me-2" aria-hidden="true"/>Cetak / Simpan PDF
                    </button>
                </header>

                <Metrics values={[
                    ['Penjualan kotor', money(sum(channels, row => row.gross))],
                    ['Nilai retur penjualan', money(sum(channels, row => row.returns_value))],
                    ['Omzet bersih', money(sum(channels, net))],
                    ['Barang terjual', pieces(sum(channels, row => row.sold))],
                ]}/>

                <SalesTable title="Penjualan per kanal" label="Kanal" rows={channelRows}/>

                <section className="panel mb-4">
                    <div className="panel-heading"><h2>Rekap reseller</h2></div>
                    <Metrics values={[
                        ['Reseller terdaftar saat ini', number.format(resellerCount)],
                        ['Penjualan reseller', money(sum(resellers, row => row.gross))],
                        ['Retur penjualan reseller', pieces(sum(resellers, row => row.returned))],
                        ['Titipan belum terjual kembali', pieces(sum(resellers, row => row.unsold_returned))],
                    ]}/>
                    <p className="small text-muted">Penjualan reseller mencakup beli putus dan penjualan titipan yang sudah dibukukan.</p>
                    <SalesTable label="Reseller" rows={resellers.map(row => ({...row, key: row.id, label: row.name}))} reseller/>
                </section>

                <SalesTable title="Penjualan per ukuran" label="Ukuran" rows={sizeRows}/>
                <SalesTable title="Rekap penjualan seluruh barang" label="Produk / SKU"
                    rows={products.map(row => ({...row, key: row.id, label: row.name,
                        detail: `${row.sku} · ${row.category} · ${row.color} · ${row.size}`}))}/>

                <ShiftTable rows={shiftSummary}/>
                <TransactionTable rows={transactions}/>

                <section className="panel">
                    <div className="panel-heading">
                        <div><h2>Stok saat ini</h2><p className="small text-muted mb-0 mt-1">Saldo terbaru, terlepas dari periode penjualan.</p></div>
                        <Link href="/stok" className="btn btn-sm btn-outline-primary report-controls">Lihat persediaan</Link>
                    </div>
                    <Metrics values={[
                        ['Gudang', pieces(warehouse)],
                        ['Titipan reseller', pieces(consignment)],
                        ['Karantina', pieces(stock.quarantine ?? 0)],
                        ['Total layak jual', pieces(warehouse + consignment)],
                    ]}/>
                </section>
            </div>
        </Layout>
    );
}

function ShiftTable({rows}:{rows:ShiftRow[]}){
    return <section className="panel mb-4"><div className="panel-heading"><h2>Rekap per kasir dan shift</h2></div>{rows.length===0?<Empty text="Belum ada transaksi kasir pada periode ini."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Kasir</th><th>Shift</th><th className="text-end">Jumlah transaksi</th><th className="text-end">Nilai penjualan</th><th className="text-end">Setoran reseller bersih</th></tr></thead><tbody>{rows.map(row=><tr key={row.key}><th>{row.cashier}</th><td>{row.shift==='pagi'?'Shift Pagi':row.shift==='sore'?'Shift Sore':row.shift}</td><td className="text-end">{number.format(row.transactions)}</td><td className="text-end">{money(row.sales_value)}</td><td className="text-end">{money(row.reseller_payments)}</td></tr>)}</tbody></table></div>}</section>;
}

function TransactionTable({rows}:{rows:Transaction[]}){
    const typeNames:Record<string,string>={receipt:'Barang masuk',consignment:'Pengambilan reseller',retail_sale:'Penjualan customer umum',buyout_sale:'Beli putus member',consignment_sale:'Penjualan titipan reseller',sale_return:'Retur penjualan',consignment_return:'Pengembalian produk reseller',quotation:'Penawaran',purchase_order:'Purchase Order',reseller_payment:'Setoran reseller',reseller_refund:'Refund reseller'};
    return <section className="panel mb-4"><div className="panel-heading"><div><h2>Rincian transaksi dan setoran</h2><p className="small text-muted mb-0">Catatan penjualan, transaksi member/reseller, pengembalian, dan pembayaran yang dibuat dalam periode terpilih.</p></div></div>{rows.length===0?<Empty text="Belum ada transaksi pada periode ini."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Tanggal / waktu</th><th>Kasir / shift</th><th>Jenis / nomor</th><th>Member / pelanggan</th><th>Rincian</th><th className="text-end">Qty</th><th className="text-end">Nilai</th></tr></thead><tbody>{rows.map(row=><tr key={row.key}><td>{date(row.date)}<small className="d-block text-muted">{row.time}</small></td><td>{row.cashier}<small className="d-block text-muted">{row.shift==='pagi'?'Shift Pagi':row.shift==='sore'?'Shift Sore':row.shift}</small></td><td>{typeNames[row.type]??row.type}<small className="d-block text-muted">{row.number}{row.cancelled?' · Dibatalkan':''}</small></td><td>{row.party}</td><td>{row.items||row.notes||'—'}</td><td className="text-end">{row.quantity?pieces(row.quantity):'—'}</td><td className="text-end text-nowrap">{row.kind==='refund'||row.kind==='return'?`−${money(row.amount)}`:money(row.amount)}</td></tr>)}</tbody></table></div>}</section>;
}

function Metrics({values}: {values: [string, string][]}) {
    return <div className="metrics">
        {values.map(([label, value]) => <div className="metric" key={label}>
            <div className="metric-top">{label}</div><strong>{value}</strong>
        </div>)}
    </div>;
}

function SalesTable({title, label, rows, reseller = false}: {title?: string; label: string; rows: Row[]; reseller?: boolean}) {
    const table = rows.length === 0 ? <Empty text="Belum ada penjualan atau retur pada periode ini."/> :
        <div className="table-responsive"><table className="table">
            <thead><tr>
                <th scope="col">{label}</th>
                {['Terjual', 'Retur penjualan', ...(reseller ? ['Titipan kembali'] : []), 'Penjualan kotor', 'Nilai retur', 'Omzet bersih'].map(column =>
                    <th className="text-end" scope="col" key={column}>{column}</th>)}
            </tr></thead>
            <tbody>{rows.map(row => <tr key={row.key}>
                <th scope="row">{row.label}{row.detail && <small className="d-block fw-normal text-muted">{row.detail}</small>}</th>
                <td className="text-end text-nowrap">{pieces(row.sold)}</td>
                <td className="text-end text-nowrap">{pieces(row.returned)}</td>
                {reseller && <td className="text-end text-nowrap">{pieces(row.unsold_returned ?? 0)}</td>}
                <td className="text-end text-nowrap">{money(row.gross)}</td>
                <td className="text-end text-nowrap">{money(row.returns_value)}</td>
                <td className="text-end text-nowrap fw-semibold">{money(net(row))}</td>
            </tr>)}</tbody>
        </table></div>;

    return title ? <section className="panel mb-4">
        <div className="panel-heading"><h2>{title}</h2></div>{table}
    </section> : table;
}
