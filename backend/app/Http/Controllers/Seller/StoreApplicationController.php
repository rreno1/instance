<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Commerce\WalletPaymentController;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Throwable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StoreApplicationController
{
    public function register(Request $request): JsonResponse
    {
        abort_if($request->user(), 403, 'Sign out before registering a store.');
        abort_unless(User::mailReady(), 503, 'Email delivery is not available yet.');
        User::normalizeEmail($request);
        $input = $request->validate([
            'token' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'email' => ['required', 'email', 'max:254'],
            'name' => ['required', 'string', 'max:120'],
            'store_name' => ['required', 'string', 'max:120'],
            'password' => User::newPasswordRules(),
            'password_confirmation' => ['sometimes', 'required', 'same:password'],
            'business_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $user = $this->registerStore($input);
        $sent = User::sendVerificationCode($user);

        return response()->json([
            'email' => $user->email,
            'verification_sent' => $sent,
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === 'store' && ! $request->user()->is_admin && $request->user()->hasVerifiedEmail(), 403);
        $shop = DB::table('shops')->where('owner_id', $request->user()->id)->first();
        abort_unless($shop, 404);

        return response()->json(['shop' => Shop::present($shop)])->header('Cache-Control', 'no-store');
    }

    public function onboard(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === 'store' && ! $request->user()->is_admin && $request->user()->hasVerifiedEmail(), 403);
        $photo = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'];
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:1000'],
            'contact_phone' => ['required', 'string', 'max:30', 'regex:/\A\+?[\d\s().-]{7,30}\z/'],
            'pickup_address' => ['required_if:offers_pickup,1', 'nullable', 'string', 'max:500'],
            'offers_pickup' => ['required', 'boolean'],
            'offers_delivery' => ['required', 'boolean'],
            'delivery_fee_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'profile_image' => $photo,
            'cover_image' => $photo,
            'wallet_qr' => ['nullable', ...WalletPaymentController::IMAGE_RULES],
            'wallet_owner_confirmed' => ['exclude_without:wallet_qr', 'accepted'],
        ]);
        if (strlen(preg_replace('/\D/', '', $input['contact_phone'])) < 7) {
            throw ValidationException::withMessages(['contact_phone' => 'Enter a contact number with at least seven digits.']);
        }
        if (! $input['offers_pickup'] && ! $input['offers_delivery']) {
            throw ValidationException::withMessages(['offers_pickup' => 'Select pickup, store delivery, or both.']);
        }
        if ($input['offers_pickup'] && empty($input['pickup_address'])) {
            throw ValidationException::withMessages(['pickup_address' => 'Enter a pickup address.']);
        }
        $shop = $this->finishOnboarding($request->user(), $input);

        return response()->json(['shop' => Shop::present($shop)])->header('Cache-Control', 'no-store');
    }

    public function image(int $shop, string $kind): StreamedResponse
    {
        abort_unless(in_array($kind, ['profile', 'cover'], true), 404);
        $record = DB::table('shops')->where('id', $shop)->where('status', 'approved')->whereNotNull('onboarded_at')->first();
        $path = $record->{$kind.'_image_path'} ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function registerStore(array $input): User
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
                Shop::audit($shop, $user, 'submitted', null, 'pending');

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

    private function finishOnboarding(User $user, array $input): object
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
                $paths['wallet_qr_path'] = WalletPaymentController::storeQr($input['wallet_qr']);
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
                Shop::audit($shop->id, $user, 'onboarded', 'approved', 'approved');

                return DB::table('shops')->find($shop->id);
            }, 3);
        } catch (Throwable $error) {
            if ($paths !== []) {
                Storage::disk('local')->delete(array_values($paths));
            }
            throw $error;
        }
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
}
