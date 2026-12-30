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

Artisan::command('products:thumbnails', function (\App\Services\ProductThumbnail $thumbnails) {
    if (!function_exists('imagewebp')) {
        $this->error('Aktifkan GD dengan dukungan WebP.');

        return 1;
    }
    $created = $failed = $skipped = 0;
    foreach (\App\Models\Product::whereNotNull('photo_path')->select('id', 'photo_path')->lazyById(100) as $product) {
        try {
            if ($thumbnails->generate($product->photo_path)) {
                $created++;
            } else {
                $skipped++;
            }
        } catch (Throwable $error) {
            $failed++;
            $this->warn("Produk {$product->id}: {$error->getMessage()}");
        }
    }
    $this->info("Dibuat: $created, dilewati: $skipped, gagal: $failed");

    return $failed ? 1 : 0;
})->purpose('Buat thumbnail privat untuk foto produk yang belum diproses');
