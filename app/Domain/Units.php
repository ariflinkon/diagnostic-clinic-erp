<?php

namespace App\Domain;

/** The factor between two units belongs to the laboratory's list of tests, not to this file. A range is changed with the same factor as the result. */
final class Units
{
    public static function convert(string $value, string $factor, int $decimals): string
    {
        return (string) Number::of($value)->multipliedBy($factor)->toScale($decimals, Number::UP);
    }

    /** @param array<string, ?string> $range @return array<string, ?string> */
    public static function range(array $range, string $factor, int $decimals): array
    {
        return array_map(fn (?string $limit) => $limit === null ? null : self::convert($limit, $factor, $decimals), $range);
    }
}
