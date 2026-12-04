<?php

namespace App\Http\Controllers\Admin;

use App\Services\AccountSettings;
use App\Services\StoreApplications;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StoreApplicationController
{
    public function invite(Request $request, StoreApplications $stores): JsonResponse
    {
        $this->authorizeAdmin($request);
        AccountSettings::normalizeEmail($request);
        $input = $request->validate(['email' => ['required', 'email', 'max:254', 'unique:users,email']]);

        return response()->json($stores->invite($request->user(), $input['email']), 201)
            ->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $filters = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'suspended'])]]);
        $apps = $this->applications()
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('shops.status', $status))
            ->orderByDesc('shops.id')->paginate(25)->withQueryString()->through($this->present(...));

        return response()->json($apps)->header('Cache-Control', 'no-store');
    }

    public function document(Request $request, int $shop): StreamedResponse
    {
        $this->authorizeAdmin($request);
        $path = DB::table('shops')->where('id', $shop)->value('business_document_path');
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $filename = 'tabo-store-'.$shop.'-document.'.$extension;

        return $disk->download($path, $filename, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function status(Request $request, int $shop, StoreApplications $stores): JsonResponse
    {
        $this->authorizeAdmin($request);
        $input = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'suspended'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $stores->decide($request->user(), $shop, $input['status'], $input['reason'] ?? null);

        return response()->json(['shop' => $this->present($this->applications()->where('shops.id', $shop)->first())])
            ->header('Cache-Control', 'no-store');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->is_admin && $request->user()->hasVerifiedEmail(), 403);
    }

    private function applications(): Builder
    {
        return DB::table('shops')->join('users', 'users.id', '=', 'shops.owner_id')->select([
            'shops.id', 'shops.name', 'shops.status', 'shops.created_at', 'shops.onboarded_at',
            'shops.decision_reason', 'shops.owner_id', 'users.name as owner_name',
            'users.email as owner_email', 'users.email_verified_at',
        ])->selectRaw('CASE WHEN shops.business_document_path IS NULL THEN 0 ELSE 1 END AS has_business_document');
    }

    private function present(object $shop): array
    {
        return [
            'id' => $shop->id, 'name' => $shop->name, 'status' => $shop->status,
            'created_at' => $shop->created_at, 'onboarded_at' => $shop->onboarded_at,
            'decision_reason' => $shop->decision_reason, 'has_business_document' => (bool) $shop->has_business_document,
            'owner' => [
                'id' => $shop->owner_id, 'name' => $shop->owner_name,
                'email' => $shop->owner_email, 'email_verified_at' => $shop->email_verified_at,
            ],
        ];
    }
}
