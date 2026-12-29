<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\RegisterService;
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
        abort_if((bool) $request->session()->get('cashier_shift_closed', false), 403, 'Shift sudah ditutup. Keluar dari akun sebelum memulai shift baru.');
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

        if ($request->session()->has('cashier_shift') && $request->session()->get('cashier_shift') !== $data['shift']) {
            throw ValidationException::withMessages(['shift' => 'Anda sudah memiliki shift aktif. Tutup shift saat ini sebelum memilih shift lain.']);
        }

        RegisterService::start($request, $data['shift']);
        $request->session()->put('cashier_shift', $data['shift']);
        $request->session()->put('cashier_shift_started_at', $now->toIso8601String());
        $request->session()->put('cashier_shift_end_at', $this->nextShiftEnd($data['shift'], $now)->toIso8601String());
        $request->session()->forget(['cashier_shift_closed', 'cashier_shift_overtime', 'cashier_shift_notice_handled_for']);

        return redirect('/transaksi')->with('success', 'Anda masuk '.($data['shift'] === 'pagi' ? 'Shift Pagi' : 'Shift Sore').'.');
    }

    public function continueShift(Request $request)
    {
        abort_unless($request->user()->role === 'cashier', 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['overtime', 'replace'])],
            'replacement_shift' => ['required_if:action,replace', 'nullable', Rule::in(['pagi', 'sore'])],
        ]);
        $currentShift = $request->session()->get('cashier_shift');
        $endAt = $request->session()->get('cashier_shift_end_at');
        abort_unless($currentShift && $endAt, 422, 'Tidak ada shift aktif untuk diperpanjang atau digantikan.');

        $now = CarbonImmutable::now('Asia/Jakarta');
        $end = CarbonImmutable::parse($endAt)->setTimezone('Asia/Jakarta');
        abort_unless($now->greaterThanOrEqualTo($end), 422, 'Pilihan pergantian shift belum tersedia.');
        if ($data['action'] === 'overtime') {
            RegisterService::active($request)->update(['overtime' => true]);
            $request->session()->put('cashier_shift_notice_handled_for', $endAt);
            $request->session()->put('cashier_shift_overtime', true);
            $request->session()->put('cashier_shift_end_at', $this->nextCoverageEnd($currentShift, $now)->toIso8601String());

            return back()->with('success', 'Lembur dicatat. Shift aktif tetap sama.');
        }

        $replacementShift = $data['replacement_shift'];
        validator(['replacement_shift' => $replacementShift], [
            'replacement_shift' => [Rule::notIn([$currentShift])],
        ], ['replacement_shift.not_in' => 'Pilih shift yang berbeda untuk menggantikan rekan kerja.'])->validate();

        RegisterService::start($request, $replacementShift, true);
        $request->session()->put('cashier_shift_notice_handled_for', $endAt);
        $request->session()->put('cashier_shift', $replacementShift);
        $request->session()->put('cashier_shift_started_at', $now->toIso8601String());
        $request->session()->put('cashier_shift_end_at', $this->nextShiftEnd($replacementShift, $now)->toIso8601String());
        $request->session()->put('cashier_shift_overtime', false);

        return redirect('/transaksi')->with('success', 'Anda tercatat menggantikan Shift '.ucfirst($replacementShift).'.');
    }

    public function closeShift(Request $request)
    {
        abort_unless($request->user()->role === 'cashier', 403);
        RegisterService::finish($request);
        $request->session()->forget([
            'cashier_shift', 'cashier_shift_started_at', 'cashier_shift_end_at',
            'cashier_shift_overtime', 'cashier_shift_notice_handled_for',
        ]);
        $request->session()->put('cashier_shift_closed', true);

        return redirect('/report')->with('success', 'Shift ditutup. Lengkapi setoran tunai di menu Rekap kasir.');
    }

    public function destroy(Request $request)
    {
        if ($request->user()?->role === 'cashier') {
            RegisterService::finish($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    private function nextShiftEnd(string $shift, CarbonImmutable $from): CarbonImmutable
    {
        $end = $from->startOfDay()->setTime($shift === 'pagi' ? 15 : 22, 0);

        return $end->greaterThan($from) ? $end : $end->addDay();
    }

    private function nextCoverageEnd(string $shift, CarbonImmutable $from): CarbonImmutable
    {
        $end = $shift === 'pagi'
            ? $from->startOfDay()->setTime(22, 0)
            : $from->startOfDay()->addDay()->setTime(15, 0);

        return $end->greaterThan($from) ? $end : $end->addDay();
    }
}
