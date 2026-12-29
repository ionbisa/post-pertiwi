<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'payment_method', 'request_key', 'number', 'type', 'occurred_at', 'channel', 'member_id',
        'customer', 'customer_phone', 'customer_address', 'customer_tier', 'created_by', 'notes', 'reseller_agreement_id', 'cashier_shift',
        'reseller_total_due_snapshot', 'reseller_total_paid_snapshot', 'reseller_balance_snapshot', 'reseller_fully_settled_snapshot',
    ];

    public function items()
    {
        return $this->hasMany(DocumentItem::class)->where('quantity', '>', 0);
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function resellerAgreement()
    {
        return $this->belongsTo(ResellerAgreement::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
