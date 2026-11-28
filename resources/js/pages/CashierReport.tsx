import {usePoll} from '@inertiajs/react';
import Layout, {Empty} from '../components/Layout';
import {labels, money} from '../types';

type Transaction={key:string;date:string;time:string;number:string;type:string;party:string;items:string;quantity:number;amount:number;cashier:string;shift:string;notes:string|null;kind:string;cancelled:boolean};
const number=new Intl.NumberFormat('id-ID');
const dateLabel=(value:string)=>new Intl.DateTimeFormat('id-ID',{dateStyle:'full',timeZone:'Asia/Jakarta'}).format(new Date(`${value}T00:00:00+07:00`));

export default function CashierReport({date,shift,transactions}:{date:string;shift:'pagi'|'sore'|'all';transactions:Transaction[]}) {
    usePoll(15000,{only:['transactions','date','shift']},{keepAlive:false});
    const sales=transactions.filter(row=>row.kind==='sale'&&!row.cancelled).reduce((sum,row)=>sum+Number(row.amount),0);
    const payments=transactions.filter(row=>row.kind==='payment').reduce((sum,row)=>sum+Number(row.amount),0);
    const refunds=transactions.filter(row=>row.kind==='refund').reduce((sum,row)=>sum+Number(row.amount),0);
    const shiftLabel=shift==='all'?'Semua Shift Hari Ini':shift==='pagi'?'Shift Pagi':'Shift Sore';

    return <Layout title="Laporan shift" subtitle={shift==='all'?'Rekap seluruh transaksi dan setoran Anda pada hari ini.':'Rekap transaksi dan setoran yang dicatat pada shift Anda.'}>
        <div className="report-content cashier-report">
            <header className="section-heading report-heading">
                <div><img className="report-print-logo d-none d-print-block" src="/images/logo-pertiwi.png" alt="Logo Pertiwi Fashion" width={1484} height={1060}/>
                    <h2>Laporan Kasir · {shiftLabel}</h2><p>{dateLabel(date)} · WIB</p></div>
                <button type="button" className="btn btn-outline-primary report-controls" onClick={()=>window.print()}><i className="bi bi-printer me-2"/>Cetak laporan</button>
            </header>
            <section className="metrics">
                <Metric label="Dokumen transaksi" value={number.format(transactions.filter(row=>row.kind==='sale'&&!row.cancelled).length)}/>
                <Metric label="Nilai penjualan" value={money(sales)}/>
                <Metric label="Setoran reseller diterima" value={money(payments-refunds)}/>
            </section>
            <section className="panel">
                <div className="panel-heading"><div><h2>Catatan transaksi shift</h2><p className="small text-muted mb-0">Daftar diperbarui otomatis setiap 15 detik.</p></div><span>{transactions.length} catatan</span></div>
                {transactions.length===0?<Empty text="Belum ada transaksi pada shift ini hari ini."/>:<div className="table-responsive"><table className="table">
                    <thead><tr><th>Waktu / No. bukti</th><th>Jenis transaksi</th><th>Member / pelanggan</th><th>Rincian produk / catatan</th><th className="text-end">Qty</th><th className="text-end">Nilai</th><th>Status</th></tr></thead>
                    <tbody>{transactions.map(row=><tr key={row.key}>
                        <td><strong>{row.time}</strong><small className="d-block text-muted">{row.number}</small></td>
                        <td>{labels[row.type]??(row.type==='reseller_payment'?'Setoran reseller':row.type==='reseller_refund'?'Refund reseller':row.type)}</td>
                        <td>{row.party}</td>
                        <td>{row.items||row.notes||'—'}{row.notes&&row.items&&<small className="d-block text-muted">{row.notes}</small>}</td>
                        <td className="text-end">{row.quantity?`${number.format(row.quantity)} pcs`:'—'}</td>
                        <td className="text-end text-nowrap">{row.kind==='refund'||row.kind==='return'?`−${money(row.amount)}`:money(row.amount)}</td>
                        <td>{row.cancelled?'Dibatalkan':row.kind==='return'?'Retur / pengembalian':'Tercatat'}</td>
                    </tr>)}</tbody>
                </table></div>}
            </section>
            <section className="report-signatures"><div><b>Kasir · {shiftLabel}</b><i/><small>Nama / tanda tangan</small></div><div><b>Leader toko</b><i/><small>Pemeriksaan laporan</small></div></section>
        </div>
    </Layout>;
}

function Metric({label,value}:{label:string;value:string}){return <div className="metric"><div className="metric-top">{label}</div><strong>{value}</strong></div>}
