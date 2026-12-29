<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProfileController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Profile', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'photo_url' => $user->profile_photo_path ? route('profile.photo') : null,
            ],
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'min:8', 'max:72', 'confirmed'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ], [
            'photo.uploaded' => 'Foto gagal diunggah. Pastikan ukuran file maksimal 2 MB.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'photo.image' => 'File yang dipilih harus berupa gambar.',
            'photo.mimes' => 'Pilih foto berformat JPG, PNG, atau WebP.',
        ]);

        $newPhoto = $request->file('photo')?->store('profile-photos', 'local');
        if ($request->hasFile('photo') && $newPhoto === false) {
            throw ValidationException::withMessages(['photo' => 'Foto gagal disimpan. Coba unggah lagi.']);
        }

        $oldPhoto = $user->profile_photo_path;
        $removePhoto = (bool) ($data['remove_photo'] ?? false);
        $user->name = $data['name'];
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        if ($newPhoto) {
            $user->profile_photo_path = $newPhoto;
        } elseif ($removePhoto) {
            $user->profile_photo_path = null;
        }

        try {
            $user->save();
        } catch (\Throwable $exception) {
            if ($newPhoto) Storage::disk('local')->delete($newPhoto);
            throw $exception;
        }

        if (($newPhoto || $removePhoto) && $oldPhoto) {
            Storage::disk('local')->delete($oldPhoto);
        }

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function photo(Request $request)
    {
        $path = $request->user()->profile_photo_path;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, headers: ['Cache-Control' => 'no-store, no-cache, must-revalidate']);
    }
}
