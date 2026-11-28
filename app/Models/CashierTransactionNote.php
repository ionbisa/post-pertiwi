<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashierTransactionNote extends Model
{
    protected $fillable = ['transaction_type', 'transaction_id', 'created_by', 'cashier_shift', 'note'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
