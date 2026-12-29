<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ResellerAgreement extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'request_key', 'member_id', 'created_by', 'pickup_date', 'return_due_date', 'payment_schedule_type',
        'payment_days', 'payment_dates', 'payment_day_of_month', 'payment_method',
        'return_value_handling', 'notes', 'status',
    ];

    protected function casts(): array
    {
        return ['payment_days' => 'array', 'payment_dates' => 'array'];
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function items()
    {
        return $this->hasMany(ResellerAgreementItem::class);
    }

    public function payments()
    {
        return $this->hasMany(ResellerPayment::class);
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    public function synchronizeStatus(): void
    {
        if ($this->status !== 'active') return;

        $issued = (int) $this->items()->sum('quantity');
        $sold = (int) DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $this->id)->where('d.type', 'consignment_sale')->sum('i.quantity');
        $returned = (int) DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->where('d.reseller_agreement_id', $this->id)->where('d.type', 'consignment_return')->sum('i.quantity');
        $gross = (float) $this->items()->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as total')->value('total');
        $returnedValue = (float) DB::table('documents as d')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->join('reseller_agreement_items as ai', function ($join) {
                $join->on('ai.product_id', '=', 'i.product_id')->where('ai.reseller_agreement_id', '=', $this->id);
            })->where('d.reseller_agreement_id', $this->id)->where('d.type', 'consignment_return')
            ->selectRaw('COALESCE(SUM(i.quantity * ai.unit_price), 0) as total')->value('total');
        $paid = (float) $this->payments()->where('type', 'payment')->sum('amount');
        $refunded = (float) $this->payments()->where('type', 'refund')->sum('amount');
        $netAmount = max(0, $gross - $returnedValue);
        $paymentSettled = $this->return_value_handling === 'refund'
            ? (abs(($paid - $refunded) - $netAmount) < 0.01)
            : ($paid - $refunded >= $netAmount);

        if ($issued > 0 && $sold + $returned >= $issued && $paymentSettled) {
            $this->update(['status' => 'completed']);
        }
    }
}
