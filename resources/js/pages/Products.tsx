import {clothingSizes, withoutSize} from '../catalog';
import TablePagination, {usePagination} from '../components/TablePagination';
import {useEffect,useRef,useState} from 'react';
import {router,useForm} from '@inertiajs/react';
import Layout,{Errors,Empty,useUserRole} from '../components/Layout';
import ProductPhoto from '../components/ProductPhoto';
import {customerTiers,money,productPrice,type CustomerTier,type Product} from '../types';

const maxPhotoBytes = 2 * 1024 * 1024;
const photoTypes = ['image/jpeg', 'image/png', 'image/webp'];

async function resizePhoto(file: File): Promise<File> {
 const image = await createImageBitmap(file);
 try {
  const canvas = document.createElement('canvas');
  const context = canvas.getContext('2d');
  if (!context) throw new Error('Canvas unavailable');

  for (const maxSide of [1600, 1200, 800]) {
   const scale = Math.min(1, maxSide / Math.max(image.width, image.height));
   canvas.width = Math.max(1, Math.round(image.width * scale));
   canvas.height = Math.max(1, Math.round(image.height * scale));
   context.drawImage(image, 0, 0, canvas.width, canvas.height);
   const blob = await new Promise<Blob | null>(resolve => canvas.toBlob(resolve, 'image/webp', .86));
   if (blob?.type === 'image/webp' && blob.size <= maxPhotoBytes) {
    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', {type: blob.type});
   }
  }
  throw new Error('Photo exceeds upload limit');
 } finally {
  image.close();
 }
}

type Prices = Record<'member_price'|'reseller_price'|'selling_price', number>;
const formPrices = (prices: Prices) => ({
 selling_price:String(prices.selling_price || ''),member_price:String(prices.member_price || ''),reseller_price:String(prices.reseller_price || ''),
});

export default function Products({products,defaultPrices}:{products:Product[];defaultPrices:Record<string,Prices>}){const role=useUserRole();const canEdit=role==='master_admin';const canManageStock=role==='master_admin'||role==='admin';const canDelete=role==='master_admin';const [query,setQuery]=useState('');const f=useForm({sku:'',category:'Pajamas',supplier:'',name:'',color:'',size:'All Size',...formPrices(defaultPrices.Pajamas),photo:null as File|null});
const [editing,setEditing]=useState<Product|null>(null);
const [stockEditing,setStockEditing]=useState<Product|null>(null);
const stockForm=useForm({quantity:'',notes:''});
const [deleting,setDeleting]=useState<number|null>(null);
const [deleteError,setDeleteError]=useState('');
const photoInput=useRef<HTMLInputElement>(null);
const [preparingPhoto,setPreparingPhoto]=useState(false);
const [preview,setPreview]=useState<string|null>(null);
const photo=f.data.photo;
useEffect(()=>{
 if(!photo){setPreview(null);return;}
 const url=URL.createObjectURL(photo);
 setPreview(url);
 return ()=>URL.revokeObjectURL(url);
},[photo]);
async function selectPhoto(input: HTMLInputElement){
 const file=input.files?.[0];
 f.clearErrors('photo');
 f.setData('photo',null);
 if(!file)return;
 if(!photoTypes.includes(file.type)){
  f.setError('photo','Pilih foto berformat JPG, PNG, atau WebP.');
  input.value='';
  return;
 }
 if(file.size<=maxPhotoBytes){
  f.setData('photo',file);
  return;
 }

 setPreparingPhoto(true);
 try{
  f.setData('photo',await resizePhoto(file));
 }catch{
  input.value='';
  f.setError('photo','Foto tidak bisa diperkecil. Coba pilih foto lain dengan ukuran maksimal 2 MB.');
 }finally{
  setPreparingPhoto(false);
 }
}
function clearForm(){
 setEditing(null);
 f.reset();
 f.clearErrors();
 if(photoInput.current)photoInput.current.value='';
}
function editProduct(product:Product){
 setEditing(product);
 f.clearErrors();
 if(photoInput.current)photoInput.current.value='';
 f.setData({sku:product.sku,category:product.category,supplier:product.supplier,name:product.name,color:product.color,size:product.size,selling_price:String(product.selling_price),member_price:String(product.member_price),reseller_price:String(product.reseller_price),photo:null});
 photoInput.current?.form?.scrollIntoView({block:'nearest'});
}
function deleteProduct(product:Product){
 if(!window.confirm(`Hapus produk ${product.name} (${product.sku})?`))return;
 setDeleteError('');
 setDeleting(product.id);
 router.delete(`/produk/${product.id}`,{
  preserveScroll:true,
  onError:errors=>setDeleteError(errors.product??'Produk gagal dihapus.'),
  onSuccess:()=>{if(editing?.id===product.id)clearForm();},
  onFinish:()=>setDeleting(null),
 });
}
const shown=products.filter(p=>`${p.sku} ${p.name} ${p.category} ${p.color} ${p.size}`.toLowerCase().includes(query.toLowerCase()));
const {rows, pagination} = usePagination(shown);

return <Layout title="Produk & SKU" subtitle="Satu identitas untuk setiap kombinasi motif, warna, dan ukuran."><div className="row g-4"><div className={canEdit?"col-xl-8":"col-12"}><section className="panel"><div className="panel-heading"><h2>Katalog produk <span className="count">{products.length}</span></h2></div>{deleteError&&<div role="alert" className="alert alert-danger">{deleteError}</div>}<input aria-label="Cari produk" className="form-control mb-3" placeholder="Cari SKU, kategori, motif, warna, atau ukuran…" value={query} onChange={e=>{setQuery(e.target.value); pagination.setPage(1);}}/>{shown.length===0?<Empty text="Produk tidak ditemukan."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Foto</th><th>SKU / Produk</th><th>Varian</th><th>Harga per pcs</th><th>Gudang</th>{canManageStock&&<th>Aksi</th>}</tr></thead><tbody>{rows.map(p=><tr key={p.id}><td><ProductPhoto product={p}/></td><td><code>{p.sku}</code><div className="fw-semibold">{p.name}</div><small className="text-muted">{p.category}</small></td><td>{p.color}<br/><span className="soft-badge">{p.size}</span></td><td className="text-nowrap">{(Object.entries(customerTiers) as [CustomerTier,string][]).map(([tier,label])=><div key={tier}>{label} <strong>{money(productPrice(p,tier))}</strong></div>)}</td><td>{p.warehouse_stock??0} pcs</td>{canManageStock&&<td><div className="d-flex flex-wrap gap-1">
<button type="button" className="btn btn-sm btn-outline-success" disabled={f.processing||preparingPhoto||deleting!==null} onClick={()=>{setStockEditing(p);stockForm.setData({quantity:String(p.warehouse_stock??0),notes:''});stockForm.clearErrors();}}>Atur stok</button>
{canEdit&&<button type="button" className="btn btn-sm btn-outline-primary" disabled={f.processing||preparingPhoto||deleting!==null} onClick={()=>editProduct(p)}>Edit</button>}
{canDelete&&<button type="button" className="btn btn-sm btn-outline-danger" disabled={f.processing||preparingPhoto||deleting!==null} onClick={()=>deleteProduct(p)}>Hapus</button>}
</div></td>}</tr>)}</tbody></table></div>}
<TablePagination {...pagination} label="Halaman katalog produk" unit="produk"/>
</section></div>{canEdit&&<div className="col-xl-4"><form className="panel" onSubmit={e=>{e.preventDefault();if(preparingPhoto)return;if(editing){
 f.transform(data=>({...data,_method:'PATCH'}));
 f.post(`/produk/${editing.id}`,{forceFormData:true,preserveScroll:true,onSuccess:clearForm});
}else{
 f.transform(data=>data);
 f.post('/produk',{forceFormData:true,preserveScroll:true,onSuccess:clearForm});
}}}><div className="panel-heading"><h2>{editing?'Edit produk':'Tambah produk'}</h2>{editing&&<button type="button" className="btn btn-sm btn-outline-secondary" disabled={f.processing||preparingPhoto} onClick={clearForm}>Batal</button>}</div><Errors errors={f.errors}/><Field label="SKU" value={f.data.sku} onChange={v=>f.setData('sku',v)} placeholder={f.data.category==='Mukenah'?'PF-MK-01-M001-HJA':f.data.category==='Gamis'?'PF-GM-01-M001-HJA-AS':'PF-PJ-02-M001-HJA-AS'}/><Select label="Kategori" value={f.data.category} options={Object.keys(defaultPrices)} onChange={category=>f.setData(data=>({...data,category,
 size:category==='Mukenah'?withoutSize:data.size===withoutSize?clothingSizes[0]:data.size,
 ...(editing?{}:formPrices(defaultPrices[category]))}))}/><Field label="Asal konveksi" value={f.data.supplier} onChange={v=>f.setData('supplier',v)}/><Field label="Nama / motif" value={f.data.name} onChange={v=>f.setData('name',v)}/><Field label="Warna" value={f.data.color} onChange={v=>f.setData('color',v)}/>{f.data.category!=='Mukenah'&&<Select label="Ukuran" value={f.data.size} options={clothingSizes} onChange={v=>f.setData('size',v)}/>}<Field label="Harga Member (Rp)" value={f.data.member_price} onChange={v=>f.setData('member_price',v)} type="number"/>
<Field label="Harga Reseller (Rp)" value={f.data.reseller_price} onChange={v=>f.setData('reseller_price',v)} type="number"/>
<Field label="Harga Umum · Toko / Marketplace (Rp)" value={f.data.selling_price} onChange={v=>f.setData('selling_price',v)} type="number"/><div className="mb-3">
<label className="form-label" htmlFor="product-photo">{editing?'Ganti foto (opsional)':'Foto produk (opsional)'}</label>
<input id="product-photo" ref={photoInput} className="form-control" type="file" accept="image/jpeg,image/png,image/webp"
 aria-describedby="product-photo-help" disabled={preparingPhoto||f.processing} onChange={event=>void selectPhoto(event.currentTarget)}/>
<small id="product-photo-help" className="text-muted">JPG, PNG, atau WebP. Foto di atas 2 MB diperkecil otomatis.</small>
{preparingPhoto&&<p role="status" className="small text-muted mt-2 mb-0">Memperkecil foto…</p>}
{preview?<img className="product-photo mt-2" src={preview} alt="Pratinjau foto produk"/>:editing&&<div className="mt-2"><ProductPhoto product={editing}/></div>}
</div><button className="btn btn-primary w-100" disabled={f.processing||preparingPhoto||deleting!==null}>{editing?'Simpan perubahan':'Simpan produk'}</button></form></div>}</div>
{stockEditing&&<div className="modal d-block" role="presentation" style={{background:'rgba(20, 30, 40, .5)',zIndex:1050}} onMouseDown={event=>{if(event.target===event.currentTarget)setStockEditing(null);}}><section className="modal-dialog modal-dialog-centered" role="dialog" aria-modal="true" aria-labelledby="product-stock-title"><form className="modal-content" onSubmit={event=>{event.preventDefault();stockForm.patch(`/produk/${stockEditing.id}/stok`,{preserveScroll:true,onSuccess:()=>setStockEditing(null)});}}><div className="modal-header"><div><h2 className="modal-title fs-5" id="product-stock-title">Atur stok gudang</h2><small className="text-muted">{stockEditing.sku} · {stockEditing.name}</small></div><button type="button" className="btn-close" aria-label="Tutup" onClick={()=>setStockEditing(null)}/></div><div className="modal-body"><label className="form-label w-100">Jumlah stok baru (pcs)<input autoFocus className={`form-control mt-1 ${stockForm.errors.quantity?'is-invalid':''}`} type="number" min="0" max="1000000" step="1" required value={stockForm.data.quantity} onChange={event=>stockForm.setData('quantity',event.target.value)}/>{stockForm.errors.quantity&&<div className="invalid-feedback">{stockForm.errors.quantity}</div>}</label><label className="form-label w-100 mt-2">Alasan perubahan<textarea className={`form-control mt-1 ${stockForm.errors.notes?'is-invalid':''}`} maxLength={1000} rows={3} required value={stockForm.data.notes} onChange={event=>stockForm.setData('notes',event.target.value)} placeholder="Contoh: stok masuk atau hasil hitung fisik"/>{stockForm.errors.notes&&<div className="invalid-feedback">{stockForm.errors.notes}</div>}</label><p className="small text-muted mb-0">Isi jumlah akhir. Gunakan 0 untuk mengosongkan stok gudang; perubahan tetap tercatat di riwayat persediaan.</p></div><div className="modal-footer"><button type="button" className="btn btn-outline-secondary" onClick={()=>setStockEditing(null)}>Batal</button><button type="submit" className="btn btn-primary" disabled={stockForm.processing}>{stockForm.processing?'Menyimpan…':'Simpan stok'}</button></div></form></section></div>}
</Layout>}
export function Field({label,value,onChange,type='text',placeholder}:{label:string;value:string;onChange:(v:string)=>void;type?:string;placeholder?:string}){return <label className="form-label d-block mb-3">{label}<input className="form-control mt-1" required type={type} min={type==='number'?'0':undefined} step={type==='number'?'0.01':undefined} value={value} placeholder={placeholder} onChange={e=>onChange(e.target.value)}/></label>}
export function Select({label,value,options,onChange}:{label:string;value:string;options:string[];onChange:(v:string)=>void}){return <label className="form-label d-block mb-3">{label}<select className="form-select mt-1" value={value} onChange={e=>onChange(e.target.value)}>{options.map(v=><option key={v}>{v}</option>)}</select></label>}
