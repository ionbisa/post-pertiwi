<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request), 'auth' => ['user' => $request->user()?->only('name', 'email', 'role'), 'shift' => $request->session()->get('cashier_shift'), 'shift_started_at' => $request->session()->get('cashier_shift_started_at'), 'server_now' => now('Asia/Jakarta')->toIso8601String()], 'flash' => ['success' => fn () => $request->session()->get('success')]];
    }
}
