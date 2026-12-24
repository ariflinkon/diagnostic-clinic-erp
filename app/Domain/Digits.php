<?php

namespace App\Domain;

final class Digits
{
    private const BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function en(string $text): string
    {
        return str_replace(self::BN, range(0, 9), $text);
    }

    public static function bn(string|int $text): string
    {
        return strtr((string) $text, array_map('strval', self::BN));
    }
}
