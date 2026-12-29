import {useTablePages} from '../components/TablePagination';
import {Link, router, useForm, usePoll, usePage} from '@inertiajs/react';
import Layout, {Empty, Errors} from '../components/Layout';
import {labels, money} from '../types';

type Review = {id: number; note: string; reviewer: string; shift: string; time: string};
type Transaction = {
    key: string; date: string; time: string; number: string; type: string; party: string;
    items: string; quantity: number; amount: number; cashier: string; shift: string;
    notes: string | null; kind: string; cancelled: boolean; reviews: Review[];
};
type Shift = 'pagi' | 'sore' | 'all';
const number = new Intl.NumberFormat('id-ID');
const dateLabel = (value: string) => new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'full', timeZone: 'Asia/Jakarta',
}).format(new Date(`${value}T00:00:00+07:00`));
const shiftLabel = (shift: string) => shift === 'pagi' ? 'Shift Pagi' : shift === 'sore' ? 'Shift Sore' : shift;

export default function CashierReport({date, cashierName, shift, activeShift, transactions}: {
    date: string; cashierName: string; shift: Shift; activeShift: 'pagi' | 'sore' | null; transactions: Transaction[];
}) {
    const {auth} = usePage<{auth:{user:{branch:string}}}>().props;
    const pages = useTablePages(transactions, 'Transaksi kasir');
    usePoll(15000, {only: ['transactions', 'date', 'shift', 'activeShift']}, {keepAlive: false});
    const sales = transactions.filter(row => row.kind === 'sale' && !row.cancelled)
        .reduce((sum, row) => sum + Number(row.amount), 0);
    const payments = transactions.filter(row => row.kind === 'payment').reduce((sum, row) => sum + Number(row.amount), 0);
    const refunds = transactions.filter(row => row.kind === 'refund').reduce((sum, row) => sum + Number(row.amount), 0);
    const titleShift = shift === 'all' ? 'Semua Shift Hari Ini' : shiftLabel(shift);

    return <Layout title="Laporan shift" subtitle="Catatan transaksi harian untuk pemeriksaan antarshift dan tindak lanjut komplain.">
        <div className="report-content cashier-report">
            <div className="report-controls d-flex gap-2 mb-3 flex-wrap">
                <Link href="/rekap-kasir" className="btn btn-outline-primary">Rekap & setoran saya</Link>
                {activeShift && <button className="btn btn-primary" onClick={()=>{if(confirm('Tutup shift sekarang? Setoran dapat diisi setelah shift ditutup.')) router.post('/shift/tutup')}}>Tutup shift</button>}
            </div>
            <header className="section-heading report-heading">
                <div>
                    <div className="report-print-brand d-none d-print-flex">
                        <img className="report-print-logo" src="/images/logo-pertiwi.png" alt="Logo Pertiwi Fashion" width={1484} height={1060}/>
                        <span><strong>PERTIWI FASHION</strong><small>REKAP OPERASIONAL TOKO</small></span>
                        <small className="report-internal-label">DOKUMEN INTERNAL</small>
                    </div>
                    <h2>Laporan Transaksi · {titleShift}</h2><p>{dateLabel(date)} · WIB · {auth.user.branch} · Kasir {cashierName}</p>
                </div>
                <button type="button" className="btn btn-outline-primary report-controls" onClick={() => window.print()}>
                    <i className="bi bi-printer me-2"/>Cetak laporan
                </button>
            </header>

            <section className="metrics">
                <Metric label="Transaksi penjualan" value={number.format(transactions.filter(row => row.kind === 'sale' && !row.cancelled).length)}/>
                <Metric label="Nilai penjualan" value={money(sales)}/>
                <Metric label="Setoran reseller bersih" value={money(payments - refunds)}/>
            </section>

            <section className="panel">
                <div className="panel-heading cashier-report-heading">
                    <div><h2>Catatan transaksi</h2></div>
                    <form action="/report" method="get" className="report-controls cashier-shift-filter">
                        <label htmlFor="report-shift-filter">Tampilkan</label>
                        <select id="report-shift-filter" name="shift" className="form-select form-select-sm" value={shift}
                            onChange={event => event.currentTarget.form?.requestSubmit()}>
                            <option value="all">Semua shift hari ini</option>
                            <option value="pagi">Shift Pagi</option>
                            <option value="sore">Shift Sore</option>
                        </select>
                    </form>
                </div>
                {transactions.length === 0 ? <Empty text="Belum ada transaksi pada pilihan shift hari ini."/> : <div className="table-responsive">
                    <table className="table cashier-transactions-table">
                        <thead><tr><th>Waktu / No. bukti</th><th>Kasir / shift</th><th>Jenis transaksi</th><th>Member / pelanggan</th><th>Produk / catatan awal</th><th className="text-end">Qty</th><th className="text-end">Nilai</th><th>Catatan pemeriksaan</th></tr></thead>
                        <tbody>{transactions.map((row, index) => <tr className={pages.rowClass(index)} key={row.key}>
                            <td><strong>{row.time}</strong><small className="d-block text-muted">{row.number}</small></td>
                            <td>{row.cashier}<small className="d-block text-muted">{shiftLabel(row.shift)}</small></td>
                            <td>{labels[row.type] ?? (row.type === 'reseller_payment' ? 'Setoran reseller' : row.type === 'reseller_refund' ? 'Refund reseller' : row.type)}
                                <small className="d-block text-muted">{row.cancelled ? 'Dibatalkan' : row.kind === 'return' ? 'Retur / pengembalian' : 'Tercatat'}</small>
                            </td>
                            <td>{row.party}</td>
                            <td>{row.items || row.notes || '—'}{row.notes && row.items && <small className="d-block text-muted">{row.notes}</small>}</td>
                            <td className="text-end">{row.quantity ? `${number.format(row.quantity)} pcs` : '—'}</td>
                            <td className="text-end text-nowrap">{row.kind === 'refund' || row.kind === 'return' ? `−${money(row.amount)}` : money(row.amount)}</td>
                            <td><TransactionReviews row={row} activeShift={activeShift}/></td>
                        </tr>)}</tbody>
                    </table>
                </div>}
            {pages.controls}
            </section>

            <section className="report-signatures"><div><b>Kasir shift</b><i/><strong className="report-signature-name">{cashierName}</strong><small>Tanda tangan kasir</small></div><div><b>Leader toko</b><i/><small>Pemeriksaan laporan</small></div></section>
        </div>
    </Layout>;
}

function TransactionReviews({row, activeShift}: {row: Transaction; activeShift: 'pagi' | 'sore' | null}) {
    const form = useForm({transaction_type: row.key.startsWith('payment-') ? 'reseller_payment' : 'document', transaction_id: Number(row.key.split('-')[1]), note: ''});

    return <div className="transaction-reviews">
        {row.reviews.map(review => <article className="transaction-review" key={review.id}>
            <strong>{review.reviewer} · {shiftLabel(review.shift)}</strong><small>{review.time} WIB</small><p>{review.note}</p>
        </article>)}
        {activeShift && <form className="cashier-review-input" onSubmit={event => {
            event.preventDefault();
            form.post('/report/catatan-transaksi', {preserveScroll: true, onSuccess: () => form.reset('note')});
        }}>
            <Errors errors={form.errors}/>
            <textarea className="form-control form-control-sm" rows={2} maxLength={1000} required minLength={3}
                aria-label={`Catatan pemeriksaan untuk ${row.number}`} placeholder="Tulis hasil pemeriksaan atau tindak lanjut"
                value={form.data.note} onChange={event => form.setData('note', event.target.value)}/>
            <button type="submit" className="btn btn-sm btn-outline-primary mt-1" disabled={form.processing || form.data.note.trim().length < 3}>
                {form.processing ? 'Menyimpan…' : 'Tambah catatan'}
            </button>
        </form>}
    </div>;
}

function Metric({label, value}: {label: string; value: string}) {
    return <div className="metric"><div className="metric-top">{label}</div><strong>{value}</strong></div>;
}
