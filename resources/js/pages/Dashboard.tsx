import {Link,router,useForm,usePage} from '@inertiajs/react';
import {useEffect,useState} from 'react';
import Layout,{Empty,Errors,useUserRole} from '../components/Layout';
import {money,labels,type Doc} from '../types';
type Row={channel:string;gross:string;returns_value:string;sold:string;returned:string};
type SalesGroup = {label: string; sold: number | string};
const number = new Intl.NumberFormat('id-ID');
const barColors = ['#285bb5', '#a16a16', '#237b69', '#86489c', '#b64959', '#3d7693'];

export default function Dashboard({period,range,channels,salesByCategory,salesBySize,categories,stock,productCount,memberCount,recent}:{period:string;range:string;channels:Row[];salesByCategory:SalesGroup[];salesBySize:SalesGroup[];categories:string[];stock:Record<string,number>;productCount:number;memberCount:number;recent:Doc[]}){
 const isCashier=useUserRole()==='cashier';
 const auth=usePage<{auth:{shift:string|null;shift_started_at:string|null;server_now:string;shift_closed:boolean}}>().props.auth;
 const gross=channels.reduce((s,r)=>s+Number(r.gross),0),returns=channels.reduce((s,r)=>s+Number(r.returns_value),0),sold=channels.reduce((s,r)=>s+Number(r.sold),0),returned=channels.reduce((s,r)=>s+Number(r.returned),0);
 return <Layout title="Dashboard" subtitle="Pantau pergerakan barang dan hasil penjualan Pertiwi Fashion."><section className="welcome-banner"><div><h2>BISA POS</h2><Link href={isCashier&&!auth.shift?'#pilih-sift':'/transaksi'} className="btn btn-gold">{isCashier&&!auth.shift?'Pilih shift jaga':'Catat transaksi'}</Link></div><div className="banner-monogram" aria-hidden="true">BISA</div></section>{isCashier&&<CashierShiftPanel shift={auth.shift} startedAt={auth.shift_started_at} serverNow={auth.server_now} closed={auth.shift_closed}/>}<div className="section-heading"><div><h2>Performa penjualan</h2><p>{range} · Berdasarkan tanggal transaksi</p></div><div className="btn-group">{[['week','Mingguan'],['month','Bulanan'],['year','Tahunan']].map(([v,l])=><button key={v} className={`btn btn-sm ${period===v?'btn-primary':'btn-outline-primary'}`} onClick={()=>router.get('/',{period:v},{preserveScroll:true})}>{l}</button>)}</div></div><div className="metrics"><Metric label="Omzet bersih" value={money(gross-returns)} icon="bi-wallet2" note="Penjualan dikurangi retur penjualan"/><Metric label="Barang terjual" value={`${sold} pcs`} icon="bi-bag-check" note="Jumlah sebelum retur"/><Metric label="Retur penjualan" value={`${returned} pcs`} icon="bi-arrow-return-left" note={money(returns)}/><Metric label="Stok gudang" value={`${stock.warehouse??0} pcs`} icon="bi-box-seam" note={`${stock.consignment??0} pcs titipan · ${stock.quarantine??0} pcs karantina`}/></div><div className="row g-4 mb-4">
 <div className="col-lg-6"><SalesBarChart title="Penjualan per kategori" groups={salesByCategory} labels={['Pajamas','One Set','Daster',...categories]}/></div>
 <div className="col-lg-6"><SalesBarChart title="Penjualan per ukuran" groups={salesBySize} labels={['All Size','Big Size']}/></div>
 </div><div className="row g-4"><div className="col-xl-8"><section className="panel h-100"><div className="panel-heading"><h2>Kontribusi kanal</h2><span className="small text-muted">Omzet bersih</span></div>{channels.length===0?<Empty text="Belum ada penjualan pada periode ini."/>:<div className="channel-list">{channels.map(r=><div className="channel-row" key={r.channel}><div className="d-flex justify-content-between"><strong>{labels[r.channel]??r.channel}</strong><strong>{money(Number(r.gross)-Number(r.returns_value))}</strong></div><div className="progress mt-2" role="img" aria-label={`Penjualan ${labels[r.channel]}`}><div className="progress-bar" style={{width:`${Math.max(0,Number(r.gross))/Math.max(gross,1)*100}%`}}/></div><small className="text-muted">Terjual {r.sold} pcs · Retur {r.returned} pcs</small></div>)}</div>}</section></div><div className="col-xl-4"><section className="panel h-100"><div className="panel-heading"><h2>Data operasional</h2></div><div className="summary-row"><span>SKU terdaftar</span><strong>{productCount}</strong></div><div className="summary-row"><span>Member / reseller</span><strong>{memberCount}</strong></div><div className="info-note"><i className="bi bi-info-circle"/><p>Barang titipan belum terjual tidak dihitung sebagai omzet. Omzet bukan saldo kas atau laba.</p></div></section></div></div><section className="panel mt-4"><div className="panel-heading"><h2>Aktivitas terbaru</h2><Link href="/transaksi">Lihat transaksi <i className="bi bi-arrow-right"/></Link></div>{recent.length===0?<Empty text="Mulai dari tambah produk dan catat barang masuk."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Tanggal</th><th>Transaksi</th><th>Produk</th><th>Jumlah</th><th>Member / pelanggan</th></tr></thead><tbody>{recent.map(d=><tr key={d.id}><td>{d.occurred_at}</td><td><span className="soft-badge">{labels[d.type]}</span></td><td>{d.items[0]?.product.name}{d.items.length>1&&<small className="d-block text-muted">+ {d.items.length-1} SKU lainnya</small>}</td><td>{d.items.reduce((total,item)=>total+item.quantity,0)} pcs</td><td>{d.member?.name??d.customer??'—'}</td></tr>)}</tbody></table></div>}</section></Layout>
}
function CashierShiftPanel({shift,startedAt,serverNow,closed}:{shift:string|null;startedAt:string|null;serverNow:string;closed:boolean}) {
 const form=useForm<{shift:string}>({shift:shift??''});
 const [now,setNow]=useState(new Date(serverNow).getTime());
 useEffect(()=>{const timer=window.setInterval(()=>setNow(value=>value+1000),1000);return()=>window.clearInterval(timer)},[]);
 const clock=new Intl.DateTimeFormat('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false}).format(now);
 return <section id="pilih-sift" className="panel cashier-shift-panel mb-4">
  <div className="panel-heading"><div><h2>{closed?'Shift ditutup':shift?'Shift kasir aktif':'Pilih shift jaga'}</h2><p className="small text-muted mt-1 mb-0">Waktu Jakarta <strong>{clock} WIB</strong>{!closed&&' · Pilihan akan dicocokkan otomatis dengan jadwal.'}</p></div>{shift&&<span className="soft-badge">{shift==='pagi'?'Shift Pagi':'Shift Sore'}{startedAt?' · sedang berjalan':''}</span>}</div>
  {closed ? <div className="d-flex flex-wrap align-items-center gap-2"><p className="mb-0 me-auto text-muted">Shift sudah ditutup. Buka laporan untuk mencetak catatan hari ini, lalu keluar dari akun.</p><Link href="/report" className="btn btn-outline-primary">Buka laporan</Link><button type="button" className="btn btn-primary" onClick={()=>router.post('/logout')}>Keluar</button></div> : <>
  <form onSubmit={event=>{event.preventDefault();form.post('/pilih-sift')}}>
   <Errors errors={form.errors}/>
   <div className="shift-options">
    <label className={`shift-option ${form.data.shift==='pagi'?'selected':''}`}><input type="radio" name="shift" value="pagi" checked={form.data.shift==='pagi'} onChange={()=>form.setData('shift','pagi')}/><i className="bi bi-sunrise" aria-hidden="true"/><span><strong>Shift Pagi</strong><small>09.00–15.00 WIB</small></span></label>
    <label className={`shift-option ${form.data.shift==='sore'?'selected':''}`}><input type="radio" name="shift" value="sore" checked={form.data.shift==='sore'} onChange={()=>form.setData('shift','sore')}/><i className="bi bi-sunset" aria-hidden="true"/><span><strong>Shift Sore</strong><small>15.00–22.00 WIB</small></span></label>
   </div>
   <button className="btn btn-primary" disabled={form.processing||!form.data.shift}>{form.processing?'Memeriksa jadwal…':shift?'Mulai / ganti sift':'Masuk ke sistem kasir'}</button>
  </form>
  </>}
 </section>;
}

function Metric({label,value,icon,note}:{label:string;value:string;icon:string;note:string}){return <div className="metric"><div className="metric-top"><span>{label}</span><i className={`bi ${icon}`}/></div><strong>{value}</strong><small>{note}</small></div>}


function SalesBarChart({title, groups, labels: groupLabels}: {title: string; groups: SalesGroup[]; labels: string[]}) {
    const quantities = new Map(groups.map(group => [group.label, Number(group.sold)]));
    const rows = [...new Set([...groupLabels, ...quantities.keys()])]
        .map((label, index) => ({label, sold: quantities.get(label) ?? 0, color: barColors[index % barColors.length]}))
        .sort((left, right) => right.sold - left.sold);
    const maximum = rows[0]?.sold || 1;

    return (
        <section className="panel h-100">
            <div className="panel-heading">
                <div>
                    <h2>{title}</h2>
                    <p className="small text-muted mt-1 mb-0">Jumlah terjual sebelum retur</p>
                </div>
            </div>
            <ul className="sales-chart list-unstyled mb-0" aria-label={title}>
                {rows.map(row => (
                    <li key={row.label}>
                        <div className="sales-chart-label">
                            <span>{row.label}</span>
                            <strong>{number.format(row.sold)} pcs</strong>
                        </div>
                        <div className="sales-chart-track" aria-hidden="true">
                            <div className="sales-chart-bar" style={{
                                width: `${row.sold / maximum * 100}%`,
                                backgroundColor: row.color,
                            }}/>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
