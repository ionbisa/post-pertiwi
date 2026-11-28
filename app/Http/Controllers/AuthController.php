<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function create()
    {
        return Inertia::render('Login');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam satu menit.']);
        }
        if (! Auth::attempt($data)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function storeShift(Request $request)
    {
        abort_unless($request->user()->role === 'cashier', 403);
        $data = $request->validate(['shift' => ['required', Rule::in(['pagi', 'sore'])]]);
        $now = CarbonImmutable::now('Asia/Jakarta');
        $minutes = ((int) $now->format('H') * 60) + (int) $now->format('i');
        $expectedShift = $minutes >= 9 * 60 && $minutes < 15 * 60
            ? 'pagi'
            : ($minutes >= 15 * 60 && $minutes < 22 * 60 ? 'sore' : null);

        if ($data['shift'] !== $expectedShift) {
            $message = $expectedShift === null
                ? 'Sekarang di luar jadwal Sift Pagi dan Sift Sore. Pilihan sif belum bisa digunakan.'
                : 'Pilihan sif tidak sesuai dengan waktu sekarang. Saat ini jadwal yang aktif adalah Sift '.ucfirst($expectedShift).'.';

            throw ValidationException::withMessages(['shift' => $message]);
        }

        $request->session()->put('cashier_shift', $data['shift']);
        $request->session()->put('cashier_shift_started_at', $now->toIso8601String());

        return redirect('/transaksi')->with('success', 'Anda masuk '.($data['shift'] === 'pagi' ? 'Sift Pagi' : 'Sift Sore').'.');
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
