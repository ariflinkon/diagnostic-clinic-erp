<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** What an administrator of the product decides for every organisation. The value before the last one is kept, and who changed what is in platform_log. */
final class Platform
{
    /** @return array<array-key, mixed>|null */
    public static function get(string $key): ?array
    {
        return self::row($key)['now'] ?? null;
    }

    /** @return array<array-key, mixed>|null */
    public static function before(string $key): ?array
    {
        return self::row($key)['before'] ?? null;
    }

    /** @param array<array-key, mixed> $value */
    public static function put(string $key, array $value): void
    {
        self::write($key, ['now' => $value, 'before' => self::get($key)]);
    }

    /** A key of a carrier. It is written and used, never shown. */
    public static function keep(string $key, string $secret): void
    {
        self::write("secret.$key", ['now' => ['sealed' => Crypt::encryptString($secret)]]);
    }

    public static function secret(string $key): ?string
    {
        $sealed = self::get("secret.$key")['sealed'] ?? null;

        return $sealed === null ? null : Crypt::decryptString($sealed);
    }

    /** @param array<string, mixed>|null $details */
    public static function log(?int $admin, string $action, ?string $reason, ?array $details = null): void
    {
        DB::table('platform_log')->insert(['admin' => $admin, 'action' => $action, 'reason' => $reason, 'details' => $details === null ? null : json_encode($details, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{now?: array<array-key, mixed>|null, before?: array<array-key, mixed>|null} */
    private static function row(string $key): array
    {
        return Cache::rememberForever("platform.$key", fn () => json_decode(DB::table('platform_settings')->where('key', $key)->value('value') ?? '[]', true));
    }

    /** @param array<string, mixed> $row */
    private static function write(string $key, array $row): void
    {
        DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($row, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        Cache::forget("platform.$key");
    }
}
