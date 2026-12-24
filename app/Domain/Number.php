<?php

namespace App\Domain;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Exact decimals for results and percentages. */
final class Number
{
    public const UP = RoundingMode::HalfUp;

    public static function of(string|int $value): BigDecimal
    {
        return BigDecimal::of($value);
    }

    public static function valid(?string $value): bool
    {
        return $value !== null && preg_match('/^[+-]?(\d{1,15}(\.\d{0,12})?|\.\d{1,12})$/', $value) === 1;
    }
}
