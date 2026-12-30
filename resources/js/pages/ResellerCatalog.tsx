import {useState} from 'react';
import {flushSync} from 'react-dom';
import Thumbnail, {loadThumbnail} from '../components/Thumbnail';
import {useTablePages} from '../components/TablePagination';
import {Head} from '@inertiajs/react';
import type {Product} from '../types';
import {money} from '../types';

export default function ResellerCatalog({products}:{products:Product[]}) {
    const pages = useTablePages(products, 'Katalog reseller');
    const [printing, setPrinting] = useState(false);
    const empty = <span className="catalog-photo-empty" aria-label="Foto belum tersedia"><i className="bi bi-image"/></span>;
    const printCatalog = async (saveAsPdf = false) => {
        if (printing) return;
        flushSync(() => setPrinting(true));
        const table = document.querySelector('.catalog-table');
        const photos = Array.from(document.querySelectorAll<HTMLImageElement>('.catalog-photo'));
        await Promise.all(photos.map(loadThumbnail));
        if (!table?.isConnected) return;

        const originalTitle = document.title;
        const restore = () => {
            if (saveAsPdf) document.title = originalTitle;
            setPrinting(false);
        };
        window.addEventListener('afterprint', restore, {once: true});
        if (saveAsPdf) document.title = 'Katalog-Reseller';
        window.print();
    };

    return <main className="catalog-page">
        <Head title="Katalog reseller"/>
        <div className="catalog-toolbar"><a className="btn btn-outline-secondary" href="/reseller">Kembali</a><div className="d-flex gap-2"><button disabled={printing} className="btn btn-outline-primary" onClick={()=>void printCatalog(true)}><i className="bi bi-file-earmark-pdf me-2"/>Simpan PDF</button><button disabled={printing} className="btn btn-primary" onClick={()=>void printCatalog()}><i className="bi bi-printer me-2"/>Cetak katalog</button></div></div>
        <header className="catalog-header"><img className="catalog-logo" src="/images/logo-pertiwi.png" alt="Pertiwi Fashion"/><div className="catalog-heading"><h1>PERTIWI POS · Katalog Reseller</h1><p>Isi jumlah yang ingin diambil pada setiap SKU / ukuran. Harga menggunakan harga reseller.</p></div><div className="catalog-customer"><span>Nama reseller</span><i/><span>WhatsApp</span><i/></div></header>
        <table className="catalog-table"><thead><tr><th>Foto</th><th>SKU</th><th>Produk / motif</th><th>Warna</th><th>Ukuran</th><th>Stok tersedia</th><th>Harga reseller</th><th>Qty ambil</th><th>Subtotal</th></tr></thead>
            <tbody>{products.map((product, index) => <tr className={pages.rowClass(index)} key={product.id}><td className="catalog-photo-cell">{(printing || !pages.rowClass(index)) && product.thumbnail_url
                ? <Thumbnail key={product.thumbnail_url} className="catalog-photo" url={product.thumbnail_url}
                    alt={`Foto ${product.name} ${product.color}`} fallback={empty}/>
                : empty}</td><td>{product.sku}</td><td><strong>{product.name}</strong><small>{product.category}</small></td><td>{product.color}</td><td>{product.size}</td><td className="text-end"><strong>{Number(product.warehouse_stock??0).toLocaleString('id-ID')} Pcs</strong></td><td className="text-end">{money(product.reseller_price)}</td><td className="catalog-blank"/><td className="catalog-blank"/></tr>)}</tbody>
        </table>
            {pages.controls}
        <section className="catalog-summary"><div><span>Total qty</span><i/></div><div><span>Total pengambilan</span><i/></div></section>
        <section className="catalog-terms"><h2>Kesepakatan awal</h2><div><span>Skema</span><label>□ Titip jual / konsinyasi　 □ Beli putus</label></div><div><span>Cara pembayaran</span><label>□ Tunai　 □ Transfer　 □ Lainnya: ___________________</label></div><div><span>Jadwal setoran</span><label>□ Hari: __________　 □ Tanggal: __________　 □ Tiap bulan: tanggal ____　 □ Lunas langsung</label></div><div><span>Tanggal pengambilan</span><i/></div><div><span>Batas tanggal retur</span><i/></div><div><span>Nilai retur setelah lunas</span><label>□ Refund　 □ Saldo/kredit　 □ Sesuai kesepakatan tertulis</label></div></section>
        <footer className="catalog-signatures"><div>Calon reseller<br/><i/></div><div>Petugas kasir<br/><i/></div></footer>
    </main>;
}
