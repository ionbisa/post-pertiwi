import {useState} from 'react';
import {Head, useForm} from '@inertiajs/react';
import {Errors} from '../components/Layout';

export default function Login() {
    const form = useForm({email: '', password: ''});
    const [passwordVisible, setPasswordVisible] = useState(false);

    return (
        <main className="login-page">
            <Head title="Masuk ke BISA POS"/>
            <div className="login-card">
                <section className="login-brand" aria-labelledby="login-brand-name">
                    <img className="login-logo" src="/images/logo-pertiwi.png" alt="Pertiwi Fashion"/>
                    <div className="login-brand-content">
                        <h1 id="login-brand-name">BISA <span>POS</span></h1>
                        <p className="login-expansion">Business Intelligence &amp; Smart Accounting Point of Sale</p>
                    </div>
                </section>

                <section className="login-panel" aria-labelledby="login-heading">
                    <form className="login-form" onSubmit={event => {
                        event.preventDefault();
                        setPasswordVisible(false);
                        form.post('/login', {onFinish: () => form.reset('password')});
                    }}>
                        <h2 id="login-heading">Selamat datang</h2>
                        <p className="login-intro">Masuk untuk mengakses ruang kerja BISA POS.</p>
                        <Errors errors={form.errors}/>

                        <label className="form-label" htmlFor="email">Email</label>
                        <div className="login-field mb-3">
                            <i className="bi bi-envelope login-field-icon" aria-hidden="true"/>
                            <input id="email" className="form-control" type="email" autoComplete="username" required
                                value={form.data.email} onChange={event => form.setData('email', event.target.value)}/>
                        </div>

                        <label className="form-label" htmlFor="password">Kata sandi</label>
                        <div className="login-field login-password mb-4">
                            <i className="bi bi-lock login-field-icon" aria-hidden="true"/>
                            <input id="password" className="form-control" type={passwordVisible ? 'text' : 'password'}
                                autoComplete="current-password" required value={form.data.password}
                                onChange={event => form.setData('password', event.target.value)}/>
                            <button type="button" className="login-password-toggle" aria-controls="password"
                                aria-label={passwordVisible ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'}
                                onClick={() => setPasswordVisible(visible => !visible)}>
                                <i aria-hidden="true" className={passwordVisible ? 'bi bi-eye-slash' : 'bi bi-eye'}/>
                            </button>
                        </div>

                        <button className="btn login-submit w-100" disabled={form.processing}>
                            {form.processing ? 'Memeriksa…' : 'Masuk'}
                        </button>
                        <p className="login-credit">By <strong>bhumi Dev</strong></p>
                    </form>
                </section>
            </div>
        </main>
    );
}
