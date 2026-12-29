import {useMemo, useState} from 'react';
import {router, useForm} from '@inertiajs/react';
import Layout, {Empty, Errors} from '../components/Layout';

interface Account {
    branch_id: number;
    id: number;
    name: string;
    email: string;
    role: string;
    created_at: string | null;
}

const roleStyles: Record<string, string> = {
    master_admin: 'account-role-master',
    admin: 'account-role-admin',
    cashier: 'account-role-cashier',
};

export default function Accounts({accounts, roles, branches}: {branches: {id:number;name:string}[]; accounts: Account[]; roles: Record<string, string>}) {
    const [query, setQuery] = useState('');
    const [editing, setEditing] = useState<Account | null>(null);
    const [formOpen, setFormOpen] = useState(false);
    const [deleting, setDeleting] = useState<number | null>(null);
    const [deleteError, setDeleteError] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmation, setShowConfirmation] = useState(false);
    const branchForm = useForm({name: ''});
    const form = useForm({branch_id: String(branches[0].id), name: '', email: '', role: 'admin', password: '', password_confirmation: ''});
    const masterCount = accounts.filter(account => account.role === 'master_admin').length;
    const adminCount = accounts.filter(account => account.role === 'admin').length;
    const cashierCount = accounts.filter(account => account.role === 'cashier').length;
    const filtered = useMemo(() => {
        const term = query.trim().toLowerCase();
        return accounts.filter(account => !term || `${account.name} ${account.email} ${roles[account.role]}`.toLowerCase().includes(term));
    }, [accounts, query, roles]);

    function resetForm() {
        setEditing(null);
        setFormOpen(false);
        setShowPassword(false);
        setShowConfirmation(false);
        form.reset();
        form.clearErrors();
    }

    function editAccount(account: Account) {
        setEditing(account);
        setFormOpen(true);
        setShowPassword(false);
        setShowConfirmation(false);
        form.clearErrors();
        form.setData({branch_id: String(account.branch_id), name: account.name, email: account.email, role: account.role, password: '', password_confirmation: ''});
        window.scrollTo({top: 0, behavior: 'smooth'});
    }

    function deleteAccount(account: Account) {
        if (!window.confirm(`Hapus akun ${account.name} (${account.email})?`)) return;
        setDeleting(account.id);
        setDeleteError('');
        router.delete(`/akun/${account.id}`, {
            preserveScroll: true,
            onError: errors => setDeleteError(errors.account ?? 'Akun gagal dihapus.'),
            onSuccess: () => { if (editing?.id === account.id) resetForm(); },
            onFinish: () => setDeleting(null),
        });
    }

    return <Layout title="Kelola akun" subtitle="Kelola akses, peran, dan keamanan akun tim Anda.">
        <section className="panel mb-4">
            <div className="panel-heading"><h2>Cabang toko <span className="count">{branches.length}</span></h2></div>
            <div className="d-flex flex-wrap gap-2 mb-3">{branches.map(b => <span className="soft-badge" key={b.id}><i className="bi bi-shop me-2"/>{b.name}</span>)}</div>
            <form className="d-flex gap-2 flex-wrap" onSubmit={e=>{e.preventDefault();branchForm.post('/cabang',{onSuccess:()=>branchForm.reset()})}}>
                <input className="form-control w-auto flex-grow-1" placeholder="Nama cabang baru" aria-label="Nama cabang baru" required maxLength={100} value={branchForm.data.name} onChange={e=>branchForm.setData('name',e.target.value)}/>
                <button className="btn btn-primary" disabled={branchForm.processing}>Tambah cabang</button>
            </form>
            <Errors errors={branchForm.errors}/>
            <small className="text-muted">Setiap cabang memiliki stok sendiri. Tetapkan cabang saat membuat atau mengedit akun.</small>
        </section>
        <div className="account-hero mb-4">
            <div className="account-hero-mark"><i className="bi bi-shield-lock-fill"/></div>
            <div className="position-relative">
                <span className="account-eyebrow">PENGATURAN TIM</span>
                <h2>Kontrol akses dalam satu tempat</h2>
                <p>Atur siapa saja yang dapat masuk ke sistem Pertiwi Fashion.</p>
            </div>
            <button className="btn account-hero-button" onClick={() => { resetForm(); setFormOpen(true); }}>
                <i className="bi bi-person-plus me-2"/>Tambah akun
            </button>
        </div>

        <div className="row g-3 mb-4">
            <div className="col-sm-6 col-xl-3"><div className="account-stat"><span className="account-stat-icon"><i className="bi bi-people"/></span><div><small>Total akun</small><strong>{accounts.length}</strong></div></div></div>
            <div className="col-sm-6 col-xl-3"><div className="account-stat"><span className="account-stat-icon master"><i className="bi bi-shield-check"/></span><div><small>Master admin</small><strong>{masterCount}</strong></div></div></div>
            <div className="col-sm-6 col-xl-3"><div className="account-stat"><span className="account-stat-icon admin"><i className="bi bi-person-gear"/></span><div><small>Admin</small><strong>{adminCount}</strong></div></div></div>
            <div className="col-sm-6 col-xl-3"><div className="account-stat"><span className="account-stat-icon cashier"><i className="bi bi-person-badge"/></span><div><small>Kasir</small><strong>{cashierCount}</strong></div></div></div>
        </div>

        {formOpen && <section className="panel account-form-panel mb-4" id="account-form">
            <div className="panel-heading">
                <div><span className="account-eyebrow">{editing ? 'PERBARUI AKSES' : 'AKUN BARU'}</span><h2 className="mt-1">{editing ? 'Edit akun' : 'Tambah akun tim'}</h2></div>
                <button type="button" className="btn btn-light btn-sm" onClick={resetForm}><i className="bi bi-x-lg me-1"/>Tutup</button>
            </div>
            <form onSubmit={event => {
                event.preventDefault();
                const options = {preserveScroll: true, onSuccess: resetForm};
                if (editing) form.patch(`/akun/${editing.id}`, options);
                else form.post('/akun', options);
            }}>
                <Errors errors={form.errors}/>
                <div className="row g-3">
                    <div className="col-md-4"><label className="form-label w-100">Nama lengkap<input className="form-control mt-1" autoFocus required maxLength={150} value={form.data.name} onChange={event => form.setData('name', event.target.value)}/></label></div>
                    <div className="col-md-4"><label className="form-label w-100">Email login<input className="form-control mt-1" type="email" required maxLength={255} autoComplete="email" value={form.data.email} onChange={event => form.setData('email', event.target.value)}/></label></div>
                    <div className="col-md-4"><label className="form-label w-100">Cabang operasional<select className="form-select mt-1" value={form.data.branch_id} onChange={event=>form.setData('branch_id',event.target.value)}>{branches.map(branch=><option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></label></div>
                    <div className="col-md-4"><label className="form-label w-100">Peran<select className="form-select mt-1" value={form.data.role} onChange={event => form.setData('role', event.target.value)}>{Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label></div>
                    <div className="col-md-6"><label className="form-label w-100">{editing ? 'Kata sandi baru (opsional)' : 'Kata sandi'}<span className="input-group mt-1"><input className="form-control" type={showPassword ? 'text' : 'password'} autoComplete="new-password" required={!editing} minLength={8} maxLength={72} value={form.data.password} onChange={event => form.setData('password', event.target.value)}/><button className="btn btn-outline-secondary password-visibility" type="button" aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'} aria-pressed={showPassword} onClick={() => setShowPassword(value => !value)}><i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`}/><span>{showPassword ? 'Sembunyikan' : 'Lihat'}</span></button></span><small className="d-flex justify-content-between mt-1 text-muted"><span>Minimal 8 karakter{editing ? ', kosongkan jika tidak ingin mengubah.' : '.'}</span>{form.data.password.length > 0 && <span className={form.data.password.length < 8 ? 'text-danger' : 'text-success'}>{form.data.password.length}/8</span>}</small></label></div>
                    <div className="col-md-6"><label className="form-label w-100">Ulangi kata sandi<span className="input-group mt-1"><input className="form-control" type={showConfirmation ? 'text' : 'password'} autoComplete="new-password" required={!editing || !!form.data.password} minLength={8} maxLength={72} value={form.data.password_confirmation} onChange={event => form.setData('password_confirmation', event.target.value)}/><button className="btn btn-outline-secondary password-visibility" type="button" aria-label={showConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Lihat konfirmasi kata sandi'} aria-pressed={showConfirmation} onClick={() => setShowConfirmation(value => !value)}><i className={`bi ${showConfirmation ? 'bi-eye-slash' : 'bi-eye'}`}/><span>{showConfirmation ? 'Sembunyikan' : 'Lihat'}</span></button></span>{form.data.password_confirmation && form.data.password !== form.data.password_confirmation && <small className="d-block mt-1 text-danger">Konfirmasi kata sandi belum sama.</small>}</label></div>
                </div>
                <div className="d-flex justify-content-end gap-2 mt-3"><button type="button" className="btn btn-outline-secondary" onClick={resetForm}>Batal</button><button className="btn btn-primary px-4" disabled={form.processing}><i className={`bi ${editing ? 'bi-check2-circle' : 'bi-person-plus'} me-2`}/>{form.processing ? 'Menyimpan…' : editing ? 'Simpan perubahan' : 'Buat akun'}</button></div>
            </form>
        </section>}

        <section className="panel account-list-panel">
            <div className="panel-heading account-list-heading">
                <div><span className="account-eyebrow">DIREKTORI PENGGUNA</span><h2 className="mt-1">Akun terdaftar <span className="count">{accounts.length}</span></h2></div>
                <label className="account-search"><i className="bi bi-search"/><input aria-label="Cari akun" placeholder="Cari nama, email, atau peran" value={query} onChange={event => setQuery(event.target.value)}/>{query && <button type="button" aria-label="Hapus pencarian" onClick={() => setQuery('')}><i className="bi bi-x-circle-fill"/></button>}</label>
            </div>
            {deleteError && <div role="alert" className="alert alert-danger">{deleteError}</div>}
            {filtered.length === 0 ? <Empty text={accounts.length ? 'Tidak ada akun yang cocok dengan pencarian.' : 'Belum ada akun.'}/> : <div className="table-responsive"><table className="table account-table">
                <thead><tr><th>Pengguna</th><th>Peran akses</th><th>Cabang</th><th>Bergabung</th><th className="text-end">Tindakan</th></tr></thead>
                <tbody>{filtered.map(account => <tr key={account.id}>
                    <td><div className="account-identity"><span className={`account-avatar ${roleStyles[account.role]}`} aria-hidden="true">{account.name.trim().slice(0, 1).toUpperCase()}</span><span><strong>{account.name}</strong><small>{account.email}</small></span></div></td>
                    <td><span className={`account-role ${roleStyles[account.role]}`}><i className={`bi ${account.role === 'master_admin' ? 'bi-shield-fill-check' : account.role === 'admin' ? 'bi-person-gear' : 'bi-person-badge'}`}/>{roles[account.role]}</span></td>
                    <td>{branches.find(b=>b.id===account.branch_id)?.name}</td><td className="text-muted">{account.created_at ? new Date(account.created_at).toLocaleDateString('id-ID', {day: 'numeric', month: 'short', year: 'numeric'}) : '—'}</td>
                    <td><div className="d-flex justify-content-end gap-2"><button type="button" className="btn btn-sm btn-account-edit" disabled={deleting !== null} onClick={() => editAccount(account)}><i className="bi bi-pencil-square me-1"/>Edit</button><button type="button" className="btn btn-sm btn-account-delete" disabled={deleting !== null} onClick={() => deleteAccount(account)}>{deleting === account.id ? <span className="spinner-border spinner-border-sm"/> : <><i className="bi bi-trash3 me-1"/>Hapus</>}</button></div></td>
                </tr>)}</tbody>
            </table></div>}
            <div className="account-list-foot"><i className="bi bi-info-circle me-2"/>Akun dengan riwayat operasional dan master admin terakhir dilindungi dari penghapusan.</div>
        </section>
    </Layout>;
}
