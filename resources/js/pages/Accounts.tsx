import {useForm} from '@inertiajs/react';
import Layout, {Errors} from '../components/Layout';

interface Account {
    id: number;
    name: string;
    email: string;
    role: string;
}

export default function Accounts({accounts, roles}: {accounts: Account[]; roles: Record<string, string>}) {
    const form = useForm({name: '', email: '', role: 'cashier', password: '', password_confirmation: ''});

    return (
        <Layout title="Kelola akun" subtitle="Tambahkan pengguna dan pilih perannya.">
            <div className="row g-4">
                <section className="col-lg-7">
                    <div className="panel table-responsive">
                        <table className="table">
                            <thead><tr><th>Nama</th><th>Email login</th><th>Peran</th></tr></thead>
                            <tbody>{accounts.map(account => (
                                <tr key={account.id}>
                                    <td>{account.name}</td><td>{account.email}</td><td>{roles[account.role]}</td>
                                </tr>
                            ))}</tbody>
                        </table>
                    </div>
                </section>
                <div className="col-lg-5">
                    <form className="panel" onSubmit={event => {
                        event.preventDefault();
                        form.post('/akun', {onSuccess: () => form.reset()});
                    }}>
                        <div className="panel-heading"><h2>Tambah akun</h2></div>
                        <Errors errors={form.errors}/>
                        <label className="form-label d-block mb-3">Peran
                            <select className="form-select mt-1" value={form.data.role} onChange={event => form.setData('role', event.target.value)}>
                                {Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                            </select>
                        </label>
                        <label className="form-label d-block mb-3">Nama
                            <input className="form-control mt-1" required maxLength={150} value={form.data.name} onChange={event => form.setData('name', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Email login
                            <input className="form-control mt-1" type="email" required maxLength={255} value={form.data.email} onChange={event => form.setData('email', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Kata sandi (minimal 12 karakter)
                            <input className="form-control mt-1" type="password" autoComplete="new-password" required minLength={12} maxLength={72} value={form.data.password} onChange={event => form.setData('password', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Ulangi kata sandi
                            <input className="form-control mt-1" type="password" autoComplete="new-password" required minLength={12} maxLength={72} value={form.data.password_confirmation} onChange={event => form.setData('password_confirmation', event.target.value)}/>
                        </label>
                        <button className="btn btn-primary" disabled={form.processing}>Simpan akun</button>
                    </form>
                </div>
            </div>
        </Layout>
    );
}
