<?php

namespace App\Http\Controllers\Commerce;

use App\Models\Order;
use App\Models\OrderMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use chillerlan\QRCode\Common\GDLuminanceSource;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QRCodeException;
use chillerlan\QRCode\QROptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class WalletPaymentController
{
    public function image(Request $request, int $order): StreamedResponse
    {
        $row = DB::table('orders')->where(['id' => $order, 'buyer_id' => $request->user()->id])->first();
        abort_unless($row && Order::canPay($row, DB::table('shops')->where(['id' => $row->shop_id, 'status' => 'approved'])->exists()), 404);

        return self::qrImage($row->wallet_qr_path);
    }

    public function report(Request $request, int $order): Response
    {
        $input = $request->validate(['reference' => ['required', 'string', 'regex:/\A[A-Z0-9-]{5,64}\z/i', 'regex:/[A-Z0-9]/i']]);
        $reference = strtoupper(str_replace('-', '', $input['reference']));
        if (strlen($reference) < 5) {
            throw ValidationException::withMessages(['reference' => 'Enter at least five letters or digits from your wallet reference.']);
        }
        $this->recordReport($request->user()->id, $order, $reference);

        return response()->noContent();
    }

    public function decide(Request $request, int $order): Response
    {
        $input = $request->validate(['confirmed' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:1']]);
        $this->recordDecision($request->user()->id, $order, (bool) $input['confirmed'], (int) $input['version']);

        return response()->noContent();
    }

    public function configure(Request $request): JsonResponse
    {
        $input = $request->validate([
            'wallet_qr' => ['required', ...self::IMAGE_RULES],
            'wallet_owner_confirmed' => ['accepted'],
        ]);
        $path = self::storeQr($input['wallet_qr']);
        try {
            DB::transaction(function () use ($request, $path): void {
                $shop = DB::table('shops')->where('owner_id', $request->user()->id)->lockForUpdate()->first();
                abort_unless($shop?->status === 'approved' && $shop->onboarded_at, 403);
                DB::table('shops')->where('id', $shop->id)->update(['wallet_qr_path' => $path, 'updated_at' => now()]);
            }, 3);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return response()->json(['has_wallet_qr' => true])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request): StreamedResponse
    {
        return self::qrImage(DB::table('shops')->where('owner_id', $request->user()->id)->where('status', 'approved')->value('wallet_qr_path'));
    }

    private function recordReport(int $buyer, int $id, string $reference): void
    {
        try {
            DB::transaction(function () use ($buyer, $id, $reference): void {
                $target = DB::table('orders')->where(['id' => $id, 'buyer_id' => $buyer])->first(['shop_id']);
                abort_unless($target, 404);
                $shop = DB::table('shops')->where('id', $target->shop_id)->lockForUpdate()->first();
                $order = DB::table('orders')->where(['id' => $id, 'buyer_id' => $buyer])->lockForUpdate()->first();
                abort_unless($order, 404);
                if ($order->wallet_payment_status === 'reported' && $order->wallet_reference === $reference) {
                    return;
                }
                abort_unless($shop?->status === 'approved' && $order->status === 'accepted'
                    && $order->wallet_qr_path && in_array($order->wallet_payment_status, ['unpaid', 'not_found'], true),
                    409, 'This order is not accepting a payment report.');
                DB::table('orders')->where('id', $id)->update([
                    'wallet_payment_status' => 'reported', 'wallet_reference' => $reference,
                    'wallet_report_version' => $order->wallet_report_version + 1, 'wallet_reported_at' => now(), 'wallet_decided_at' => null, 'updated_at' => now(),
                ]);
                $this->notice($id, $buyer, 'Payment reported. Check the transaction reference and amount in your wallet before confirming payment.');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'This reference has already been used for another order at this store.']);
        }
    }

    private function recordDecision(int $seller, int $id, bool $confirmed, int $version): void
    {
        DB::transaction(function () use ($seller, $id, $confirmed, $version): void {
            $shop = DB::table('shops')->where('owner_id', $seller)->lockForUpdate()->first();
            abort_unless($shop?->status === 'approved' && $shop->onboarded_at, 403);
            $order = DB::table('orders')->where(['id' => $id, 'shop_id' => $shop->id])->lockForUpdate()->first();
            abort_unless($order, 404);
            if ($order->wallet_payment_status === ($confirmed ? 'paid' : 'not_found')
                && (int) $order->wallet_report_version === $version) {
                return;
            }
            abort_unless($order->status === 'accepted' && $order->wallet_payment_status === 'reported'
                && (int) $order->wallet_report_version === $version, 409, 'This report changed. Reload the order before reviewing payment.');
            DB::table('orders')->where('id', $id)->update([
                'wallet_payment_status' => $confirmed ? 'paid' : 'not_found',
                'wallet_reference' => $confirmed ? $order->wallet_reference : null,
                'wallet_decided_at' => now(), 'updated_at' => now(),
            ]);
            $this->notice($id, $seller, $confirmed ? 'The store confirmed your payment.'
                : 'The store could not match your transfer. Check your wallet and reference before reporting it again. Do not send a second payment.');
        }, 3);
    }

    private function notice(int $order, int $sender, string $body): void
    {
        OrderMessage::appendForOrder($order, $sender, $body, notice: true);
    }

    public const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png', 'max:2048', 'dimensions:max_width=4000,max_height=4000'];

    public static function storeQr(UploadedFile $file): string
    {
        $image = @imagecreatefromstring($file->get());
        if (! $image) {
            throw ValidationException::withMessages(['wallet_qr' => 'Choose a valid JPG or PNG image.']);
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 1000 / max($width, $height));
        $sample = imagecreatetruecolor(max(1, (int) ($width * $scale)), max(1, (int) ($height * $scale)));
        imagefill($sample, 0, 0, imagecolorallocate($sample, 255, 255, 255));
        imagecopyresampled($sample, $image, 0, 0, 0, 0, imagesx($sample), imagesy($sample), $width, $height);
        unset($image);

        try {
            $decoded = (new QRCode)->readFromSource(new GDLuminanceSource($sample));
        } catch (QRCodeException) {
            throw ValidationException::withMessages(['wallet_qr' => 'Could not read the QR. Upload a clear JPG or PNG from your wallet app.']);
        }

        $payload = (string) $decoded;
        $fields = self::fields($payload);
        $valid = ! $decoded->hasStructuredAppend() && ($fields['00'] ?? null) === '01'
            && ($fields['01'] ?? '11') === '11' && ($fields['58'] ?? null) === 'PH' && ($fields['53'] ?? null) === '608'
            && isset($fields['59'], $fields['63']) && ! array_intersect_key($fields, array_flip([54, 55, 56, 57]))
            && preg_match('/\A[0-9A-F]{4}\z/i', $fields['63'])
            && strtoupper($fields['63']) === self::crc(substr($payload, 0, -4))
            && array_filter(array_keys($fields), fn ($tag) => (int) $tag >= 2 && (int) $tag <= 51);
        if (! $valid) {
            throw ValidationException::withMessages(['wallet_qr' => 'Upload a reusable Philippine receive-money QR without an amount or fee.']);
        }

        // Render only the validated code. Never serve the original screenshot or its metadata.
        $options = new QROptions(['outputType' => QRCode::OUTPUT_IMAGE_PNG, 'outputBase64' => false, 'scale' => 7]);
        $png = (new QRCode($options))->render($payload);
        $path = 'wallet-qrs/'.Str::uuid().'.png';
        abort_unless(Storage::disk('local')->put($path, $png, 'private'), 503, 'File storage is temporarily unavailable.');

        return $path;
    }

    private static function qrImage(?string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, 'tabo-payment-qr.png', [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private static function fields(string $payload): array
    {
        if (! mb_check_encoding($payload, 'UTF-8') || strlen($payload) > 1024 || ! str_starts_with($payload, '000201')) {
            return [];
        }

        $fields = [];
        $size = mb_strlen($payload);
        for ($i = 0; $i < $size;) {
            $header = mb_substr($payload, $i, 4);
            if (! preg_match('/\A[0-9]{4}\z/', $header)) {
                return [];
            }
            $id = substr($header, 0, 2);
            $length = (int) substr($header, 2, 2);
            $i += 4;
            if ($length < 1 || $i + $length > $size || isset($fields[$id]) || ($id === '63' && $i + $length !== $size)) {
                return [];
            }
            $fields[$id] = mb_substr($payload, $i, $length);
            $i += $length;
        }

        return $fields;
    }

    private static function crc(string $payload): string
    {
        $crc = 0xFFFF;
        foreach (str_split($payload) as $byte) {
            $crc ^= ord($byte) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc << 1) ^ ($crc & 0x8000 ? 0x1021 : 0)) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
