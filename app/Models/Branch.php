<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    public $timestamps = false;
    protected $fillable = ['name'];

    public static function currentId(): int
    {
        $user = auth()->user();
        if ($user?->role === 'master_admin' && request()->hasSession()) {
            return (int) session('operating_branch', $user->branch_id);
        }
        return (int) ($user?->branch_id ?? 1);
    }
}
