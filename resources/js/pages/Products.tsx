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
 selling_price:String(prices.selling_price),member_price:String(prices.member_price),reseller_price:String(prices.reseller_price),
});

export default function Products({products,defaultPrices}:{products:Product[];defaultPrices:Record<string,Prices>}){const role=useUserRole();const canEdit=role==='master_admin'||role==='admin';const canDelete=role==='master_admin';const [query,setQuery]=useState('');const f=useForm({sku:'',category:'Pajamas',supplier:'',name:'',color:'',size:'All Size',...formPrices(defaultPrices.Pajamas),photo:null as File|null});
const [editing,setEditing]=useState<Product|null>(null);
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
const shown=products.filter(p=>`${p.sku} ${p.name} ${p.color} ${p.size}`.toLowerCase().includes(query.toLowerCase()));return <Layout title="Produk & SKU" subtitle="Satu identitas untuk setiap kombinasi motif, warna, dan ukuran."><div className="row g-4"><div className={canEdit?"col-xl-8":"col-12"}><section className="panel"><div className="panel-heading"><h2>Katalog produk <span className="count">{products.length}</span></h2></div>{deleteError&&<div role="alert" className="alert alert-danger">{deleteError}</div>}<input aria-label="Cari produk" className="form-control mb-3" placeholder="Cari SKU, motif, warna, atau ukuran…" value={query} onChange={e=>setQuery(e.target.value)}/>{shown.length===0?<Empty text="Produk tidak ditemukan. Tambahkan SKU pertama Anda."/>:<div className="table-responsive"><table className="table"><thead><tr><th>Foto</th><th>SKU / Produk</th><th>Varian</th><th>Konveksi</th><th>Harga per pcs</th><th>Gudang</th>{canEdit&&<th>Aksi</th>}</tr></thead><tbody>{shown.map(p=><tr key={p.id}><td><ProductPhoto product={p}/></td><td><code>{p.sku}</code><div className="fw-semibold">{p.name}</div><small className="text-muted">{p.category}</small></td><td>{p.color}<br/><span className="soft-badge">{p.size}</span></td><td>{p.supplier}</td><td className="text-nowrap">{(Object.entries(customerTiers) as [CustomerTier,string][]).map(([tier,label])=><div key={tier}>{label} <strong>{money(productPrice(p,tier))}</strong></div>)}</td><td>{p.warehouse_stock??0} pcs</td>{canEdit&&<td><div className="d-flex flex-wrap gap-1">
<button type="button" className="btn btn-sm btn-outline-primary" disabled={f.processing||preparingPhoto||deleting!==null} onClick={()=>editProduct(p)}>Edit</button>
{canDelete&&<button type="button" className="btn btn-sm btn-outline-danger" disabled={f.processing||preparingPhoto||deleting!==null} onClick={()=>deleteProduct(p)}>Hapus</button>}
</div></td>}</tr>)}</tbody></table></div>}</section></div>{canEdit&&<div className="col-xl-4"><form className="panel" onSubmit={e=>{e.preventDefault();if(preparingPhoto)return;if(editing){
 f.transform(data=>({...data,_method:'PATCH'}));
 f.post(`/produk/${editing.id}`,{forceFormData:true,preserveScroll:true,onSuccess:clearForm});
}else{
 f.transform(data=>data);
 f.post('/produk',{forceFormData:true,preserveScroll:true,onSuccess:clearForm});
}}}><div className="panel-heading"><h2>{editing?'Edit produk':'Tambah produk'}</h2>{editing&&<button type="button" className="btn btn-sm btn-outline-secondary" disabled={f.processing||preparingPhoto} onClick={clearForm}>Batal</button>}</div><Errors errors={f.errors}/><Field label="SKU" value={f.data.sku} onChange={v=>f.setData('sku',v)} placeholder="PF-PJ-02-M001-HJA-AS"/><Select label="Kategori" value={f.data.category} options={Object.keys(defaultPrices)} onChange={category=>f.setData(data=>({...data,category,...(editing?{}:formPrices(defaultPrices[category]))}))}/><Field label="Asal konveksi" value={f.data.supplier} onChange={v=>f.setData('supplier',v)}/><Field label="Nama / motif" value={f.data.name} onChange={v=>f.setData('name',v)}/><Field label="Warna" value={f.data.color} onChange={v=>f.setData('color',v)}/><Select label="Ukuran" value={f.data.size} options={['All Size','Big Size']} onChange={v=>f.setData('size',v)}/><Field label="Harga Member (Rp)" value={f.data.member_price} onChange={v=>f.setData('member_price',v)} type="number"/>
<Field label="Harga Reseller (Rp)" value={f.data.reseller_price} onChange={v=>f.setData('reseller_price',v)} type="number"/>
<Field label="Harga Umum · Toko / Marketplace (Rp)" value={f.data.selling_price} onChange={v=>f.setData('selling_price',v)} type="number"/><div className="mb-3">
<label className="form-label" htmlFor="product-photo">{editing?'Ganti foto (opsional)':'Foto produk (opsional)'}</label>
<input id="product-photo" ref={photoInput} className="form-control" type="file" accept="image/jpeg,image/png,image/webp"
 aria-describedby="product-photo-help" disabled={preparingPhoto||f.processing} onChange={event=>void selectPhoto(event.currentTarget)}/>
<small id="product-photo-help" className="text-muted">JPG, PNG, atau WebP. Foto di atas 2 MB diperkecil otomatis.</small>
{preparingPhoto&&<p role="status" className="small text-muted mt-2 mb-0">Memperkecil foto…</p>}
{preview?<img className="product-photo mt-2" src={preview} alt="Pratinjau foto produk"/>:editing&&<div className="mt-2"><ProductPhoto product={editing}/></div>}
</div><button className="btn btn-primary w-100" disabled={f.processing||preparingPhoto||deleting!==null}>{editing?'Simpan perubahan':'Simpan produk'}</button></form></div>}</div></Layout>}
export function Field({label,value,onChange,type='text',placeholder}:{label:string;value:string;onChange:(v:string)=>void;type?:string;placeholder?:string}){return <label className="form-label d-block mb-3">{label}<input className="form-control mt-1" required type={type} min={type==='number'?'0':undefined} step={type==='number'?'0.01':undefined} value={value} placeholder={placeholder} onChange={e=>onChange(e.target.value)}/></label>}
export function Select({label,value,options,onChange}:{label:string;value:string;options:string[];onChange:(v:string)=>void}){return <label className="form-label d-block mb-3">{label}<select className="form-select mt-1" value={value} onChange={e=>onChange(e.target.value)}>{options.map(v=><option key={v}>{v}</option>)}</select></label>}
