<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

trait BelongsToBranch
{
    protected static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', fn (Builder $q) =>
            $q->where($q->qualifyColumn('branch_id'), Branch::currentId()));
        static::creating(function ($model) {
            $model->branch_id = Branch::currentId();
            if (($model instanceof Document || $model instanceof ResellerPayment) && auth()->user()?->role === 'cashier') {
                $model->register_session_id = request()->session()->get('register_id');
            }
        });
    }
}
