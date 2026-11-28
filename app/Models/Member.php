<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'notes'];

    public function location()
    {
        return $this->hasOne(StockLocation::class);
    }
}
