import {useEffect, useState, type ReactNode} from 'react';
import {Head, Link, router, usePage} from '@inertiajs/react';

type NavItem = [href: string, icon: string, label: string];
const nav: NavItem[] = [
    ['/', 'bi-grid-1x2', 'Dashboard'],
    ['/transaksi', 'bi-cart3', 'Kasir'],
    ['/reseller', 'bi-people', 'Member Reseller'],
    ['/stok', 'bi-box-seam', 'Stok Prodak'],
    ['/report', 'bi-clipboard-data', 'Laporan shift'],
    ['/rekap-kasir', 'bi-person-lines-fill', 'Rekap kasir'],
];
const roleLabels: Record<string, string> = {master_admin: 'Master Admin', admin: 'Admin', cashier: 'Kasir'};
const reportSections: NavItem[] = [
    ['movement', 'bi-arrow-left-right', 'Produk masuk & keluar'],
    ['returns', 'bi-arrow-return-left', 'Produk retur'],
    ['shifts', 'bi-clock-history', 'Laporan shift'],
    ['sales', 'bi-graph-up-arrow', 'Performa penjualan'],
    ['members', 'bi-people', 'Member & reseller'],
    ['stock', 'bi-box-seam', 'Stok saat ini'],
];
type Shift = 'pagi' | 'sore';
type SharedProps = {
    auth: {
        user: {branch_id:number; branches:{id:number;name:string}[]; branch: string; name: string; role: string; photo_url: string | null};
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
    useEffect(() => router.on('before', event => {
        event.detail.visit.headers['X-Operating-Branch'] = String(auth.user.branch_id);
    }), [auth.user.branch_id]);
    const navigation: NavItem[] = role === 'cashier'
        ? [...nav]
        : [...nav.filter(([href]) => href !== '/akun' && href !== '/report'), ['/produk', 'bi-tags', 'Produk & SKU'], ['/member', 'bi-person-lines-fill', 'Member / reseller'], ['/report', 'bi-bar-chart-line', 'Report']];
    if (['master_admin', 'admin', 'cashier'].includes(role)) navigation.push(['/pengaturan-akun', 'bi-person-gear', 'Setting Akun']);
    if (role === 'master_admin') navigation.push(['/akun', 'bi-person-gear', 'Kelola akun']);

    const [open, setOpen] = useState(false);
    const [reportOpen, setReportOpen] = useState(url.split('?')[0] === '/report');
    const [now, setNow] = useState(() => new Date(auth.server_now).getTime());
    const [continuing, setContinuing] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    useEffect(() => setNow(new Date(auth.server_now).getTime()), [auth.server_now]);
    useEffect(() => { if (url.split('?')[0] === '/report') setReportOpen(true); }, [url]);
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
                <span>PERTIWI POS<small>Pertiwi Fashion Point of Sale</small></span>
            </Link>
            {role === 'master_admin' && auth.user.branches.length > 1 && <label className="text-white small d-block mt-3 px-2">
                Cabang operasional
                <select className="form-select form-select-sm mt-1" value={auth.user.branch_id} onChange={e=>{
                    if(confirm('Ganti cabang operasional di semua tab akun ini? Simpan pekerjaan terlebih dahulu.')) {
                        router.post('/cabang/aktif',{branch_id:e.target.value},{preserveState:false});
                    }
                }}>
                    {auth.user.branches.map(branch=><option key={branch.id} value={branch.id}>{branch.name}</option>)}
                </select>
            </label>}
            <div className="nav-label">RUANG KERJA</div>
            <nav>{navigation.map(([href, icon, label]) => {
                const className = `nav-item ${url.split('?')[0] === href ? 'active' : ''}`;
                const contents = <><i className={`bi ${icon}`}/>{label}</>;

                if (href === '/report' && role !== 'cashier') {
                    const activeSection = new URLSearchParams(url.split('?')[1] ?? '').get('section') ?? 'movement';
                    const reportHref = (section: string) => {
                        const params = new URLSearchParams(url.split('?')[1] ?? '');
                        params.set('section', section);
                        return `/report?${params.toString()}`;
                    };

                    return <div className="nav-group" key={href}>
                        <button type="button" className={`nav-item report-nav-toggle ${url.split('?')[0] === href ? 'active' : ''}`} aria-expanded={reportOpen} onClick={() => setReportOpen(value => !value)}>
                            {contents}<i className={`bi report-nav-chevron ${reportOpen ? 'bi-chevron-down' : 'bi-chevron-right'}`}/>
                        </button>
                        {reportOpen && <div className="nav-submenu">{reportSections.map(([section, sectionIcon, sectionLabel]) => <Link key={section} href={reportHref(section)} onClick={() => setOpen(false)} className={`nav-subitem ${url.split('?')[0] === href && activeSection === section ? 'active' : ''}`}>
                            <i className={`bi ${sectionIcon}`}/><span>{sectionLabel}</span>
                        </Link>)}</div>}
                    </div>;
                }

                return href === '/report' && role === 'cashier'
                    ? <a key={href} href={href} onClick={() => setOpen(false)} className={className}>{contents}</a>
                    : <Link key={href} href={href} onClick={() => setOpen(false)} className={className}>{contents}</Link>;
            })}</nav>
            <div className="sidebar-footer"><span className="status-dot"/> {auth.user.branch}<small>Gudang · Penjualan · Member</small></div>
        </aside>
        {open && <button className="sidebar-shade" aria-label="Tutup menu" onClick={() => setOpen(false)}/>}

        <main className="workspace">
            <header className="topbar">
                <button className="btn btn-light d-lg-none" aria-label="Buka menu" onClick={() => setOpen(!open)}><i className="bi bi-list"/></button>
                <span className="topbar-caption">Pertiwi Fashion <span className="mx-2 text-muted">/</span> {auth.user.branch}</span>
                <div className="account">
                    {role === 'cashier' && auth.shift && <span className="shift-session">
                        <strong>Shift {auth.shift === 'pagi' ? 'Pagi' : 'Sore'}{auth.shift_overtime ? ' · Lembur' : ''}</strong>
                        <small>{auth.shift === 'pagi' ? '09.00–15.00' : '15.00–22.00'} · {elapsedLabel}</small>
                    </span>}
                    <span className="avatar">{auth.user.photo_url ? <img src={auth.user.photo_url} alt=""/> : auth.user.name.slice(0, 1)}</span><span>{auth.user.name}</span>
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
