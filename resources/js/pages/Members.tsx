import {useTablePages} from '../components/TablePagination';
import {useRef, useState} from 'react';
import {router, useForm} from '@inertiajs/react';
import Layout, {Errors, Empty, useUserRole} from '../components/Layout';
import {Field} from './Products';
import type {Member} from '../types';

export default function Members({members, embedded = false}: {members: Member[]; embedded?: boolean}) {
    const pages = useTablePages(members, 'Daftar member');
    const role = useUserRole();
    const canManage = role === 'master_admin' || role === 'admin';
    const [editing, setEditing] = useState<Member | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState('');
    const formElement = useRef<HTMLFormElement>(null);
    const form = useForm({name: '', phone: '', address: '', notes: ''});
    const busy = form.processing || deleting;

    function resetForm() {
        setEditing(null);
        form.reset();
        form.clearErrors();
    }

    function editMember(member: Member) {
        setEditing(member);
        form.clearErrors();
        form.setData({
            name: member.name,
            phone: member.phone ?? '',
            address: member.address ?? '',
            notes: member.notes ?? '',
        });
        formElement.current?.scrollIntoView({block: 'nearest'});
    }

    function deleteMember(member: Member) {
        if (!window.confirm(`Hapus member ${member.name}?`)) return;

        setDeleteError('');
        setDeleting(true);
        router.delete(`/member/${member.id}`, {
            preserveScroll: true,
            onError: errors => setDeleteError(errors.member ?? 'Member gagal dihapus.'),
            onSuccess: () => { if (editing?.id === member.id) resetForm(); },
            onFinish: () => setDeleting(false),
        });
    }

    const content = (
        <div className="mb-4">
            <div className="row g-4">
                <div className={canManage ? 'col-xl-8' : 'col-12'}>
                    <section className="panel">
                        <div className="panel-heading"><h2>Daftar member <span className="count">{members.length}</span></h2></div>
                        {deleteError && <div role="alert" className="alert alert-danger">{deleteError}</div>}
                        {members.length === 0 ? <Empty text="Belum ada member."/> :
                            <div className="table-responsive"><table className="table">
                                <thead><tr><th>Member</th><th>Kontak / Alamat</th><th>Skema</th><th>Keterangan</th>{canManage && <th>Aksi</th>}</tr></thead>
                                <tbody>{members.map((member, index) => <tr className={pages.rowClass(index)} key={member.id}>
                                    <td className="fw-semibold">{member.name}</td>
                                    <td>{member.phone ?? '—'}<div className="small text-muted">{member.address}</div></td>
                                    <td><span className="soft-badge">Beli putus</span><br/><span className="soft-badge mt-1">Titip jual</span></td>
                                    <td>{member.notes ?? '—'}</td>
                                    {canManage && <td><div className="d-flex flex-wrap gap-1">
                                        <button type="button" className="btn btn-sm btn-outline-primary" disabled={busy} onClick={() => editMember(member)}>Edit</button>
                                        <button type="button" className="btn btn-sm btn-outline-danger" disabled={busy} onClick={() => deleteMember(member)}>Hapus</button>
                                    </div></td>}
                                </tr>)}</tbody>
                            </table></div>}
            {pages.controls}
                    </section>
                </div>

                {canManage && <div className="col-xl-4">
                    <form ref={formElement} className="panel" onSubmit={event => {
                        event.preventDefault();
                        if (busy) return;

                        const options = {preserveScroll: true, onSuccess: resetForm};
                        if (editing) form.patch(`/member/${editing.id}`, options);
                        else form.post('/member', options);
                    }}>
                        <div className="panel-heading">
                            <h2>{editing ? 'Edit member' : 'Tambah member'}</h2>
                            {editing && <button type="button" className="btn btn-sm btn-outline-secondary" disabled={busy} onClick={resetForm}>Batal</button>}
                        </div>
                        <Errors errors={form.errors}/>
                        <Field label="Nama member" value={form.data.name} onChange={value => form.setData('name', value)}/>
                        <label className="form-label d-block mb-3">Nomor WhatsApp
                            <input className="form-control mt-1" type="tel" required maxLength={30} value={form.data.phone} onChange={event => form.setData('phone', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Alamat
                            <textarea className="form-control mt-1" required maxLength={2000} value={form.data.address} onChange={event => form.setData('address', event.target.value)}/>
                        </label>
                        <label className="form-label d-block mb-3">Keterangan (opsional)
                            <textarea className="form-control mt-1" maxLength={2000} value={form.data.notes} onChange={event => form.setData('notes', event.target.value)}/>
                        </label>
                        <button className="btn btn-primary w-100" disabled={busy}>{editing ? 'Simpan perubahan' : 'Simpan member'}</button>
                    </form>
                </div>}
            </div>
        </div>
    );

    return embedded ? content : <Layout title="Member Reseller" subtitle="Data member dan pengelolaan reseller.">{content}</Layout>;
}
