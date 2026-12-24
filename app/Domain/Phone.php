<?php

namespace App\Domain;

final class Phone
{
    public static function normal(string $typed): ?string
    {
        $digits = preg_replace('/\D/', '', Digits::en($typed));
        $digits = preg_replace('/^(?:00)?88(?=01)/', '', $digits);
        $digits = strlen($digits) === 10 && $digits[0] === '1' ? "0$digits" : $digits;

        return preg_match('/^01[03-9]\d{8}$/', $digits) ? $digits : null;
    }

    /** 010 belongs to no operator: only the invented patients of a demonstration have it. */
    public static function nobody(string $phone): bool
    {
        return str_starts_with($phone, '010');
    }
}
