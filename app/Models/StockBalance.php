<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockBalance extends Model
{
    protected $fillable = ['product_id', 'stock_location_id', 'quantity'];

    public $timestamps = false;

    public function location()
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
