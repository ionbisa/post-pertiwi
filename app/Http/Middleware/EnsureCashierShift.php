<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCashierShift
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role === 'cashier'
            && ! $request->session()->has('cashier_shift')
            && ! $request->routeIs('dashboard', 'report')) {
            return redirect('/');
        }

        return $next($request);
    }
}
