<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentItem extends Model
{
    protected $fillable = ['document_id', 'product_id', 'stock_location_id', 'quantity', 'unit_price', 'original_item_id', 'condition'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2'];
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function original()
    {
        return $this->belongsTo(self::class, 'original_item_id');
    }
}
