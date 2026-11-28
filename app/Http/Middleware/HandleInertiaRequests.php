<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request), 'auth' => [
            'user' => $request->user()?->only('name', 'email', 'role'),
            'shift' => $request->session()->get('cashier_shift'),
            'shift_started_at' => $request->session()->get('cashier_shift_started_at'),
            'shift_end_at' => $request->session()->get('cashier_shift_end_at'),
            'shift_notice_handled_for' => $request->session()->get('cashier_shift_notice_handled_for'),
            'shift_overtime' => (bool) $request->session()->get('cashier_shift_overtime', false),
            'shift_closed' => (bool) $request->session()->get('cashier_shift_closed', false),
            'server_now' => now('Asia/Jakarta')->toIso8601String(),
        ], 'flash' => ['success' => fn () => $request->session()->get('success')]];
    }
}
