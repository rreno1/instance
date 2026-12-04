<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Shop extends Model
{
    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'offers_pickup' => 'boolean',
            'offers_delivery' => 'boolean',
            'delivery_fee_cents' => 'integer',
        ];
    }
}
