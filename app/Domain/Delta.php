<?php

namespace App\Domain;

/** Compares a result with the one before. A big jump in a few days may mean that two samples were swapped. */
final class Delta
{
    /** @return array{percent: ?string, stop: bool} */
    public static function check(string $before, string $now, int $days, string $limitPercent, int $withinDays): array
    {
        if (! Number::valid($before) || ! Number::valid($now) || Number::of($before)->isZero()) {
            return ['percent' => null, 'stop' => false];
        }
        $percent = Number::of($now)->minus($before)->multipliedBy(100)->dividedBy(Number::of($before)->abs(), 1, Number::UP);

        return ['percent' => (string) $percent, 'stop' => $days <= $withinDays && $percent->abs()->isGreaterThanOrEqualTo($limitPercent)];
    }
}
