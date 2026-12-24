<?php

namespace App\Http\Middleware;

use App\Services\Hub;
use App\Support\Platform;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Only the website, by its signature. A change of an administrator also needs who and why, happens once, and is written down. */
class FromSite
{
    public function handle(Request $request, Closure $next, string $kind = 'ask'): Response
    {
        if (! Hub::verify($request)) {
            return response()->json(['message' => 'Unsigned'], 401);
        }
        if ($kind === 'ask') {
            return $next($request);
        }
        $data = $request->validate(['admin' => 'required|integer|min:1', 'reason' => 'required|string|min:3|max:500', 'request' => 'required|uuid']);
        $key = 'site-change:'.$data['request'];
        if (! Cache::add($key, true, now()->addHours(2))) {
            return response()->json(['message' => 'This change was sent already. Load the page again to see whether it is there.'], 409);
        }
        $answer = $next($request);
        if ($answer->isSuccessful()) {
            Platform::log($data['admin'], str_replace('site/admin/', '', $request->path()), $data['reason'], self::brief($request));
        } else {
            // It was refused, so it may be corrected and sent again.
            Cache::forget($key);
        }

        return $answer;
    }

    /** What was changed, without keys and pictures. @return array<string, mixed> */
    private static function brief(Request $request): array
    {
        $all = $request->except(['admin', 'reason', 'request', 'pictures']);
        array_walk_recursive($all, function (&$v, $k) {
            $k === 'key' && filled($v) && $v = '***';
        });

        return $all;
    }
}
