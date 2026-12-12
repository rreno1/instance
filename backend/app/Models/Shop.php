<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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

    public static function present(object $shop): array
    {
        $image = fn (string $kind): ?string => isset($shop->{$kind.'_image_path'})
            ? '/api/v1/store-images/'.$shop->id.'/'.$kind : null;

        return [
            'id' => $shop->id,
            'name' => $shop->name,
            'description' => $shop->description,
            'status' => $shop->status,
            'is_open' => (bool) $shop->is_open,
            'offers_pickup' => (bool) $shop->offers_pickup,
            'offers_delivery' => (bool) $shop->offers_delivery,
            'delivery_fee_cents' => $shop->delivery_fee_cents,
            'onboarded_at' => $shop->onboarded_at,
            'profile_image_url' => $image('profile'),
            'cover_image_url' => $image('cover'),
            'contact_phone' => $shop->contact_phone,
            'pickup_address' => $shop->pickup_address,
            'decision_reason' => $shop->decision_reason,
        ];
    }

    public static function audit(int $shop, User $actor, string $action, ?string $from, string $to, ?string $reason = null): void
    {
        DB::table('store_application_audits')->insert([
            'shop_id' => $shop, 'actor_id' => $actor->id, 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'created_at' => now(),
        ]);
    }
}
