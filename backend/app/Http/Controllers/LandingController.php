<?php

namespace App\Http\Controllers;

final class LandingController
{
    public function home()
    {
        return $this->landing();
    }

    public function redirect()
    {
        return redirect('/', 301);
    }

    public function reset()
    {
        return $this->landing('reset');
    }

    public function invitation()
    {
        return $this->landing('invite');
    }

    private function landing(?string $handoff = null)
    {
        return response()->view('landing', ['handoff' => $handoff])
            ->header('Cache-Control', $handoff ? 'no-store' : 'public, max-age=300')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'")
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
