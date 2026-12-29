<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterService
{
    public static function cutoff()
    {
        return now()->subMinutes((int) config('session.lifetime'));
    }

    public static function start(Request $request, string $shift, bool $replace = false): void
    {
        if (!$request->session()->has('register_token')) {
            $request->session()->put('register_token', bin2hex(random_bytes(32)));
        }
        $id = DB::transaction(function () use ($request, $shift, $replace) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->role === 'cashier', 403);
            $hash = hash('sha256', (string) $request->session()->get('register_token'));
            $active = DB::table('register_sessions')->where('active_user', $user->id)->lockForUpdate()->first();
            if ($active) {
                $mine = $active->session_hash === $hash;
                if (!$mine && $active->last_seen >= self::cutoff()->toDateTimeString()) {
                    throw ValidationException::withMessages(['shift' => 'Akun Anda masih aktif di perangkat lain. Keluar dari perangkat tersebut terlebih dahulu.']);
                }
                if ($mine && !$replace && $active->shift === $shift) {
                    return $active->id;
                }
                DB::table('register_sessions')->where('id', $active->id)->update([
                    'active_user' => null, 'ended_at' => $mine ? now() : $active->last_seen,
                ]);
            }
            return DB::table('register_sessions')->insertGetId([
                'branch_id' => $user->branch_id, 'user_id' => $user->id, 'operator' => $user->name,
                'shift' => $shift, 'work_date' => today()->toDateString(), 'active_user' => $user->id,
                'session_hash' => $hash, 'started_at' => now(), 'last_seen' => now(),
            ]);
        });
        $request->session()->put('register_id', $id);
    }

    public static function active(Request $request)
    {
        return DB::table('register_sessions')->where('id', $request->session()->get('register_id'))
            ->where('active_user', $request->user()->id)->where('branch_id', $request->user()->branch_id)
            ->where('session_hash', hash('sha256', (string) $request->session()->get('register_token')));
    }

    public static function finish(Request $request): void
    {
        self::active($request)->update(['ended_at' => now(), 'active_user' => null]);
        $request->session()->forget(['register_id','register_token']);
    }
}
