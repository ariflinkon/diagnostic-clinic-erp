<?php

namespace App\Domain;

final class Flag
{
    /**
     * L, H, LL and HH (critical), '' inside the range, 'none' when no range is set, '?' when the result cannot be compared with one.
     *
     * @param  array{low: ?string, high: ?string, crit_low?: ?string, crit_high?: ?string}|null  $range
     */
    public static function of(string $result, ?array $range): string
    {
        if ($range === null) {
            return 'none';
        }
        $value = ResultValue::parse($result);
        if ($value['kind'] === 'text') {
            return '?';
        }
        $n = Number::of($value['number']);
        $limit = fn (string $key) => ($range[$key] ?? null) === null ? null : Number::of($range[$key]);
        [$low, $high, $critLow, $critHigh] = [$limit('low'), $limit('high'), $limit('crit_low'), $limit('crit_high')];
        if ($value['kind'] === 'below') {
            return match (true) {
                $critLow !== null && $n->isLessThanOrEqualTo($critLow) => 'LL',
                $low !== null && $n->isLessThanOrEqualTo($low) => 'L',
                $low === null && $critLow === null && $high !== null && $n->isLessThanOrEqualTo($high) => '',
                default => '?',
            };
        }
        if ($value['kind'] === 'above') {
            return match (true) {
                $critHigh !== null && $n->isGreaterThanOrEqualTo($critHigh) => 'HH',
                $high !== null && $n->isGreaterThanOrEqualTo($high) => 'H',
                $high === null && $critHigh === null && $low !== null && $n->isGreaterThanOrEqualTo($low) => '',
                default => '?',
            };
        }

        return match (true) {
            $critLow !== null && $n->isLessThanOrEqualTo($critLow) => 'LL',
            $critHigh !== null && $n->isGreaterThanOrEqualTo($critHigh) => 'HH',
            $low !== null && $n->isLessThan($low) => 'L',
            $high !== null && $n->isGreaterThan($high) => 'H',
            $low === null && $high === null => 'none',
            default => '',
        };
    }

    public static function critical(string $flag): bool
    {
        return $flag === 'LL' || $flag === 'HH';
    }
}
