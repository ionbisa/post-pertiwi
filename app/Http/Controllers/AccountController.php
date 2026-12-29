<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    public function index()
    {
        return Inertia::render('Accounts', [
            'branches' => Branch::orderBy('id')->get(),
            'accounts' => User::orderBy('name')->get(['id', 'name', 'email', 'role', 'branch_id', 'created_at']),
            'roles' => User::ROLES,
        ]);
    }

    public function switchBranch(Request $request)
    {
        $data = $request->validate(['branch_id' => 'required|integer|exists:branches,id']);
        $request->session()->put('operating_branch', (int) $data['branch_id']);
        return redirect('/')->with('success', 'Cabang operasional diganti.');
    }

    public function branch(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:branches,name']);
        DB::transaction(function () use ($data) {
            $branch = Branch::create($data);
            foreach (['warehouse' => 'Gudang', 'quarantine' => 'Karantina'] as $type => $name) {
                DB::table('stock_locations')->insert([
                    'name' => $name.' '.$branch->name, 'type' => $type, 'branch_id' => $branch->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        return back()->with('success', 'Cabang siap digunakan. Pilih cabang pada akun petugas.');
    }

    public function store(Request $request)
    {
        User::create($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'branch_id' => ['sometimes', 'required', 'integer', 'exists:branches,id'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]));

        return back()->with('success', 'Akun berhasil dibuat.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'branch_id' => ['sometimes', 'required', 'integer', 'exists:branches,id'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['nullable', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        if (($data['role'] !== $user->role || ($data['branch_id'] ?? $user->branch_id) != $user->branch_id)
            && DB::table('register_sessions')->where('active_user', $user->id)->exists()) {
            return back()->withErrors(['branch_id' => 'Tutup shift petugas sebelum mengganti peran atau cabang.']);
        }
        if ($user->role === 'master_admin' && $data['role'] !== 'master_admin'
            && User::where('role', 'master_admin')->count() <= 1) {
            return back()->withErrors(['role' => 'Peran Master Admin terakhir harus dipertahankan.']);
        }
        $user->fill(collect($data)->except('password')->all());
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return back()->with('success', 'Perubahan akun berhasil disimpan.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['account' => 'Akun yang sedang digunakan tidak dapat dihapus.']);
        }

        if ($user->role === 'master_admin' && User::where('role', 'master_admin')->count() <= 1) {
            return back()->withErrors(['account' => 'Master admin terakhir tidak dapat dihapus.']);
        }

        $hasHistory = DB::table('register_sessions')->where('user_id', $user->id)->exists()
            || DB::table('documents')->where('created_by', $user->id)->exists()
            || DB::table('reseller_agreements')->where('created_by', $user->id)->exists()
            || DB::table('reseller_payments')->where('created_by', $user->id)->exists()
            || DB::table('cashier_transaction_notes')->where('created_by', $user->id)->exists();

        if ($hasHistory) {
            return back()->withErrors(['account' => 'Akun memiliki riwayat operasional dan tidak dapat dihapus.']);
        }

        $user->delete();

        return back()->with('success', 'Akun berhasil dihapus.');
    }
}
