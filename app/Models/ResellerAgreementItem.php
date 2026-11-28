<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResellerAgreementItem extends Model
{
    protected $fillable = ['reseller_agreement_id', 'product_id', 'quantity', 'unit_price'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
