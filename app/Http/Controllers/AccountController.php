<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AccountController extends Controller
{
    public function index()
    {
        return Inertia::render('Accounts', [
            'accounts' => User::orderBy('id')->get(['id', 'name', 'email', 'role']),
            'roles' => User::ROLES,
        ]);
    }

    public function store(Request $request)
    {
        User::create($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]));

        return back()->with('success', 'Akun berhasil dibuat.');
    }
}
