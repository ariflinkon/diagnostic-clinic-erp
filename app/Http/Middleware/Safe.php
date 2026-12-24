<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Headers of every page. */
class Safe
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->user() && app()->setLocale($request->user()->locale === 'en' ? 'en' : 'bn');
        $response = $next($request);
        foreach (['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN', 'Referrer-Policy' => 'same-origin', 'Permissions-Policy' => 'geolocation=(), microphone=(), camera=(self), serial=(self)', 'X-Robots-Tag' => 'noindex'] as $name => $value) {
            $response->headers->has($name) || $response->headers->set($name, $value);
        }
        $request->isSecure() && $response->headers->set('Strict-Transport-Security', 'max-age=31536000');

        return $response;
    }
}
