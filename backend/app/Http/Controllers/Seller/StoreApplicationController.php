<?php

namespace App\Http\Controllers\Seller;

use App\Services\AccountSettings;
use App\Services\EmailVerificationCodes;
use App\Services\StoreApplications;
use App\Services\WalletQr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StoreApplicationController
{
    public function register(Request $request, StoreApplications $stores, EmailVerificationCodes $codes): JsonResponse
    {
        abort_if($request->user(), 403, 'Sign out before registering a store.');
        abort_unless(AccountSettings::mailReady(), 503, 'Email delivery is not available yet.');
        AccountSettings::normalizeEmail($request);
        $input = $request->validate([
            'token' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'email' => ['required', 'email', 'max:254'],
            'name' => ['required', 'string', 'max:120'],
            'store_name' => ['required', 'string', 'max:120'],
            'password' => AccountSettings::newPasswordRules(),
            'password_confirmation' => ['sometimes', 'required', 'same:password'],
            'business_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $user = $stores->register($input);
        $sent = $codes->send($user);

        return response()->json([
            'email' => $user->email,
            'verification_sent' => $sent,
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, StoreApplications $stores): JsonResponse
    {
        abort_unless($request->user()?->role === 'store' && $request->user()->hasVerifiedEmail(), 403);
        $shop = DB::table('shops')->where('owner_id', $request->user()->id)->first();
        abort_unless($shop, 404);

        return response()->json(['shop' => $stores->present($shop)])->header('Cache-Control', 'no-store');
    }

    public function onboard(Request $request, StoreApplications $stores): JsonResponse
    {
        abort_unless($request->user()?->role === 'store' && $request->user()->hasVerifiedEmail(), 403);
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
            'wallet_qr' => ['nullable', ...WalletQr::IMAGE_RULES],
            'wallet_owner_confirmed' => ['exclude_without:wallet_qr', 'accepted'],
        ]);
        if (! $input['offers_pickup'] && ! $input['offers_delivery']) {
            throw ValidationException::withMessages(['offers_pickup' => 'Select pickup, store delivery, or both.']);
        }
        if ($input['offers_pickup'] && empty($input['pickup_address'])) {
            throw ValidationException::withMessages(['pickup_address' => 'Enter a pickup address.']);
        }
        $shop = $stores->onboard($request->user(), $input);

        return response()->json(['shop' => $stores->present($shop)])->header('Cache-Control', 'no-store');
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
}
