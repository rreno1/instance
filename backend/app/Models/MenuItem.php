<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class MenuItem extends Model
{
    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'is_available' => 'boolean'];
    }
}
