<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['customer_id', 'name', 'phone', 'address', 'payment_preference'])]
final class CustomerProfile extends Model {}
