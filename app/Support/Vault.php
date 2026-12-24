<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/** Encrypts what belongs to a patient with a key that is not in the database, and makes the hashes used for searching. */
final class Vault
{
    private static ?Encrypter $box = null;

    private static ?string $made = null;

    public static function seal(?string $plain): ?string
    {
        return $plain === null || $plain === '' ? null : self::box()->encryptString($plain);
    }

    public static function open(?string $sealed): ?string
    {
        return $sealed === null || $sealed === '' ? null : self::box()->decryptString($sealed);
    }

    /** A keyed hash that belongs to one organisation, so equal numbers in two of them do not look equal. */
    public static function hash(string $purpose, string $value, int $length = 32): string
    {
        return substr(hash_hmac('sha256', Tenant::id()."\n$purpose\n$value", hash_hkdf('sha256', self::key(), 32, 'search')), 0, $length);
    }

    private static function box(): Encrypter
    {
        $key = (string) config('clinic.patient_key');
        if (self::$box === null || self::$made !== $key) {
            self::$box = (new Encrypter(self::key(), 'aes-256-gcm'))->previousKeys(array_map(self::raw(...), config('clinic.patient_key_old')));
            self::$made = $key;
        }

        return self::$box;
    }

    private static function key(): string
    {
        return self::raw((string) config('clinic.patient_key'));
    }

    private static function raw(string $key): string
    {
        $raw = base64_decode(substr($key, 7), true);

        return str_starts_with($key, 'base64:') && $raw !== false && strlen($raw) === 32 ? $raw : throw new RuntimeException('PATIENT_KEY is missing or wrong. php artisan clinic:key makes one.');
    }
}
