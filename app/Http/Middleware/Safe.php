<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Headers of every page. */
class Safe
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->user() && app()->setLocale($request->user()->locale === 'en' ? 'en' : 'bn');
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        foreach (['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN', 'Referrer-Policy' => 'same-origin', 'Permissions-Policy' => 'geolocation=(), microphone=(), camera=(self), serial=(self)', 'X-Robots-Tag' => 'noindex',
            // Only scripts of this tool run, and a page can send nothing to another place.
            'Content-Security-Policy' => Vite::isRunningHot() ? '' : "default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:{$this->fonts()}; frame-src 'self' blob:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'"] as $name => $value) {
            $value === '' || $response->headers->has($name) || $response->headers->set($name, $value);
        }
        $request->isSecure() && $response->headers->set('Strict-Transport-Security', 'max-age=31536000');

        return $response;
    }

    /** The fonts of the store may lie on the website. */
    private function fonts(): string
    {
        $url = parse_url((string) config('clinic.hub.url'));

        return isset($url['scheme'], $url['host']) ? " {$url['scheme']}://{$url['host']}" : '';
    }
}
