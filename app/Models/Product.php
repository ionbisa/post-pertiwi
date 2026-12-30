<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = ['sku', 'category', 'supplier', 'name', 'color', 'size', 'selling_price', 'member_price', 'reseller_price', 'photo_path'];

    public const CATEGORIES = ['Pajamas', 'One Set', 'Daster', 'Gamis', 'Mukenah'];
    public const WITHOUT_SIZE = 'Tanpa ukuran';

    public const CUSTOMER_TIERS = ['member' => 'Member', 'reseller' => 'Reseller', 'public' => 'Umum'];

    public static function defaultCustomerPrices(string $category): array
    {
        return match ($category) {
            'Daster' => ['member_price' => 62000, 'reseller_price' => 71000, 'selling_price' => 86000],
            'Pajamas', 'One Set' => ['member_price' => 125000, 'reseller_price' => 140000, 'selling_price' => 185000],
            default => ['member_price' => 0, 'reseller_price' => 0, 'selling_price' => 0],
        };
    }

    public function priceFor(string $tier): string
    {
        return (string) match ($tier) {
            'member' => $this->member_price,
            'reseller' => $this->reseller_price,
            'public' => $this->selling_price,
        };
    }

    protected $hidden = ['photo_path'];

    protected $appends = ['photo_url', 'thumbnail_url'];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'member_price' => 'decimal:2',
            'reseller_price' => 'decimal:2',
            'warehouse_stock' => 'integer',
        ];
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? route('products.photo', ['product' => $this, 'v' => hash('sha256', $this->photo_path)], false) : null;
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->photo_url ? $this->photo_url.'&thumbnail=1' : null;
    }

    public function balances()
    {
        return $this->hasMany(StockBalance::class);
    }
}
