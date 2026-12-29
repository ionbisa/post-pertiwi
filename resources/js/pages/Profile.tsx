import {useEffect, useRef, useState} from 'react';
import {useForm} from '@inertiajs/react';
import Layout, {Errors} from '../components/Layout';

type ProfileData = {name: string; email: string; role: string; photo_url: string | null};

const roleNames: Record<string, string> = {master_admin: 'Master Admin', admin: 'Admin', cashier: 'Kasir'};

export default function Profile({profile}: {profile: ProfileData}) {
    const form = useForm({name: profile.name, password: '', password_confirmation: '', photo: null as File | null, remove_photo: false});
    const [preview, setPreview] = useState<string | null>(null);
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmation, setShowConfirmation] = useState(false);
    const photoInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!form.data.photo) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(form.data.photo);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.photo]);

    const photoUrl = preview ?? (form.data.remove_photo ? null : profile.photo_url);

    function resetPassword() {
        form.setData(data => ({...data, password: '', password_confirmation: ''}));
        form.clearErrors('password', 'password_confirmation');
        setShowPassword(false);
        setShowConfirmation(false);
    }

    return <Layout title="Setting Akun" subtitle="Perbarui nama, foto profil, dan kata sandi akun Anda.">
        <div className="profile-page">
            <section className="profile-banner">
                <div className="profile-avatar-wrap">
                    <span className="profile-avatar">{photoUrl ? <img src={photoUrl} alt={`Foto profil ${profile.name}`}/> : profile.name.trim().slice(0, 1).toUpperCase()}</span>
                    <span className="profile-online-dot" title="Akun aktif"/>
                </div>
                <div className="profile-banner-info"><span className="profile-eyebrow">PROFIL PENGGUNA</span><h2>{form.data.name || profile.name}</h2><p>{profile.email}</p></div>
                <span className="profile-role"><i className="bi bi-shield-check me-2"/>{roleNames[profile.role] ?? profile.role}</span>
            </section>

            <form onSubmit={event => {
                event.preventDefault();
                form.post('/pengaturan-akun', {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => {
                        form.setData(data => ({...data, password: '', password_confirmation: '', photo: null, remove_photo: false}));
                        form.clearErrors();
                        setShowPassword(false);
                        setShowConfirmation(false);
                        if (photoInput.current) photoInput.current.value = '';
                    },
                });
            }}>
                <Errors errors={form.errors}/>
                <div className="row g-4 align-items-start">
                    <div className="col-xl-7">
                        <section className="panel profile-panel">
                            <div className="profile-section-heading"><span className="profile-section-icon"><i className="bi bi-person-vcard"/></span><div><h2>Informasi profil</h2><p>Nama dan foto ini terlihat di akun Anda.</p></div></div>
                            <label className="form-label d-block mt-4">Nama lengkap<input className="form-control mt-2" required maxLength={150} value={form.data.name} onChange={event => form.setData('name', event.target.value)}/></label>
                            <label className="form-label d-block mt-3">Email akun<div className="input-group mt-2"><span className="input-group-text bg-light"><i className="bi bi-envelope"/></span><input className="form-control bg-light" value={profile.email} readOnly/><span className="input-group-text bg-light"><i className="bi bi-lock-fill"/></span></div><small className="text-muted">Email login dikelola oleh master admin.</small></label>
                            <div className="profile-photo-box mt-4">
                                <div><strong>Foto profil</strong><small>JPG, PNG, atau WebP · maksimal 2 MB</small></div>
                                <div className="d-flex flex-wrap gap-2">
                                    <button type="button" className="btn btn-sm btn-outline-primary" onClick={() => photoInput.current?.click()}><i className="bi bi-camera me-2"/>{photoUrl ? 'Ganti foto' : 'Pilih foto'}</button>
                                    {photoUrl && <button type="button" className="btn btn-sm btn-outline-danger" onClick={() => { form.setData(data => ({...data, photo: null, remove_photo: true})); if (photoInput.current) photoInput.current.value = ''; }}><i className="bi bi-trash3 me-1"/>Hapus foto</button>}
                                </div>
                                <input ref={photoInput} className="visually-hidden" type="file" accept="image/jpeg,image/png,image/webp" onChange={event => {
                                    const file = event.target.files?.[0] ?? null;
                                    form.clearErrors('photo');
                                    if (!file) return;
                                    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                                        form.setError('photo', 'Pilih foto berformat JPG, PNG, atau WebP.');
                                        event.target.value = '';
                                        return;
                                    }
                                    if (file.size > 2 * 1024 * 1024) {
                                        form.setError('photo', 'Ukuran foto maksimal 2 MB.');
                                        event.target.value = '';
                                        return;
                                    }
                                    form.setData(data => ({...data, photo: file, remove_photo: false}));
                                }}/>
                            </div>
                        </section>
                    </div>

                    <div className="col-xl-5">
                        <section className="panel profile-panel">
                            <div className="profile-section-heading"><span className="profile-section-icon security"><i className="bi bi-key"/></span><div><h2>Ganti kata sandi</h2><p>Kosongkan jika tidak ingin mengubahnya.</p></div></div>
                            <label className="form-label d-block mt-4">Kata sandi baru<span className="input-group mt-2"><input className="form-control" type={showPassword ? 'text' : 'password'} autoComplete="new-password" minLength={8} maxLength={72} value={form.data.password} onChange={event => form.setData('password', event.target.value)}/><button type="button" className="btn btn-outline-secondary password-visibility" aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'} aria-pressed={showPassword} onClick={() => setShowPassword(value => !value)}><i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`}/><span>{showPassword ? 'Sembunyikan' : 'Lihat'}</span></button></span><small className="d-flex justify-content-between mt-1 text-muted"><span>Minimal 8 karakter.</span>{form.data.password && <span className={form.data.password.length < 8 ? 'text-danger' : 'text-success'}>{form.data.password.length}/8</span>}</small></label>
                            <label className="form-label d-block mt-3">Ulangi kata sandi<span className="input-group mt-2"><input className="form-control" type={showConfirmation ? 'text' : 'password'} autoComplete="new-password" minLength={8} maxLength={72} required={!!form.data.password} value={form.data.password_confirmation} onChange={event => form.setData('password_confirmation', event.target.value)}/><button type="button" className="btn btn-outline-secondary password-visibility" aria-label={showConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Lihat konfirmasi kata sandi'} aria-pressed={showConfirmation} onClick={() => setShowConfirmation(value => !value)}><i className={`bi ${showConfirmation ? 'bi-eye-slash' : 'bi-eye'}`}/><span>{showConfirmation ? 'Sembunyikan' : 'Lihat'}</span></button></span>{form.data.password_confirmation && form.data.password !== form.data.password_confirmation && <small className="d-block mt-1 text-danger">Konfirmasi kata sandi belum sama.</small>}</label>
                            {(form.data.password || form.data.password_confirmation) && <button type="button" className="btn btn-sm btn-link px-0 mt-1" onClick={resetPassword}>Batal ganti kata sandi</button>}
                            <div className="profile-security-note"><i className="bi bi-shield-lock"/><span>Perubahan kata sandi langsung berlaku pada proses login berikutnya.</span></div>
                        </section>
                    </div>
                </div>
                <div className="profile-actions"><span><i className="bi bi-info-circle me-2"/>Email dan peran hanya dapat diubah oleh master admin.</span><button className="btn btn-primary px-4" disabled={form.processing}><i className={`bi ${form.processing ? 'bi-arrow-repeat' : 'bi-check2-circle'} me-2`}/>{form.processing ? 'Menyimpan…' : 'Simpan perubahan'}</button></div>
            </form>
        </div>
    </Layout>;
}
