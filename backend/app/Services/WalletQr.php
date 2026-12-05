<?php

namespace App\Services;

use chillerlan\QRCode\Common\GDLuminanceSource;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QRCodeException;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WalletQr
{
    public const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png', 'max:2048', 'dimensions:max_width=4000,max_height=4000'];

    public function store(UploadedFile $file): string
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
        $fields = $this->fields($payload);
        $valid = ! $decoded->hasStructuredAppend() && ($fields['00'] ?? null) === '01'
            && ($fields['01'] ?? '11') === '11' && ($fields['58'] ?? null) === 'PH' && ($fields['53'] ?? null) === '608'
            && isset($fields['59'], $fields['63']) && ! array_intersect_key($fields, array_flip([54, 55, 56, 57]))
            && preg_match('/\A[0-9A-F]{4}\z/i', $fields['63'])
            && strtoupper($fields['63']) === $this->crc(substr($payload, 0, -4))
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

    public function image(?string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, 'tabo-payment-qr.png', [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function fields(string $payload): array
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

    private function crc(string $payload): string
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
