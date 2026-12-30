import Thumbnail from '../components/Thumbnail';
import {useEffect, useRef, useState} from 'react';
import {router, useForm, usePoll} from '@inertiajs/react';
import Layout, {Empty, Errors} from '../components/Layout';
import TablePagination, {usePagination} from '../components/TablePagination';
import {customerTiers, labels, money, productPrice, type CustomerTier, type Doc, type Product} from '../types';

const modes = {
    retail_sale: {label: 'Penjualan', icon: 'bi-receipt', action: 'Simpan penjualan & invoice', document: 'Invoice'},
    quotation: {label: 'Penawaran', icon: 'bi-file-earmark-text', action: 'Simpan penawaran', document: 'Penawaran'},
    purchase_order: {label: 'Purchase Order', icon: 'bi-clipboard-check', action: 'Simpan PO', document: 'PO'},
};
type Mode = keyof typeof modes;
type CartItem = {product_id: number; quantity: string};
type CashierDocument = Doc & {order_revision: number; cancelled_at: string | null};
const maxCartItems = 100;
const maxQuantity = 1000000;

function quantityLimit(product: Product, isSale: boolean) {
    return isSale ? Math.min(Number(product.warehouse_stock ?? 0), maxQuantity) : maxQuantity;
}
const channels = ['offline', 'whatsapp', 'tiktok', 'shopee', 'instagram'];
const formatDate = (date: string) => new Intl.DateTimeFormat('id-ID', {dateStyle: 'long', timeZone: 'Asia/Jakarta'})
    .format(new Date(`${date.slice(0, 10)}T00:00:00+07:00`));

function EditOrder({document, products, close}: {document: CashierDocument; products: Product[]; close: () => void}) {
    const editor = useRef<HTMLFormElement>(null);
    useEffect(() => {
        editor.current?.scrollIntoView({block: 'nearest'});
    }, []);
    const form = useForm({
        order_revision: document.order_revision,
        items: document.items.map(item => ({product_id: item.product.id, quantity: String(item.quantity)})),
    });
    const [productId, setProductId] = useState('');
    const available = products.filter(product => !form.data.items.some(item => item.product_id === product.id));

    return <form ref={editor} className="panel mt-4" onSubmit={event => {
        event.preventDefault();
        form.patch(`/transaksi/${document.id}`, {preserveScroll: true, onSuccess: close});
    }}>
        <div className="panel-heading">
            <h2>Edit pesanan</h2>
            <button type="button" className="btn btn-sm btn-outline-secondary" onClick={close} disabled={form.processing}>Tutup</button>
        </div>
        <p className="small text-muted">{document.number} · {document.customer || 'Pelanggan umum'}</p>
        <Errors errors={form.errors}/>
        <fieldset disabled={form.processing}>
            {form.data.items.map(item => {
                const product = products.find(product => product.id === item.product_id);
                return <div key={item.product_id} className="d-flex flex-wrap align-items-end gap-2 mb-3">
                    <label className="form-label mb-0">{product?.name} · {product?.sku}
                        <input className="form-control mt-1" type="number" required min={1} max={maxQuantity} step={1}
                            aria-label={`Jumlah ${product?.sku}`} value={item.quantity}
                            onChange={event => form.setData('items', form.data.items.map(line =>
                                line.product_id === item.product_id ? {...line, quantity: event.target.value} : line))}/>
                    </label>
                    <button type="button" className="btn btn-outline-danger" aria-label={`Hapus ${product?.sku}`}
                        onClick={() => form.setData('items', form.data.items.filter(line => line.product_id !== item.product_id))}>Hapus</button>
                </div>;
            })}
            <div className="d-flex flex-wrap align-items-end gap-2 mb-3">
                <label className="form-label mb-0">Produk tambahan
                    <select className="form-select mt-1" value={productId} onChange={event => setProductId(event.target.value)}>
                        <option value="">Pilih produk pengganti atau tambahan</option>
                        {available.map(product => <option key={product.id} value={product.id}>{product.name} · {product.sku}</option>)}
                    </select>
                </label>
                <button type="button" className="btn btn-outline-primary" disabled={!productId || form.data.items.length >= maxCartItems}
                    onClick={() => {
                        form.setData('items', [...form.data.items, {product_id: Number(productId), quantity: '1'}]);
                        setProductId('');
                    }}>Tambah</button>
            </div>
            {form.data.items.length === 0 && <p className="small text-muted">Tambahkan produk, atau gunakan Batal pembelian untuk membatalkan seluruh pesanan.</p>}
            <button className="btn btn-primary" disabled={form.data.items.length === 0}>Simpan perubahan</button>
        </fieldset>
    </form>;
}

export default function Cashier({products, documents, transactionDate, currentShift, savedDocumentId}: {
    products: Product[];
    documents: CashierDocument[];
    transactionDate: string;
    currentShift: string;
    savedDocumentId: number | null;
}) {
    usePoll(15000, {only: ['documents', 'transactionDate', 'currentShift']}, {keepAlive: false});
    const [query, setQuery] = useState('');
    const [category, setCategory] = useState('');
    const [editing, setEditing] = useState<CashierDocument | null>(null);
    const [cancelling, setCancelling] = useState(false);
    const [cancelErrors, setCancelErrors] = useState<Record<string, string>>({});
    const form = useForm({
        request_key: crypto.randomUUID(),
        type: 'retail_sale' as Mode,
        items: [] as CartItem[],
        customer_tier: '' as CustomerTier | '',
        customer: '',
        customer_phone: '',
        customer_address: '',
        channel: 'offline',
        payment_method: '',
        occurred_at: transactionDate,
        notes: '',
    });
    const productsById = new Map(products.map(product => [product.id, product]));
    const categories = [...new Set(products.map(product => product.category))];
    const search = query.trim().toLowerCase();
    const visible = products.filter(product => (!category || product.category === category) &&
        `${product.name} ${product.sku} ${product.color} ${product.size} ${product.category}`.toLowerCase().includes(search));
    const {rows: catalogProducts, pagination: catalogPagination} = usePagination(visible, 20);
    const isSale = form.data.type === 'retail_sale';
    const cartById = new Map(form.data.items.map(item => [item.product_id, item]));
    const lines = form.data.items.map(item => {
        const product = productsById.get(item.product_id);
        const quantity = Number(item.quantity);
        const limit = product ? quantityLimit(product, isSale) : 0;
        const unitPrice = product && form.data.customer_tier ? Number(productPrice(product, form.data.customer_tier)) : null;
        return {item, product, quantity, limit, unitPrice};
    });
    const totalQuantity = lines.reduce((total, line) => total + line.quantity, 0);
    const totalPrice = lines.reduce((total, line) => total + line.quantity * (line.unitPrice ?? 0), 0);
    const canSubmit = form.data.customer_tier !== '' && lines.length > 0 &&
        lines.every(line => Number.isInteger(line.quantity) && line.quantity >= 1 && line.quantity <= line.limit) &&
        (isSale || form.data.customer.trim() !== '');
    const saved = documents.find(document => document.id === savedDocumentId);

    function selectProduct(product: Product) {
        const limit = quantityLimit(product, isSale);
        form.clearErrors();
        form.setData(data => {
            const existing = data.items.find(item => item.product_id === product.id);
            if (!existing) {
                if (data.items.length >= maxCartItems || limit < 1) return data;
                return {...data, items: [...data.items, {product_id: product.id, quantity: '1'}]};
            }
            return {...data, items: data.items.map(item => item === existing
                ? {...item, quantity: String(Math.min(Number(item.quantity) + 1, limit))} : item)};
        });
    }

    function setQuantity(productId: number, quantity: string) {
        form.setData(data => ({...data, items: data.items.map(item => item.product_id === productId
            ? {...item, quantity} : item)}));
    }

    function switchMode(type: Mode) {
        form.clearErrors();
        form.setData(data => ({...data, type}));
    }

    return (
        <Layout title="Kasir" subtitle={formatDate(transactionDate)}>
            <div className="pos-toolbar">
            <div className="pos-modes" role="group" aria-label="Jenis dokumen">
                {(Object.entries(modes) as [Mode, typeof modes[Mode]][]).map(([key, mode]) => (
                    <button key={key} type="button" className={`pos-mode ${form.data.type === key ? 'pos-mode-active' : ''}`}
                        aria-pressed={form.data.type === key} disabled={form.processing} onClick={() => switchMode(key)}>
                        <i className={`bi ${mode.icon}`} aria-hidden="true"/> {mode.label}
                    </button>
                ))}
            </div>

                    {saved && <a className="btn btn-sm btn-outline-primary" href={`/invoice/${saved.id}`} target="_blank" rel="noreferrer">
                        <i className="bi bi-printer me-2" aria-hidden="true"/>Cetak {modes[saved.type as Mode].document.toLowerCase()} terakhir
                    </a>}
            </div>

            {form.data.type !== 'retail_sale' && <div className="info-note mb-4">
                <i className="bi bi-info-circle" aria-hidden="true"/>
                <p>{form.data.type === 'quotation'
                    ? 'Penawaran menyimpan harga dan rincian barang untuk calon pelanggan agar bisa ditinjau atau dicetak. Dokumen ini belum mengurangi stok atau mencatat penjualan.'
                    : 'Purchase Order menyimpan rincian pesanan pelanggan untuk diproses kemudian. Dokumen ini belum mengurangi stok atau mencatat penjualan; gunakan Penjualan saat pesanan sudah dibukukan.'}</p>
            </div>}

            <div className="pos-workspace">
                <section className="panel pos-catalog" aria-labelledby="pos-catalog-heading">
                    <div className="panel-heading">
                        <div><h2 id="pos-catalog-heading">Katalog produk</h2><span className="small text-muted">{visible.length} SKU · Harga {form.data.customer_tier ? customerTiers[form.data.customer_tier] : 'Umum'}</span></div>
                        <a href="#keranjang" className="btn btn-sm btn-outline-primary">
                            <i className="bi bi-basket3 me-2" aria-hidden="true"/>Keranjang · {totalQuantity} pcs
                        </a>
                    </div>
                    <div className="pos-search">
                        <i className="bi bi-search" aria-hidden="true"/>
                        <input type="search" className="form-control" aria-label="Cari produk"
                            placeholder="Cari nama, SKU, warna, atau ukuran" value={query} onChange={event => {
                                setQuery(event.target.value);
                                catalogPagination.setPage(1);
                            }}/>
                    </div>
                    <div className="pos-categories" role="group" aria-label="Kategori produk">
                        {['', ...categories].map(value => <button key={value} type="button" aria-pressed={value === category}
                            className={`btn btn-sm ${value === category ? 'btn-primary' : 'btn-outline-secondary'}`}
                            onClick={() => {
                                setCategory(value);
                                catalogPagination.setPage(1);
                            }}>{value || 'Semua produk'}</button>)}
                    </div>
                    {visible.length === 0 ? <Empty text="Produk yang dicari belum ditemukan."/> :
                        <div className="pos-products">
                            {catalogProducts.map(product => {
                                const inCart = cartById.get(product.id);
                                const limit = quantityLimit(product, isSale);
                                const unavailable = limit < 1 || Number(inCart?.quantity ?? 0) >= limit ||
                                    (!inCart && lines.length >= maxCartItems);
                                const cardPrice = productPrice(product, form.data.customer_tier || 'public');
                                return <button key={product.id} type="button" className="pos-product"
                                    data-in-cart={inCart ? 'true' : undefined} disabled={unavailable || form.processing}
                                    aria-label={`Tambah ${product.name}, ${product.sku} ke keranjang`}
                                    onClick={() => selectProduct(product)}>
                                    {product.thumbnail_url ? <Thumbnail key={product.thumbnail_url} url={product.thumbnail_url} alt=""/> :
                                        <span className="pos-photo-placeholder"><i className="bi bi-image" aria-hidden="true"/></span>}
                                    <span className="pos-product-details">
                                        <small>{product.sku}</small>
                                        <strong>{product.name}</strong>
                                        <small>{product.size} · {product.color}</small>
                                        <span className="pos-product-bottom">
                                            <b>{money(cardPrice)}</b>
                                            <small>{Number(product.warehouse_stock ?? 0)} pcs stok</small>
                                        </span>
                                        {inCart && <span className="small text-primary">{inCart.quantity || 0} pcs di keranjang</span>}
                                    </span>
                                </button>;
                            })}
                        </div>}
                    <TablePagination {...catalogPagination} label="Halaman katalog kasir" unit="produk"/>
                </section>

                <form id="keranjang" className="panel pos-checkout" onSubmit={event => {
                    event.preventDefault();
                    if (!canSubmit || form.processing) return;
                    form.post('/transaksi', {preserveScroll: true, onSuccess: () => {
                        form.setData(data => ({
                            ...data, request_key: crypto.randomUUID(), items: [],
                            customer: '', customer_phone: '', customer_address: '', customer_tier: '', notes: '', payment_method: '',
                        }));
                    }});
                }}>
                    <div className="panel-heading"><h2>Keranjang {modes[form.data.type].document.toLowerCase()}</h2><i className="bi bi-basket3" aria-hidden="true"/></div>
                    <Errors errors={form.errors}/>
                    <fieldset disabled={form.processing}>
                        <label className="form-label d-block mb-3">Kategori pelanggan
                            <select className="form-select mt-1" required value={form.data.customer_tier}
                                onChange={event => form.setData('customer_tier', event.target.value as CustomerTier | '')}>
                                <option value="">Pilih kategori pelanggan</option>
                                {Object.entries(customerTiers).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                            </select>
                        </label>
                        <label className="form-label d-block mb-3">Nama pelanggan {isSale && '(opsional)'}
                            <input className="form-control mt-1" required={!isSale} maxLength={150} value={form.data.customer}
                                onChange={event => form.setData('customer', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Nomor WhatsApp (opsional)
                            <input className="form-control mt-1" type="tel" maxLength={30} value={form.data.customer_phone}
                                onChange={event => form.setData('customer_phone', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Alamat (opsional)
                            <textarea className="form-control mt-1" rows={2} maxLength={2000} value={form.data.customer_address}
                                onChange={event => form.setData('customer_address', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Kanal penjualan
                            <select className="form-select mt-1" value={form.data.channel}
                                onChange={event => form.setData('channel', event.target.value)}>
                                {channels.map(channel => <option key={channel} value={channel}>{labels[channel]}</option>)}
                            </select>
                        </label>
                        {isSale && <label className="form-label d-block mb-3">Pembayaran
                            <select required className="form-select mt-1" value={form.data.payment_method} onChange={e=>form.setData('payment_method',e.target.value)}>
                                <option value="">Pilih pembayaran</option><option value="cash">Tunai</option><option value="transfer">Transfer</option>
                                <option value="other">Nontunai lainnya</option><option value="unpaid">Belum lunas</option>
                            </select>
                            <small className="text-muted">Hanya pembayaran tunai yang masuk setoran kas.</small>
                        </label>}
                        <div className="pos-selection">
                            {lines.length === 0 ? <div className="text-muted">Pilih produk atau motif dari katalog.</div> :
                                <ul className="pos-cart-lines list-unstyled mb-0">
                                    {lines.map(({item, product, quantity, limit, unitPrice}) => (
                                        <li key={item.product_id}>
                                            <div className="d-flex align-items-start justify-content-between gap-2">
                                                <div>
                                                    <strong>{product?.name ?? 'Produk tidak tersedia'}</strong>
                                                    {product && <div className="small text-muted">{product.sku} · {product.size} · {product.color}</div>}
                                                </div>
                                                <button type="button" aria-label={`Hapus ${product?.sku ?? 'produk'} dari keranjang`} className="btn btn-sm btn-outline-secondary"
                                                    onClick={() => form.setData(data => ({...data, items: data.items.filter(line => line.product_id !== item.product_id)}))}>
                                                    <i className="bi bi-x-lg" aria-hidden="true"/>
                                                </button>
                                            </div>
                                            <div className="d-flex justify-content-between gap-2 align-items-end mt-2">
                                                <label className="form-label mb-0">Jumlah (pcs)
                                                    <input className="form-control mt-1 pos-quantity" type="number" min={1} max={Math.max(1, limit)} required
                                                        aria-label={`Jumlah ${product?.sku ?? 'produk'} (pcs)`}
                                                        value={item.quantity} onChange={event => setQuantity(item.product_id, event.target.value)}/>
                                                </label>
                                                {unitPrice !== null && <div className="text-end">
                                                    <div className="small text-muted">{money(unitPrice)} / pcs</div>
                                                    <strong>{money(unitPrice * quantity)}</strong>
                                                </div>}
                                            </div>
                                            {isSale && quantity > limit && <p className="text-danger small mb-0 mt-2">Stok gudang tersedia {limit} pcs.</p>}
                                        </li>
                                    ))}
                                </ul>}
                        </div>
                        <details className="my-3">
                            <summary className="small">Tanggal dan catatan</summary>
                            <label className="form-label d-block mt-2">Tanggal
                                <input className="form-control mt-1" type="date" required max={transactionDate} value={form.data.occurred_at}
                                    onChange={event => form.setData('occurred_at', event.target.value)}/>
                            </label>
                            <label className="form-label d-block">Catatan (opsional)
                                <textarea className="form-control mt-1" maxLength={2000} value={form.data.notes}
                                    onChange={event => form.setData('notes', event.target.value)}/>
                            </label>
                        </details>
                        <div className="pos-total">
                            <span>Total <span className="small text-muted">· {totalQuantity} pcs</span></span>
                            <strong>{form.data.customer_tier ? money(totalPrice) : '—'}</strong>
                        </div>
                        <button className="btn btn-primary w-100" disabled={!canSubmit || form.processing}>
                            {form.processing ? 'Menyimpan…' : modes[form.data.type].action}
                        </button>
                    </fieldset>
                </form>
            </div>

            <section className="panel mt-4">
                <div className="panel-heading">
                    <div><h2>Transaksi hari ini · Shift {currentShift === 'pagi' ? 'Pagi' : 'Sore'}</h2><small className="text-muted">Diperbarui otomatis setiap 15 detik · {formatDate(transactionDate)}</small></div>

                </div>
                <Errors errors={cancelErrors}/>
                {documents.length === 0 ? <Empty text="Belum ada dokumen kasir."/> :
                    <div className="table-responsive"><table className="table">
                        <thead><tr><th>Dokumen</th><th>Pelanggan</th><th>Produk</th><th>Total</th><th>Tindakan</th></tr></thead>
                        <tbody>{documents.map(document => <tr key={document.id}>
                            <td><strong>{modes[document.type as Mode].document}</strong><div className="small text-muted">{document.number}</div>
                                {document.created_at&&<small className="d-block text-muted">{new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Jakarta'}).format(new Date(document.created_at))} WIB</small>}
                                {document.cancelled_at && <span className="badge text-bg-secondary">Dibatalkan</span>}
                            </td>
                            <td>{document.customer || '—'}</td>
                            <td>{document.items[0]?.product.name}
                                {document.items.length > 1 && <small className="d-block text-muted">+ {document.items.length - 1} SKU lainnya</small>}
                                <small className="d-block text-muted">{document.items.reduce((total, item) => total + item.quantity, 0)} pcs</small>
                            </td>
                            <td className="text-nowrap">{money(document.items.reduce((total, item) => total + item.quantity * Number(item.unit_price), 0))}</td>
                            <td><div className="d-flex flex-wrap gap-2">
                                <a href={`/invoice/${document.id}`} target="_blank" rel="noreferrer" className="btn btn-sm btn-outline-primary">Buka</a>
                                {document.type === 'retail_sale' && !document.cancelled_at && <>
                                    <button type="button" className="btn btn-sm btn-outline-primary" disabled={cancelling}
                                        onClick={() => setEditing(document)}>Edit pesanan</button>
                                    <button type="button" className="btn btn-sm btn-outline-danger" disabled={cancelling}
                                        onClick={() => {
                                            if (!window.confirm(`Batalkan seluruh pesanan ${document.number}?`)) return;
                                            setCancelErrors({});
                                            setCancelling(true);
                                            router.delete(`/transaksi/${document.id}`, {
                                                data: {order_revision: document.order_revision},
                                                preserveScroll: true,
                                                onError: setCancelErrors,
                                                onSuccess: () => setEditing(current => current?.id === document.id ? null : current),
                                                onFinish: () => setCancelling(false),
                                            });
                                        }}>Batal pembelian</button>
                                </>}
                            </div></td>
                        </tr>)}</tbody>
                    </table></div>}
            </section>
            {editing && <EditOrder key={`${editing.id}-${editing.order_revision}`} document={editing} products={products} close={() => setEditing(null)}/>}
        </Layout>
    );
}
