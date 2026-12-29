<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use App\Models\Branch;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [...parent::share($request), 'auth' => [
            'user' => $user ? [
                'branch' => Branch::whereKey(Branch::currentId())->value('name'),
                'branch_id' => Branch::currentId(),
                'branches' => $user->role === 'master_admin' ? Branch::orderBy('name')->get() : [],
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'photo_url' => $user->profile_photo_path ? route('profile.photo') : null,
            ] : null,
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
