<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

Artisan::command('app:create-owner', function () {
    $name = $this->ask('Nama owner');
    $email = $this->ask('Email login');
    $password = $this->secret('Kata sandi (minimal 12 karakter)');
    $validator = validator(compact('name', 'email', 'password'), ['name' => 'required|string|max:150', 'email' => 'required|email|unique:users,email', 'password' => 'required|string|min:12']);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

return 1;
    }
    User::create(['name' => $name, 'email' => $email, 'role' => 'master_admin', 'password' => Hash::make($password)]);
    $this->info('Akun owner berhasil dibuat.');
})->purpose('Membuat akun operator penuh tanpa kata sandi bawaan');
