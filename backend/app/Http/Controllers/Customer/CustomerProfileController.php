<?php

namespace App\Http\Controllers\Customer;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CustomerProfileController
{
    public function show(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        return $this->profile(CustomerProfile::query()->where('customer_id', $customer)->first());
    }

    public function update(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30', 'regex:/^[0-9+() .-]+$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'payment_preference' => ['required', Rule::in(['cash', 'e_wallet'])],
        ]);
        if (strlen(preg_replace('/\D/', '', $input['phone'])) < 7) {
            throw ValidationException::withMessages(['phone' => 'Enter a contact number with at least seven digits.']);
        }
        $input['address'] ??= null;
        $profile = DB::transaction(function () use ($customer, $input): CustomerProfile {
            User::query()->whereKey($customer)->lockForUpdate()->firstOrFail();

            return CustomerProfile::query()->updateOrCreate(['customer_id' => $customer], $input);
        }, 3);

        return $this->profile($profile);
    }

    private function customer(Request $request): int
    {
        $user = $request->user();
        abort_unless(($user->role ?? 'customer') === 'customer' && ! $user->is_admin, 403);

        return $user->id;
    }

    private function profile(?CustomerProfile $profile): JsonResponse
    {
        return response()->json(['profile' => $profile?->only(['name', 'phone', 'address', 'payment_preference'])])
            ->header('Cache-Control', 'no-store');
    }
}
