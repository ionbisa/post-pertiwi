import {router,useForm,usePoll} from '@inertiajs/react';
import Layout,{Empty,Errors,useUserRole} from '../components/Layout';
import {useTablePages} from '../components/TablePagination';
import {labels,money} from '../types';

const statusLabels = {active:'Aktif',pending:'Menunggu setoran',done:'Sesuai',difference:'Ada selisih'};
const tones = {active:'primary',pending:'warning',done:'success',difference:'danger'};
const methods: Record<string,string> = {cash:'Tunai',transfer:'Transfer',other:'Lainnya',unpaid:'Belum lunas'};
type Option = {id:number;name:string};
type Entry = {type:string;number:string;method:string|null;amount:number;cancelled_at:string|null};
type Session = {
    id:number; user_id:number; branch:string; operator:string; shift:string; overtime:boolean;
    started_at:string; ended_at:string|null; status:keyof typeof statusLabels;
    sales:number; expected:number; deposited:string|null; difference:number|null; cancelled:number;
    notes:string|null; entries:Entry[];
};
type Props = {date:string;filters:Record<string,string>;operators:Option[];branches:Option[];sessions:Session[]};

export default function Registers({date,filters,operators,branches,sessions}:Props) {
    const role = useUserRole();
    usePoll(15000,{only:['sessions','operators','date']});
    const pages = useTablePages(sessions,'Daftar sesi kasir');
    function filter(field:string,value:string) {
        if(!value && field==='date') return;
        router.get('/rekap-kasir',{...filters,date,...(field==='date'&&value>filters.until?{until:''}:{}),...(field==='branch'?{operator:''}:{}),[field]:value},{preserveScroll:true,replace:true});
    }
    const settled = sessions.filter(s=>s.difference!==null);
    return <Layout title="Rekap kasir" subtitle="Pantau aktivitas petugas dan cocokkan setoran tunai setiap shift.">
        <div className="report-content register-summary">
        <div className="d-none d-print-flex report-print-brand"><img className="report-print-logo" src="/images/logo-pertiwi.png" alt="Pertiwi Fashion"/><strong>Rekap kasir · Setoran per shift</strong></div>
        <div className="dashboard-tools">
            <div><i className="bi bi-shop me-2"/>{branches.find(b=>b.id===Number(filters.branch))?.name ?? (branches.length===1?branches[0].name:'Semua cabang')} · {new Date(date).toLocaleDateString('id-ID',{dateStyle:'long',timeZone:'UTC'})}{filters.until && ' – '+new Date(filters.until).toLocaleDateString('id-ID',{dateStyle:'long',timeZone:'UTC'})}</div>
            <button className="btn btn-gold d-print-none" onClick={()=>window.print()}><i className="bi bi-printer me-2"/>Cetak / PDF</button>
        </div>
        <div className="panel mb-4 d-flex gap-3 flex-wrap d-print-none">
            <label className="flex-grow-1">Tanggal mulai shift<input className="form-control mt-1" type="date" value={date} onChange={e=>filter('date',e.target.value)}/></label>
            <label className="flex-grow-1">Sampai (opsional)<input className="form-control mt-1" type="date" min={date} value={filters.until??''} onChange={e=>filter('until',e.target.value)}/></label>
            {role==='master_admin'&&<label className="flex-grow-1">Cabang<select className="form-select mt-1" value={filters.branch??''} onChange={e=>filter('branch',e.target.value)}>
                <option value="">Semua cabang</option>{branches.map(b=><option key={b.id} value={b.id}>{b.name}</option>)}</select></label>}
            {role!=='cashier'&&<label className="flex-grow-1">Petugas<select className="form-select mt-1" value={filters.operator??''} onChange={e=>filter('operator',e.target.value)}>
                <option value="">Semua petugas</option>{operators.map(o=><option key={o.id} value={o.id}>{o.name} · #{o.id}</option>)}</select></label>}
            <label className="flex-grow-1">Shift<select className="form-select mt-1" value={filters.shift??''} onChange={e=>filter('shift',e.target.value)}>
                <option value="">Semua shift</option><option value="pagi">Pagi</option><option value="sore">Sore</option></select></label>
            <label className="flex-grow-1">Status<select className="form-select mt-1" value={filters.status??''} onChange={e=>filter('status',e.target.value)}>
                <option value="">Semua status</option>{Object.entries(statusLabels).map(([key,label])=><option key={key} value={key}>{label}</option>)}</select></label>
        </div>
        <div className="metrics">
            {[
                ['Sesi aktif',sessions.filter(s=>s.status==='active').length,'bi-person-check'],
                ['Penjualan',money(sessions.reduce((a,s)=>a+Number(s.sales),0)),'bi-bag-check'],
                ['Setoran dilaporkan',money(settled.reduce((a,s)=>a+Number(s.deposited),0)),'bi-wallet2'],
                ['Sesi berselisih',settled.filter(s=>s.difference!==0).length,'bi-exclamation-circle'],
            ].map(([label,value,icon])=><div key={label} className="metric"><div className="metric-top">{label}<i className={'bi '+icon}/></div><strong>{value}</strong></div>)}
        </div>
        <section className="panel">
            <div className="panel-heading"><div><h2>Rincian per petugas <span className="count">{sessions.length}</span></h2>
                <p className="text-muted small mb-0 mt-1">Kas yang diharapkan = penjualan ritel tunai + setoran reseller tunai − refund reseller tunai. Selisih dihitung dari setoran yang dilaporkan.</p>
            </div></div>
            {!sessions.length?<Empty text="Tidak ada sesi kasir untuk pilihan ini."/>:<div className="table-responsive">
                <table className="table align-middle"><thead><tr><th>Petugas / Cabang</th><th>Shift · WIB</th><th>Penjualan</th><th>Kas yang diharapkan</th><th>Setoran</th><th>Selisih</th><th>Status</th></tr></thead>
                    {sessions.map((s,i)=><tbody key={s.id} className={pages.rowClass(i)}>
                        <tr><td><strong>{s.operator}</strong> #{s.user_id}<small className="d-block">{s.branch}</small></td>
                            <td className="text-capitalize"><small className="d-block">{s.started_at.slice(0,10).split('-').reverse().join('/')}</small>{s.shift}{s.overtime?' · Lembur':''}<small className="d-block text-nowrap">{s.started_at.slice(11,16)} – {s.ended_at?.slice(11,16)??'…'}</small></td>
                            <td>{money(s.sales)}<small className="d-block">{s.entries.length} dokumen · {s.cancelled} batal</small></td>
                            <td>{money(s.expected)}</td><td>{s.deposited===null?'—':money(s.deposited)}</td>
                            <td className={s.difference?'text-danger fw-bold':''}>{s.difference===null?'—':money(s.difference)}</td>
                            <td><span className={`badge text-${tones[s.status]}-emphasis bg-${tones[s.status]}-subtle`}>{statusLabels[s.status]}</span></td></tr>
                        <tr><td colSpan={7}>
                            {s.notes&&<p className="text-break"><b>Catatan petugas</b> · {s.notes}</p>}
                            {role==='cashier'&&s.status==='pending'&&<Deposit session={s}/>}
                            {s.entries.length>0&&<details><summary className="text-primary">Rincian transaksi · Sesi #{s.id}</summary>
                                {s.entries.map((entry,index)=><div className="d-flex justify-content-between border-bottom py-2 gap-3" key={index}>
                                    <span>{entry.number} · {labels[entry.type]??(entry.type==='payment'?'Setoran reseller':entry.type==='refund'?'Refund reseller':entry.type)}</span>
                                    <b>{entry.cancelled_at?'Dibatalkan':(methods[entry.method??'']??'')+' '+money(entry.amount)}</b>
                                </div>)}</details>}
                        </td></tr>
                    </tbody>)}
                </table></div>}
            {pages.controls}
        </section>
    </div></Layout>;
}

function Deposit({session}:{session:Session}) {
    const form=useForm({deposited:'',notes:''});
    const delta=Number(form.data.deposited)-session.expected;
    return <form className="p-3 bg-light rounded mb-2 d-print-none" onSubmit={e=>{
        e.preventDefault();
        if(confirm('Simpan setoran '+money(form.data.deposited)+'? Setelah dikirim, nominal tidak bisa diubah.')) form.post('/rekap-kasir/'+session.id,{preserveScroll:true});
    }}>
        <Errors errors={form.errors}/>
        <div className="d-flex gap-3 align-items-end flex-wrap">
            <label>Setoran tunai aktual (Rp)<input type="number" step="0.01" required className="form-control mt-1" value={form.data.deposited} onChange={e=>form.setData('deposited',e.target.value)}/></label>
            <label className="flex-grow-1">Catatan kendala atau selisih<input className="form-control mt-1" maxLength={1000} value={form.data.notes} onChange={e=>form.setData('notes',e.target.value)}/></label>
            <button className="btn btn-primary" disabled={form.processing}>Simpan setoran</button>
        </div>
        {form.data.deposited!==''&&<div className={delta?'text-danger mt-2':'text-success mt-2'}>Selisih {money(delta)}</div>}
    </form>;
}
