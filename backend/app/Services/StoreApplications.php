<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class StoreApplications
{
    public function __construct(private readonly WalletQr $walletQr) {}

    public function invite(User $admin, string $email): array
    {
        $token = bin2hex(random_bytes(32));
        $expires = now()->addDays(3);
        DB::table('store_invitations')->insert([
            'email' => $email,
            'token_digest' => hash('sha256', $token),
            'created_by' => $admin->id,
            'created_at' => now(),
            'expires_at' => $expires,
        ]);

        return [
            'url' => rtrim(config('app.url'), '/').'/store/register#token='.$token,
            'expires_at' => $expires->toISOString(),
        ];
    }

    public function register(array $input): User
    {
        $digest = hash('sha256', $input['token']);
        $available = DB::table('store_invitations')->where('token_digest', $digest)
            ->where('email', $input['email'])->whereNull('used_at')->where('expires_at', '>', now());

        if (! $available->exists()) {
            $this->unavailableInvite();
        }

        $path = $this->store($input['business_document'], 'business-documents');
        try {
            return DB::transaction(function () use ($input, $available, $path): User {
                if (! $available->lockForUpdate()->first()) {
                    $this->unavailableInvite();
                }
                if (User::query()->where('email', $input['email'])->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email address already has an account.']);
                }

                $user = new User;
                $user->forceFill([
                    'role' => 'store',
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'password' => $input['password'],
                ])->save();

                $shop = DB::table('shops')->insertGetId([
                    'owner_id' => $user->id,
                    'name' => $input['store_name'],
                    'status' => 'pending',
                    'business_document_path' => $path,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $available->update(['used_at' => now()]);
                $this->audit($shop, $user, 'submitted', null, 'pending');

                return $user;
            }, 3);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            if ($error instanceof UniqueConstraintViolationException
                && User::query()->where('email', $input['email'])->exists()) {
                throw ValidationException::withMessages(['email' => 'This email address already has an account.']);
            }
            throw $error;
        }
    }

    public function decide(User $admin, int $shopId, string $status, ?string $reason): object
    {
        return DB::transaction(function () use ($admin, $shopId, $status, $reason): object {
            $shop = DB::table('shops')->where('id', $shopId)->lockForUpdate()->first();
            abort_unless($shop, 404);
            $owner = User::query()->find($shop->owner_id);
            $valid = match ($status) {
                'approved', 'rejected' => $shop->status === 'pending'
                    && $owner?->role === 'store'
                    && $owner->hasVerifiedEmail()
                    && $shop->business_document_path !== null,
                'suspended' => $shop->status === 'approved',
                default => false,
            };
            abort_unless($valid, 409, 'This action is not available for the store’s current status.');

            DB::table('shops')->where('id', $shopId)->update([
                'status' => $status,
                'is_open' => false,
                'decision_reason' => $reason,
                'updated_at' => now(),
            ]);
            $this->audit($shopId, $admin, $status, $shop->status, $status, $reason);

            return DB::table('shops')->find($shopId);
        }, 3);
    }

    public function onboard(User $user, array $input): object
    {
        $old = DB::table('shops')->where('owner_id', $user->id)->first();
        abort_unless($old, 404);
        abort_unless($old->status === 'approved' && $old->onboarded_at === null, 409,
            'Store onboarding is available once your application is approved.');
        $paths = [];

        try {
            $paths['profile_image_path'] = $this->store($input['profile_image'], 'store-images');
            $paths['cover_image_path'] = $this->store($input['cover_image'], 'store-images');
            if (isset($input['wallet_qr'])) {
                $paths['wallet_qr_path'] = $this->walletQr->store($input['wallet_qr']);
            }

            return DB::transaction(function () use ($user, $input, $paths, $old): object {
                $shop = DB::table('shops')->where('id', $old->id)->lockForUpdate()->first();
                abort_unless($shop?->status === 'approved' && $shop->onboarded_at === null, 409,
                    'Store onboarding is available once your application is approved.');
                DB::table('shops')->where('id', $shop->id)->update($paths + [
                    'name' => $input['name'],
                    'description' => $input['description'],
                    'contact_phone' => $input['contact_phone'],
                    'pickup_address' => $input['pickup_address'] ?? null,
                    'offers_pickup' => (bool) $input['offers_pickup'],
                    'offers_delivery' => (bool) $input['offers_delivery'],
                    'delivery_fee_cents' => $input['offers_delivery'] ? ($input['delivery_fee_cents'] ?? 0) : 0,
                    'onboarded_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->audit($shop->id, $user, 'onboarded', 'approved', 'approved');

                return DB::table('shops')->find($shop->id);
            }, 3);
        } catch (Throwable $error) {
            if ($paths !== []) {
                Storage::disk('local')->delete(array_values($paths));
            }
            throw $error;
        }
    }

    public function present(object $shop): array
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

    private function unavailableInvite(): never
    {
        throw ValidationException::withMessages(['token' => 'This invitation is invalid or expired for this email.']);
    }

    private function store(UploadedFile $file, string $directory): string
    {
        $path = Storage::disk('local')->putFile($directory, $file, 'private');
        abort_unless($path !== false, 503, 'File storage is temporarily unavailable.');

        return $path;
    }

    private function audit(int $shop, User $actor, string $action, ?string $from, string $to, ?string $reason = null): void
    {
        DB::table('store_application_audits')->insert([
            'shop_id' => $shop, 'actor_id' => $actor->id, 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'created_at' => now(),
        ]);
    }
}
