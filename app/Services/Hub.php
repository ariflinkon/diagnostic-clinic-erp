<?php

namespace App\Services;

use App\Models\Org;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** The website that keeps accounts, packages and payments. Both sides sign what they send (docs/online-tools.md there). */
final class Hub
{
    public static function signature(string $direction, string $path, string $time, string $body): string
    {
        return hash_hmac('sha256', implode("\n", [$direction, $path, $time, hash('sha256', $body)]), self::secret());
    }

    public static function url(string $path): string
    {
        return rtrim((string) config('clinic.hub.url'), '/').'/'.ltrim($path, '/');
    }

    public static function startUrl(): string
    {
        return self::url('tools/'.config('clinic.code').'/start');
    }

    public static function openUrl(string $state, bool $admin = false): string
    {
        return self::url('tools/'.config('clinic.code').'/open').'?'.http_build_query(['state' => $state] + ($admin ? ['area' => 'admin'] : []));
    }

    /** Ends the session on the website too. */
    public static function closeUrl(int $user): string
    {
        $time = (string) time();

        return self::url('tools/'.config('clinic.code').'/close').'?'.http_build_query(['time' => $time, 'signature' => self::signature('tool-to-site', "close/$user", $time, '')]);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public static function call(string $name, array $data, int $seconds = 6): array
    {
        $path = '/api/tools/'.config('clinic.code')."/$name";
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        $time = (string) time();

        return Http::withBody($body)->acceptJson()->timeout($seconds)->withHeaders(['X-GX-Timestamp' => $time, 'X-GX-Signature' => self::signature('tool-to-site', $path, $time, $body)])->post(self::url($path))->throw()->json();
    }

    /** A call from the website: signed, at most a minute old, and for this address. */
    public static function verify(Request $request): bool
    {
        $time = (string) $request->header('X-GX-Timestamp');

        return filled(config('clinic.hub.secret')) && ctype_digit($time) && abs(time() - (int) $time) <= 60
            && hash_equals(self::signature('site-to-tool', '/'.$request->path(), $time, $request->getContent()), strtolower((string) $request->header('X-GX-Signature')));
    }

    /** Asks again what the owner bought. When the website is silent the last answer stays. */
    public static function refresh(Org $org): void
    {
        if ($org->is_demo || blank(config('clinic.hub.secret')) || $org->access_at?->gt(now()->subMinutes(config('clinic.hub.access_minutes')))) {
            return;
        }
        // Noted first, so a silent website is not asked on every page.
        $org->forceFill(['access_at' => now()])->save();
        try {
            self::store($org, self::call('access', ['user' => $org->owner->hub_id], 3)['access'] ?? null);
        } catch (Throwable $e) {
            Log::info('The website did not answer about a licence: '.$e::class);
        }
    }

    /** @param array<string, mixed>|null $access as the website tells it */
    public static function store(Org $org, ?array $access): void
    {
        $running = (bool) ($access['active'] ?? false);
        $trial = (bool) ($access['trial'] ?? false);
        $org->forceFill(['access' => $access, 'access_at' => now(), 'tried_at' => $org->tried_at ?? ($running && $trial ? now() : null), 'paid_at' => $org->paid_at ?? ($running && ! $trial ? now() : null)])->save();
    }

    private static function secret(): string
    {
        return config('clinic.hub.secret') ?: throw new RuntimeException('HUB_SECRET is not set.');
    }
}
