<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockLocation extends Model
{
    use BelongsToBranch;

    protected $fillable = ['name', 'type', 'member_id'];
}
