<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecureApiResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        return self::headers($request, $next($request));
    }

    public static function headers(Request $request, Response $response): Response
    {
        if (! $request->is('api/*')) {
            return $response;
        }

        // Only successful, intentionally public catalog responses may be cached.
        $publicCatalog = $request->isMethod('GET')
            && $request->is('api/v1/catalog')
            && $response->isSuccessful()
            && $response->headers->hasCacheControlDirective('public');
        if (! $publicCatalog) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        }

        return $response;
    }
}
