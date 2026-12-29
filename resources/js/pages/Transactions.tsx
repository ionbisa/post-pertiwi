import {useState} from 'react';
import ActivityCalendar, {type Calendar} from '../components/ActivityCalendar';
import TablePagination, {usePagination} from '../components/TablePagination';
import {router, useForm, usePoll} from '@inertiajs/react';
import Layout,{Errors,Empty,useUserRole} from '../components/Layout';
import ProductPhoto from '../components/ProductPhoto';
import {Field} from './Products';
import {money,labels,customerTiers,productPrice,type CustomerTier,type Product,type Member,type Doc,type Item} from '../types';
const cashierTypes=['retail_sale','quotation','purchase_order'];
const printableTypes=[...cashierTypes,'buyout_sale','consignment_sale'];
const types=['receipt','consignment','retail_sale','buyout_sale','consignment_sale','sale_return','consignment_return','quotation','purchase_order'];
const today=()=>new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
export default function Transactions({products,members,documents,saleItems,historyCalendar}:{historyCalendar:Calendar;products:Product[];members:Member[];documents:Doc[];saleItems:(Item&{document:Doc})[]}){
 const cashier=useUserRole()==='cashier';
 const f=useForm({request_key:crypto.randomUUID(),type:cashier?'retail_sale':'receipt',occurred_at:today(),product_id:'',quantity:'1',unit_price:'0',member_id:'',customer:'',customer_tier:'' as CustomerTier|'',channel:'offline',notes:'',original_item_id:'',condition:'sellable'});
 const selectedProduct=products.find(product=>String(product.id)===f.data.product_id);
 const usesTier=cashierTypes.includes(f.data.type);
 const isDraft=['quotation','purchase_order'].includes(f.data.type);
 const tierPrice=selectedProduct&&f.data.customer_tier?productPrice(selectedProduct,f.data.customer_tier):undefined;
 const isReturn=['sale_return','consignment_return'].includes(f.data.type);const needsMember=['consignment','buyout_sale','consignment_sale','consignment_return'].includes(f.data.type);
 function chooseProduct(id:string){f.setData(d=>({...d,product_id:id,unit_price:products.find(p=>String(p.id)===id)?.selling_price??'0',original_item_id:''}));}
 return <Layout title="Transaksi & retur" subtitle="Catat barang masuk, penjualan, penyerahan member, dan pengembalian."><form className="panel mb-4" onSubmit={e=>{e.preventDefault();f.post('/transaksi',{preserveScroll:true,onSuccess:()=>f.setData(d=>({...d,request_key:crypto.randomUUID(),quantity:'1',notes:'',original_item_id:''}))});}}><div className="panel-heading"><h2>Catat transaksi</h2><span className="small text-muted">Satu SKU per dokumen</span></div><Errors errors={f.errors}/><div className="row g-3"><div className="col-md-4"><label className="form-label d-block">Jenis transaksi<select className="form-select mt-1" value={f.data.type} onChange={e=>{f.clearErrors();f.setData(d=>({...d,type:e.target.value,request_key:crypto.randomUUID(),original_item_id:'',member_id:'',customer:''}));}}>{(cashier?cashierTypes:types).map(t=><option key={t} value={t}>{t==='retail_sale'?'Penjualan ritel / Invoice':labels[t]}</option>)}</select></label></div><div className="col-md-4"><Field label="Tanggal" type="date" value={f.data.occurred_at} onChange={v=>f.setData('occurred_at',v)}/></div>{usesTier&&<div className="col-md-4"><label className="form-label d-block">Kategori pelanggan
<select className="form-select mt-1" required value={f.data.customer_tier} onChange={event=>f.setData('customer_tier',event.target.value as CustomerTier|'')}>
<option value="">Pilih kategori pelanggan</option>
{Object.entries(customerTiers).map(([value,label])=><option key={value} value={value}>{label}</option>)}
</select></label></div>}<div className="col-md-4"><label className="form-label d-block">Produk / SKU<select className="form-select mt-1" required value={f.data.product_id} onChange={e=>chooseProduct(e.target.value)}><option value="">Pilih produk</option>{products.map(p=><option key={p.id} value={p.id}>{p.sku} · {p.name} · {p.color}</option>)}</select></label>{selectedProduct?.photo_url&&<div className="mt-2"><ProductPhoto product={selectedProduct}/></div>}</div>{needsMember&&<div className="col-md-4"><label className="form-label d-block">Member / reseller<select className="form-select mt-1" required value={f.data.member_id} onChange={e=>f.setData('member_id',e.target.value)}><option value="">Pilih member</option>{members.map(m=><option key={m.id} value={m.id}>{m.name}</option>)}</select></label></div>}{f.data.type==='retail_sale'&&<><div className="col-md-4"><label className="form-label d-block">Kanal penjualan<select className="form-select mt-1" value={f.data.channel} onChange={e=>f.setData('channel',e.target.value)}>{['offline','whatsapp','tiktok','shopee','instagram'].map(c=><option key={c} value={c}>{labels[c]}</option>)}</select></label></div></>}{usesTier&&<div className="col-md-4"><label className="form-label d-block">Nama pelanggan<input className="form-control mt-1" required={isDraft} value={f.data.customer} onChange={e=>f.setData('customer',e.target.value)}/></label></div>}{f.data.type==='sale_return'&&<div className="col-md-8"><label className="form-label d-block">Penjualan asal<select className="form-select mt-1" required value={f.data.original_item_id} onChange={e=>f.setData('original_item_id',e.target.value)}><option value="">Pilih transaksi asal</option>{saleItems.filter(i=>String(i.product.id)===f.data.product_id).map(i=><option key={i.id} value={i.id}>{i.document.occurred_at} · {i.document.number} · {i.quantity} pcs</option>)}</select></label></div>}<div className="col-md-4"><Field label="Jumlah (pcs)" type="number" value={f.data.quantity} onChange={v=>f.setData('quantity',v)}/></div>{usesTier&&<div className="col-md-4"><div className="form-label">Harga {f.data.customer_tier&&customerTiers[f.data.customer_tier]} per pcs</div>
<div className="fw-semibold">{tierPrice===undefined?'Pilih kategori pelanggan dan SKU':money(tierPrice)}</div>
{tierPrice!==undefined&&<div className="text-muted small mt-1">Subtotal {money(Number(tierPrice)*Number(f.data.quantity))}</div>}
</div>}{['buyout_sale','consignment_sale'].includes(f.data.type)&&<div className="col-md-4"><Field label={f.data.type==='consignment_sale'?'Harga setoran per pcs (Rp)':'Harga jual per pcs (Rp)'} type="number" value={f.data.unit_price} onChange={v=>f.setData('unit_price',v)}/></div>}{isReturn&&<div className="col-md-4"><label className="form-label d-block">Hasil pemeriksaan barang<select className="form-select mt-1" value={f.data.condition} onChange={e=>f.setData('condition',e.target.value)}><option value="sellable">Layak jual → gudang</option><option value="quarantine">Karantina / rusak</option></select></label></div>}<div className="col-12"><label className="form-label d-block">{isReturn?'Alasan retur / keterangan (wajib)':'Keterangan / nomor surat jalan'}<textarea className="form-control mt-1" required={isReturn} value={f.data.notes} onChange={e=>f.setData('notes',e.target.value)} placeholder={isReturn?'Contoh: jahitan rusak, salah ukuran, atau sisa titipan…':'Catatan transaksi…'}/></label></div></div><div className="d-flex flex-wrap justify-content-between gap-3 align-items-center mt-4"><small className="text-muted">{isReturn?'Bukukan hanya setelah barang diterima dan diperiksa.':isDraft?'Dokumen ini tidak mengurangi stok.':'Transaksi yang dibukukan langsung memengaruhi stok.'}</small><button className="btn btn-primary" disabled={f.processing||!products.length}>{f.processing?'Menyimpan…':isDraft?'Simpan dokumen':f.data.type==='retail_sale'?'Bukukan & buat invoice':'Bukukan transaksi'}</button></div></form>
 <History key={historyCalendar.date} calendar={historyCalendar} documents={documents}/>
 </Layout>
}

const saleTypes = ['retail_sale', 'buyout_sale', 'consignment_sale'];
const amount = (doc: Doc) => doc.items.reduce((sum, item) => sum + item.quantity * Number(item.unit_price), 0);
const typeLabel = (type: string) => type === 'stock_adjustment' ? 'Penyesuaian stok' : labels[type] ?? type;

function History({calendar, documents}: {calendar: Calendar; documents: Doc[]}) {
    usePoll(15000, {only: ['historyCalendar', 'documents']});
    const choose = (date: string) => router.get('/transaksi', date === calendar.today ? {} : {history: date}, {
        only: ['historyCalendar', 'documents'], preserveScroll: true, preserveState: true, replace: true,
    });
    const [query, setQuery] = useState('');
    const [kind, setKind] = useState('');
    const search = query.trim().toLowerCase();
    const filtered = documents.filter(doc => (!kind || doc.type === kind) &&
        [doc.number, '#'+doc.id, doc.customer, doc.member?.name, doc.notes, ...doc.items.flatMap(i => [i.product.sku, i.product.name])]
            .some(value => value?.toLowerCase().includes(search)));
    const {rows, pagination} = usePagination(filtered, 5);
    const sales = documents.filter(doc => saleTypes.includes(doc.type)).reduce((sum, doc) => sum + amount(doc), 0);
    const returns = documents.filter(doc => doc.type === 'sale_return').reduce((sum, doc) => sum + amount(doc), 0);
    const date = new Date(calendar.date).toLocaleDateString('id-ID', {dateStyle: 'full', timeZone: 'UTC'});

    return (
        <section className="panel">
            <div className="panel-heading flex-wrap gap-2">
                <h2>Riwayat transaksi</h2>
                <small className="text-muted"><i className="bi bi-arrow-repeat me-1"/>Diperbarui {calendar.updated} WIB · Otomatis tiap 15 detik</small>
            </div>
            <div className="ledger-layout">
                <ActivityCalendar calendar={calendar} choose={choose} unit="transaksi"/>
                <div className="daily-activity">
                    <div className="d-flex flex-wrap justify-content-between gap-2 mb-3" aria-live="polite">
                        <strong><i className="bi bi-calendar3 me-2"/>{date}</strong>
                        <span>{documents.length} dokumen</span>
                    </div>
                    <div className="ledger-stats mb-3">
                        <div className="bg-success-subtle text-success-emphasis rounded-3"><small>Penjualan</small><strong className="d-block">{money(sales)}</strong></div>
                        <div className="bg-danger-subtle text-danger-emphasis rounded-3"><small>Retur penjualan</small><strong className="d-block">{money(returns)}</strong></div>
                        <div className="bg-primary-subtle text-primary-emphasis rounded-3"><small>Penjualan bersih</small><strong className="d-block">{money(sales - returns)}</strong></div>
                    </div>
                    <div className="d-flex flex-wrap gap-2 mb-2">
                        <input type="search" className="form-control w-auto flex-grow-1" placeholder="Cari dokumen, produk, SKU, pelanggan…" aria-label="Cari transaksi"
                            value={query} onChange={e => {setQuery(e.target.value); pagination.setPage(1);}}/>
                        <select className="form-select w-auto" aria-label="Jenis transaksi riwayat" value={kind}
                            onChange={e => {setKind(e.target.value); pagination.setPage(1);}}>
                            <option value="">Semua jenis</option>
                            {[...new Set(documents.map(doc => doc.type))].map(type => <option key={type} value={type}>{typeLabel(type)}</option>)}
                        </select>
                    </div>
                    {!rows.length ? <Empty text={documents.length ? 'Tidak ada transaksi yang cocok.' : 'Belum ada transaksi pada tanggal ini.'}/> :
                        <div className="table-responsive">
                            <table className="table align-middle">
                                <thead><tr><th>Jenis / Dokumen</th><th>Produk / Jumlah</th><th>Pelanggan / Kanal</th><th className="text-end">Nilai / Dokumen</th></tr></thead>
                                <tbody>{rows.map(d => <tr key={d.id}>
                                    <td><span className="soft-badge">{typeLabel(d.type)}</span><small className="d-block text-muted mt-1">{d.number || '#'+d.id}</small></td>
                                    <td>{d.items[0]?.product.name ?? '—'}<small className="d-block text-muted">{d.items[0]?.product.sku}</small>
                                        {d.items.length > 1 && <small className="d-block">+ {d.items.length-1} SKU lainnya</small>}
                                        <strong>{d.items.reduce((sum,i) => sum+i.quantity,0)} pcs</strong></td>
                                    <td>{d.member?.name ?? d.customer ?? '—'}<small className="d-block text-muted">{d.channel && (labels[d.channel] ?? d.channel)}</small>
                                        {d.notes && <small className="d-block notes-cell"><i className="bi bi-sticky me-1"/>{d.notes}</small>}</td>
                                    <td className="text-end">{(printableTypes.includes(d.type) || d.type === 'sale_return') && <strong className="d-block">{money(amount(d))}</strong>}
                                        {printableTypes.includes(d.type) ? <a href={`/invoice/${d.id}`} target="_blank" rel="noreferrer" className="btn btn-sm btn-outline-primary mt-1">
                                            {d.type === 'quotation' ? 'Penawaran' : d.type === 'purchase_order' ? 'PO' : 'Invoice'}
                                        </a> : <small>#{d.id}</small>}</td>
                                </tr>)}</tbody>
                            </table>
                        </div>}
                    <TablePagination {...pagination} label="Halaman riwayat transaksi" unit="dokumen"/>
                </div>
            </div>
        </section>
    );
}
