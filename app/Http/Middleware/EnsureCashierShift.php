<?php

namespace App\Http\Middleware;

use Closure;
use App\Services\RegisterService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCashierShift
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasHeader('X-Operating-Branch')
            && (int) $request->header('X-Operating-Branch') !== \App\Models\Branch::currentId()) {
            return \Inertia\Inertia::location(url('/'));
        }
        if ($request->user()->role !== 'cashier') {
            return $next($request);
        }
        $session = $request->session();
        if ($session->has('cashier_shift') && !$session->has('register_id')) {
            // Existing authenticated shifts started before the branch migration.
            RegisterService::start($request, $session->get('cashier_shift'));
        }
        if ($session->has('register_id')) {
            $active = RegisterService::active($request);
            if (!$request->isMethodSafe()) {
                return DB::transaction(function () use ($active, $next, $request) {
                    abort_unless($active->lockForUpdate()->first(), 403, 'Sesi kasir sudah berakhir.');
                    $active->update(['last_seen' => now()]);
                    return $next($request);
                });
            }
            if ($active->exists()) {
                $active->update(['last_seen' => now()]);
                return $next($request);
            }
            $session->forget(['register_id', 'cashier_shift', 'cashier_shift_end_at', 'cashier_shift_started_at']);
        }

        return $request->routeIs('dashboard', 'report', 'registers.*') ? $next($request) : redirect('/');
    }
}
