import {catalogCategories as categoryLabels, catalogSizes as sizeLabels, withoutSize} from '../catalog';
import ActivityCalendar, {type Calendar} from '../components/ActivityCalendar';
import TablePagination, {usePagination} from '../components/TablePagination';
import {useState} from 'react';
import {createPortal} from 'react-dom';
import {Link, router, usePoll} from '@inertiajs/react';
import Layout, {Empty, useUserRole} from '../components/Layout';
import ProductPhoto from '../components/ProductPhoto';
import type {Product} from '../types';

type Balance = {id: number; product: Product; location: {name: string; type: string}; quantity: number};
type Movement = {id: number; sku: string; name: string; location: string; quantity: number; number: string; occurred_at: string};

const number = new Intl.NumberFormat('id-ID');
const pieces = (value: number) => `${number.format(value)} pcs`;
const canonicalLabel = (value: string, labels: string[]) => {
    const normalized = value.normalize('NFKC').replace(/[\u200B-\u200D\uFEFF]/g, '').trim().replace(/\s+/g, ' ').toLocaleLowerCase('id-ID');
    return labels.find(label => label.toLocaleLowerCase('id-ID') === normalized) ?? value.normalize('NFKC').trim();
};

export default function Inventory({balances, movements, calendar}: {calendar: Calendar; balances: Balance[]; movements: Movement[]}) {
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
    const {rows, pagination} = usePagination(shown);

    return (
        <Layout title="Stok Prodak" subtitle="Posisi stok saat ini dan jejak pergerakan barang.">
            <MovementHistory key={calendar.date} movements={movements} calendar={calendar}/>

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
                                {sizes.map(size => <td key={size} className="text-end text-nowrap">{(category === 'Mukenah') !== (size === withoutSize) ? '—' : pieces(quantities?.get(size) ?? 0)}</td>)}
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
                        <select className="form-select mt-1" disabled={categoryFilter === 'Mukenah'} value={sizeFilter} onChange={event => { setSizeFilter(event.target.value); pagination.setPage(1); }}>
                            <option value="">Semua ukuran</option>
                            {sizes.filter(size => !categoryFilter || (categoryFilter === "Mukenah") === (size === withoutSize)).map(size => <option key={size}>{size}</option>)}
                        </select>
                    </label>
                    <label className="form-label mb-0">Kategori
                        <select className="form-select mt-1" value={categoryFilter} onChange={event => { setCategoryFilter(event.target.value); setSizeFilter(event.target.value === 'Mukenah' ? withoutSize : ''); pagination.setPage(1); }}>
                            <option value="">Semua kategori</option>
                            {categories.map(category => <option key={category}>{category}</option>)}
                        </select>
                    </label>
                </div>
                {shown.length === 0 ? <Empty text={balances.length === 0 ? 'Stok masih kosong.' : 'Tidak ada stok yang cocok dengan filter.'}/> :
                    <div className="table-responsive"><table className="table">
                        <thead><tr><th>Foto</th><th>SKU / Produk</th><th>Ukuran</th><th>Lokasi</th><th>Kondisi</th><th>Jumlah</th></tr></thead>
                        <tbody>{rows.map(balance => <tr key={balance.id}>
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
                <TablePagination {...pagination} label="Halaman stok per lokasi" unit="baris"/>
            </section>

        </Layout>
    );
}

const movementDate = new Intl.DateTimeFormat('id-ID', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'});

function MovementHistory({movements, calendar}: {movements: Movement[]; calendar: Calendar}) {
    usePoll(15000, {only: ['calendar', 'movements', 'balances']});
    const {today} = calendar;
    const selected = new Date(calendar.date);
    const label = movementDate.format(selected);
    const choose = (day: string) => router.get('/stok', day === today ? {} : {date: day}, {
        only: ['calendar', 'movements'], preserveScroll: true, preserveState: true, replace: true,
    });
    const incoming = movements.reduce((sum, m) => sum + Math.max(m.quantity, 0), 0);
    const outgoing = movements.reduce((sum, m) => sum + Math.max(-m.quantity, 0), 0);
    const stats = [
        ['Masuk', pieces(incoming), 'arrow-down-left', 'success'],
        ['Keluar', pieces(outgoing), 'arrow-up-right', 'danger'],
        ['Selisih', (incoming > outgoing ? '+' : '') + pieces(incoming - outgoing), 'plus-slash-minus', 'primary'],
    ];
    const [query, setQuery] = useState('');
    const [direction, setDirection] = useState('');
    const search = query.trim().toLowerCase();
    const filtered = movements.filter(m =>
        (!direction || (direction === 'in' ? m.quantity > 0 : m.quantity < 0)) &&
        [m.name, m.sku, m.location, m.number].some(value => value.toLowerCase().includes(search))
    );
    const {rows, pagination} = usePagination(filtered, 5);

    return (
        <section className="panel mb-4" aria-labelledby="movement-title">
            <div className="panel-heading flex-wrap gap-2">
                <div>
                    <h2 id="movement-title">Kartu pergerakan stok</h2>
                    <small className="text-muted">Pembaruan otomatis tiap 15 detik · Terakhir {calendar.updated} WIB</small>
                </div>
                <button className="btn btn-primary btn-sm" onClick={() => window.print()}>
                    <i className="bi bi-printer me-2"/>Cetak laporan harian / PDF
                </button>
            </div>
            <div className="ledger-layout">
                <ActivityCalendar calendar={calendar} choose={choose} unit="pergerakan"/>
                <div>
                    <div className="d-flex justify-content-between mb-2"><strong>{label}</strong><span className="text-muted">{movements.length} pergerakan</span></div>
                    <div className="ledger-stats mb-3">
                        {stats.map(([name, value, icon, tone]) => <div key={name} className={`rounded-3 bg-${tone}-subtle text-${tone}-emphasis`}>
                            <small><i className={`bi bi-${icon} me-1`}/>{name}</small><strong className="d-block">{value}</strong>
                        </div>)}
                    </div>
                    <div className="mb-3">
                        <div className="d-flex flex-wrap gap-2 align-items-center">
                            <input type="search" className="form-control w-auto flex-grow-1" aria-label="Cari produk, SKU, lokasi, atau dokumen"
                                placeholder="Cari produk, SKU, lokasi, dokumen" value={query}
                                onChange={event => { setQuery(event.target.value); pagination.setPage(1); }}/>
                            <div className="btn-group" role="group" aria-label="Arah pergerakan stok">
                                {[['', 'Semua'], ['in', 'Masuk'], ['out', 'Keluar']].map(([value, label]) =>
                                    <button key={value} type="button" aria-pressed={direction === value}
                                        className={`btn btn-sm btn-outline-primary ${direction === value ? 'active' : ''}`}
                                        onClick={() => { setDirection(value); pagination.setPage(1); }}>{label}</button>
                                )}
                            </div>
                        </div>
                    </div>
                    {rows.length === 0 ? <Empty text={movements.length ? 'Tidak ada pergerakan yang cocok.' : 'Tidak ada pergerakan pada tanggal ini.'}/> :
                        <ol className="list-unstyled mb-0">
                            {rows.map(m => {
                                const incoming = m.quantity > 0;
                                const tone = incoming ? 'success' : 'danger';
                                return (
                                    <li key={m.id} className="stock-event border-top">
                                        <div className="d-flex gap-2 align-items-center">
                                            <i aria-hidden="true" className={`bi bi-arrow-${incoming ? 'down-left' : 'up-right'}-circle-fill text-${tone} fs-5`}/>
                                            <div>
                                                <strong>{m.name}</strong>
                                                <small className="d-block text-muted">{m.sku}</small>
                                            </div>
                                        </div>
                                        <div className="stock-event-details">
                                            <span><i className="bi bi-geo-alt me-1" aria-hidden="true"/>{m.location}</span>
                                            <small className="d-block text-muted">{m.number}</small>
                                        </div>
                                        <div className="text-end">
                                            <span className={`d-inline-block rounded-pill px-2 py-1 fw-semibold small text-${tone}-emphasis bg-${tone}-subtle`}>
                                                {incoming ? 'Masuk +' : 'Keluar −'}{pieces(Math.abs(m.quantity))}
                                            </span>
                                            <time className="d-block small text-muted mt-1" dateTime={m.occurred_at}>{movementDate.format(new Date(m.occurred_at))}</time>
                                        </div>
                                    </li>
                                );
                            })}
                        </ol>}
                    <TablePagination {...pagination} label="Halaman riwayat pergerakan stok" unit="pergerakan"/>
                </div>
            </div>
            {createPortal(<article className="ledger-print">
                <header className="ledger-print-header">
                    <img src="/images/logo-pertiwi.png" alt="Pertiwi Fashion"/>
                    <div>
                        <h2>Laporan pergerakan stok · {label}</h2>
                        <p>Semua lokasi · {movements.length} pergerakan · Data per {calendar.updated} WIB</p>
                    </div>
                </header>
                <p>{stats.map(([name, value]) => name + ' ' + value).join('   |   ')}</p>
                <table>
                    <thead><tr><th>Produk / SKU</th><th>Lokasi</th><th>Dokumen</th><th>Masuk (pcs)</th><th>Keluar (pcs)</th></tr></thead>
                    <tbody>{movements.map(m => <tr key={m.id}>
                        <td>{m.name}<br/>{m.sku}</td><td>{m.location}</td><td>{m.number}</td>
                        <td>{m.quantity > 0 ? m.quantity : '–'}</td><td>{m.quantity < 0 ? -m.quantity : '–'}</td>
                    </tr>)}
                    <tr><th colSpan={3}>Total</th><th>{incoming}</th><th>{outgoing}</th></tr></tbody>
                </table>
            </article>, document.body)}
        </section>
    );
}
