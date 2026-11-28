import {useState} from 'react';
import {Link} from '@inertiajs/react';
import Layout, {Empty, useUserRole} from '../components/Layout';
import ProductPhoto from '../components/ProductPhoto';
import type {Product} from '../types';

type Balance = {id: number; product: Product; location: {name: string; type: string}; quantity: number};
type Movement = {id: number; sku: string; name: string; location: string; quantity: number; number: string; occurred_at: string};

const number = new Intl.NumberFormat('id-ID');
const pieces = (value: number) => `${number.format(value)} pcs`;
const categoryLabels = ['Pajamas', 'One Set', 'Daster'];
const sizeLabels = ['All Size', 'Big Size'];
const canonicalLabel = (value: string, labels: string[]) => {
    const normalized = value.normalize('NFKC').replace(/[\u200B-\u200D\uFEFF]/g, '').trim().replace(/\s+/g, ' ').toLocaleLowerCase('id-ID');
    return labels.find(label => label.toLocaleLowerCase('id-ID') === normalized) ?? value.normalize('NFKC').trim();
};

export default function Inventory({balances, movements}: {balances: Balance[]; movements: Movement[]}) {
    const role = useUserRole();
    const [scope, setScope] = useState('');
    const [sizeFilter, setSizeFilter] = useState('');
    const [categoryFilter, setCategoryFilter] = useState('');

    const categories = [...new Set([...categoryLabels, ...balances.map(({product}) => canonicalLabel(product.category, categoryLabels))])];
    const sizes = [...new Set([...sizeLabels, ...balances.map(({product}) => canonicalLabel(product.size, sizeLabels))])];
    const available = balances.filter(({location}) => {
        if (location.type === 'quarantine') return false;
        if (scope === 'warehouse') return location.type === 'warehouse';
        if (scope === 'consignment') return location.type === 'consignment';
        return true;
    });
    const quantitiesByCategory = new Map<string, Map<string, number>>();
    const totalsBySize = new Map<string, number>();
    let total = 0;

    for (const {product, quantity} of available) {
        const category = canonicalLabel(product.category, categoryLabels);
        const size = canonicalLabel(product.size, sizeLabels);
        const quantities = quantitiesByCategory.get(category) ?? new Map<string, number>();
        quantities.set(size, (quantities.get(size) ?? 0) + quantity);
        quantitiesByCategory.set(category, quantities);
        totalsBySize.set(size, (totalsBySize.get(size) ?? 0) + quantity);
        total += quantity;
    }

    const shown = balances.filter(({product}) =>
        (!sizeFilter || canonicalLabel(product.size, sizeLabels) === sizeFilter)
        && (!categoryFilter || canonicalLabel(product.category, categoryLabels) === categoryFilter));

    return (
        <Layout title="Persediaan" subtitle="Posisi stok saat ini dan jejak pergerakan barang.">
            <section className="panel mb-4">
                <div className="panel-heading">
                    <div>
                        <h2>Rekap barang tersedia</h2>
                        <p className="small text-muted mb-0 mt-1">Jumlah semua motif yang layak jual di lokasi rekap.</p>
                    </div>
                    <label className="form-label mb-0">Lokasi rekap
                        <select className="form-select mt-1" value={scope} onChange={event => setScope(event.target.value)}>
                            <option value="">Gudang dan titipan</option>
                            <option value="warehouse">Gudang saja</option>
                            <option value="consignment">Titipan saja</option>
                        </select>
                    </label>
                </div>
                <div className="table-responsive">
                    <table className="table" aria-label="Jumlah barang tersedia per kategori dan ukuran">
                        <thead><tr>
                            <th scope="col">Kategori</th>
                            {sizes.map(size => <th key={size} scope="col" className="text-end">{size}</th>)}
                            <th scope="col" className="text-end">Total kategori</th>
                        </tr></thead>
                        <tbody>{categories.map(category => {
                            const quantities = quantitiesByCategory.get(category);
                            const categoryTotal = sizes.reduce((sum, size) => sum + (quantities?.get(size) ?? 0), 0);
                            return <tr key={category}>
                                <th scope="row">{category}</th>
                                {sizes.map(size => <td key={size} className="text-end text-nowrap">{pieces(quantities?.get(size) ?? 0)}</td>)}
                                <td className="fw-semibold text-end text-nowrap">{pieces(categoryTotal)}</td>
                            </tr>;
                        })}</tbody>
                        <tfoot className="table-primary"><tr>
                            <th scope="row">Total keseluruhan</th>
                            {sizes.map(size => <td key={size} className="fw-bold text-end text-nowrap">{pieces(totalsBySize.get(size) ?? 0)}</td>)}
                            <td className="fw-bold text-end text-nowrap">{pieces(total)}</td>
                        </tr></tfoot>
                    </table>
                </div>
            </section>

            <section className="panel">
                <div className="panel-heading">
                    <h2>Stok per lokasi</h2>
                    {role !== 'cashier' && <Link href="/transaksi" className="btn btn-primary btn-sm">Catat pergerakan</Link>}
                </div>
                <div className="d-flex flex-wrap gap-3 mb-3">
                    <label className="form-label mb-0">Ukuran
                        <select className="form-select mt-1" value={sizeFilter} onChange={event => setSizeFilter(event.target.value)}>
                            <option value="">Semua ukuran</option>
                            {sizes.map(size => <option key={size}>{size}</option>)}
                        </select>
                    </label>
                    <label className="form-label mb-0">Kategori
                        <select className="form-select mt-1" value={categoryFilter} onChange={event => setCategoryFilter(event.target.value)}>
                            <option value="">Semua kategori</option>
                            {categories.map(category => <option key={category}>{category}</option>)}
                        </select>
                    </label>
                </div>
                {shown.length === 0 ? <Empty text={balances.length === 0 ? 'Stok masih kosong.' : 'Tidak ada stok yang cocok dengan filter.'}/> :
                    <div className="table-responsive"><table className="table">
                        <thead><tr><th>Foto</th><th>SKU / Produk</th><th>Ukuran</th><th>Lokasi</th><th>Kondisi</th><th>Jumlah</th></tr></thead>
                        <tbody>{shown.map(balance => <tr key={balance.id}>
                            <td><ProductPhoto product={balance.product}/></td>
                            <td><code>{balance.product.sku}</code><div>{balance.product.name}</div><small className="text-muted">{balance.product.color}</small></td>
                            <td>{canonicalLabel(balance.product.size, sizeLabels)}</td>
                            <td>{balance.location.name}</td>
                            <td><span className={`soft-badge ${balance.location.type === 'quarantine' ? 'warning' : ''}`}>
                                {balance.location.type === 'quarantine' ? 'Perlu pemeriksaan' : 'Layak jual'}
                            </span></td>
                            <td className="fw-bold">{pieces(balance.quantity)}</td>
                        </tr>)}</tbody>
                    </table></div>}
            </section>

            <section className="panel mt-4">
                <div className="panel-heading"><h2>Kartu pergerakan stok</h2><small className="text-muted">100 pergerakan terakhir</small></div>
                {movements.length === 0 ? <Empty/> : <div className="table-responsive"><table className="table">
                    <thead><tr><th>Tanggal</th><th>SKU</th><th>Lokasi</th><th>Perubahan</th><th>Dokumen</th></tr></thead>
                    <tbody>{movements.map(movement => <tr key={movement.id}>
                        <td>{movement.occurred_at}</td><td>{movement.sku}</td><td>{movement.location}</td>
                        <td className={movement.quantity > 0 ? 'text-success fw-bold' : 'text-danger fw-bold'}>
                            {movement.quantity > 0 ? '+' : ''}{movement.quantity}
                        </td>
                        <td className="small">{movement.number}</td>
                    </tr>)}</tbody>
                </table></div>}
            </section>
        </Layout>
    );
}
