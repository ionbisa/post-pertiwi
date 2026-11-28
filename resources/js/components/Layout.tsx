import {useEffect, useState, type ReactNode} from 'react';
import {Head, Link, router, usePage} from '@inertiajs/react';

const nav = [
    ['/', 'bi-grid-1x2', 'Dashboard'],
    ['/produk', 'bi-tags', 'Produk & SKU'],
    ['/stok', 'bi-box-seam', 'Persediaan'],
    ['/member', 'bi-people', 'Member / reseller'],
    ['/katalog-reseller', 'bi-journal-richtext', 'Katalog reseller'],
    ['/reseller', 'bi-calendar2-check', 'Reseller & tempo'],
    ['/transaksi', 'bi-receipt', 'Transaksi & retur'],
];
const roleLabels: Record<string, string> = {master_admin: 'Master Admin', admin: 'Admin', cashier: 'Kasir'};
type Shift = 'pagi' | 'sore';
type SharedProps = {
    auth: {
        user: {name: string; role: string};
        shift: Shift | null;
        shift_started_at: string | null;
        shift_end_at: string | null;
        shift_notice_handled_for: string | null;
        shift_overtime: boolean;
        shift_closed: boolean;
        server_now: string;
    };
    flash: {success?: string};
};

export function useUserRole() {
    return usePage<SharedProps>().props.auth.user.role;
}

export default function Layout({title, subtitle, children}: {title: string; subtitle: string; children: ReactNode}) {
    const {url, props} = usePage<SharedProps>();
    const {auth, flash} = props;
    const role = auth.user.role;
    const navigation = role === 'cashier'
        ? [['/transaksi', 'bi-cart3', 'Kasir'], ['/report', 'bi-clipboard-data', 'Laporan shift'], ...nav.filter(([href]) => href !== '/transaksi' && href !== '/produk')]
        : [...nav, ['/report', 'bi-bar-chart-line', 'Report']];
    if (role === 'master_admin') navigation.push(['/akun', 'bi-person-gear', 'Kelola akun']);

    const [open, setOpen] = useState(false);
    const [now, setNow] = useState(() => new Date(auth.server_now).getTime());
    const [continuing, setContinuing] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    useEffect(() => setNow(new Date(auth.server_now).getTime()), [auth.server_now]);
    useEffect(() => {
        const timer = window.setInterval(() => setNow(value => value + 1000), 1000);
        return () => window.clearInterval(timer);
    }, []);

    const elapsed = auth.shift_started_at ? Math.max(0, Math.floor((now - new Date(auth.shift_started_at).getTime()) / 1000)) : 0;
    const elapsedLabel = [Math.floor(elapsed / 3600), Math.floor((elapsed % 3600) / 60), elapsed % 60]
        .map(value => String(value).padStart(2, '0')).join(':');
    const shiftEnd = auth.shift_end_at ? new Date(auth.shift_end_at).getTime() : null;
    const shiftNoticeDue = role === 'cashier' && !!auth.shift && !auth.shift_closed
        && shiftEnd !== null && now >= shiftEnd && auth.shift_notice_handled_for !== auth.shift_end_at;
    const replacementShift = auth.shift === 'pagi' ? 'sore' : 'pagi';

    const postShiftAction = (action: 'overtime' | 'replace') => {
        setSubmitting(true);
        router.post('/shift/lanjutkan', {
            action,
            ...(action === 'replace' ? {replacement_shift: replacementShift} : {}),
        }, {onFinish: () => setSubmitting(false)});
    };

    return <div className="app-shell">
        <Head title={title}/>
        <aside className={`sidebar ${open ? 'open' : ''}`}>
            <Link href={role === 'cashier' ? '/transaksi' : '/'} className="brand">
                <img className="brand-logo" src="/images/logo-pertiwi.png" alt=""/>
                <span>PERTIWI<small>FASHION MANAGEMENT</small></span>
            </Link>
            <div className="nav-label">RUANG KERJA</div>
            <nav>{navigation.map(([href, icon, label]) => {
                const className = `nav-item ${url.split('?')[0] === href ? 'active' : ''}`;
                const contents = <><i className={`bi ${icon}`}/>{label}</>;

                return href === '/report' && role === 'cashier'
                    ? <a key={href} href={href} onClick={() => setOpen(false)} className={className}>{contents}</a>
                    : <Link key={href} href={href} onClick={() => setOpen(false)} className={className}>{contents}</Link>;
            })}</nav>
            <div className="sidebar-footer"><span className="status-dot"/> Fondasi operasional v0.1<small>Gudang · Penjualan · Member</small></div>
        </aside>
        {open && <button className="sidebar-shade" aria-label="Tutup menu" onClick={() => setOpen(false)}/>}

        <main className="workspace">
            <header className="topbar">
                <button className="btn btn-light d-lg-none" aria-label="Buka menu" onClick={() => setOpen(!open)}><i className="bi bi-list"/></button>
                <span className="topbar-caption">Pertiwi Fashion <span className="mx-2 text-muted">/</span> Operasional</span>
                <div className="account">
                    {role === 'cashier' && auth.shift && <span className="shift-session">
                        <strong>Shift {auth.shift === 'pagi' ? 'Pagi' : 'Sore'}{auth.shift_overtime ? ' · Lembur' : ''}</strong>
                        <small>{auth.shift === 'pagi' ? '09.00–15.00' : '15.00–22.00'} · {elapsedLabel}</small>
                    </span>}
                    <span className="avatar">{auth.user.name.slice(0, 1)}</span><span>{auth.user.name}</span>
                    <button className="btn btn-sm btn-outline-secondary" onClick={() => router.post('/logout')}>Keluar</button>
                </div>
            </header>
            <div className="page-content">
                <div className="page-heading"><div><div className="eyebrow">PERTIWI FASHION</div><h1>{title}</h1><p>{subtitle}</p></div>
                    <span className="badge rounded-pill text-bg-light border">{roleLabels[role]}</span>
                </div>
                {flash.success && <div role="status" className="alert alert-success">{flash.success}</div>}
                {children}
            </div>
            <footer className="workspace-footer">Cantik dan nyaman setiap hari.<span>Pertiwi Fashion · Sistem internal</span></footer>
        </main>

        {shiftNoticeDue && <div className="shift-modal-backdrop">
            <section className="shift-modal" role="dialog" aria-modal="false" aria-labelledby="shift-modal-title">
                <div className="shift-modal-icon"><i className="bi bi-clock-history"/></div>
                <h2 id="shift-modal-title">Waktu pergantian shift</h2>
                <p>Shift {auth.shift === 'pagi' ? 'Pagi' : 'Sore'} Anda sudah berakhir. Pilih apakah akan melanjutkan tugas atau menutup shift.</p>
                {!continuing ? <div className="shift-modal-actions">
                    <button className="btn btn-primary" onClick={() => setContinuing(true)}>Lanjutkan</button>
                    <button className="btn btn-outline-secondary" disabled={submitting} onClick={() => {
                        setSubmitting(true);
                        router.post('/shift/tutup', {}, {onFinish: () => setSubmitting(false)});
                    }}>Close · Pulang</button>
                </div> : <>
                    <div className="shift-continue-options">
                        <button type="button" className="shift-continue-option" disabled={submitting} onClick={() => postShiftAction('overtime')}>
                            <i className="bi bi-hourglass-split"/><span><strong>Lembur di shift ini</strong><small>Lanjutkan tugas dengan pencatatan lembur.</small></span>
                        </button>
                        <button type="button" className="shift-continue-option" disabled={submitting} onClick={() => postShiftAction('replace')}>
                            <i className="bi bi-arrow-left-right"/><span><strong>Gantikan Shift {replacementShift === 'pagi' ? 'Pagi' : 'Sore'}</strong><small>Alihkan pencatatan transaksi ke shift berikutnya.</small></span>
                        </button>
                    </div>
                    <button type="button" className="btn btn-link mt-2" disabled={submitting} onClick={() => setContinuing(false)}>Kembali</button>
                </>}
                <Link href="/report" className="btn btn-link mt-2">Buka laporan shift</Link>
                {submitting && <p className="small text-muted mt-3 mb-0">Menyimpan pilihan…</p>}
            </section>
        </div>}
    </div>;
}

export function Errors({errors}: {errors: Record<string, string>}) {
    return Object.keys(errors).length > 0 ? <div role="alert" className="alert alert-danger"><strong>Periksa kembali data:</strong>
        <ul className="mb-0">{Object.entries(errors).map(([key, value]) => <li key={key}>{value}</li>)}</ul>
    </div> : null;
}

export function Empty({text = 'Belum ada data.'}: {text?: string}) {
    return <div className="empty-state"><i className="bi bi-inbox"/><p>{text}</p></div>;
}
