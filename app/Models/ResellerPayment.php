<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResellerPayment extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'reseller_agreement_id', 'type', 'created_by', 'cashier_shift', 'paid_at', 'amount', 'method', 'notes',
        'total_due_snapshot', 'total_paid_snapshot', 'balance_snapshot', 'fully_settled_snapshot',
        'proof_path',
    ];

    public function agreement()
    {
        return $this->belongsTo(ResellerAgreement::class, 'reseller_agreement_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
