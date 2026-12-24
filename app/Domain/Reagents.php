<?php

namespace App\Domain;

final class Reagents
{
    /** What should be left, and how far the count is from it. A difference is a question, not an accusation. */
    public static function match(int $start, int $billed, int $qc, int $repeat, int $wasted, ?int $counted): array
    {
        $expected = $start - $billed - $qc - $repeat - $wasted;

        return ['expected' => $expected, 'difference' => $counted === null ? null : $expected - $counted];
    }

    /** @return array{days: ?int, order: bool, quantity: int} how long a stock lasts, and what to order now */
    public static function forecast(int $stock, int $usedInPeriod, int $periodDays, int $leadDays, int $coverDays = 30): array
    {
        if ($usedInPeriod <= 0 || $periodDays <= 0) {
            return ['days' => null, 'order' => false, 'quantity' => 0];
        }
        $days = intdiv(max(0, $stock) * $periodDays, $usedInPeriod);
        $need = intdiv($usedInPeriod * ($leadDays + $coverDays) + $periodDays - 1, $periodDays) - $stock;

        return ['days' => $days, 'order' => $days <= $leadDays + 3, 'quantity' => max(0, $need)];
    }

    /** Tests a month until a machine pays for itself; null when each test loses money. */
    public static function breakEven(int $monthlyCost, int $profitPerTest): ?int
    {
        return $profitPerTest <= 0 ? null : intdiv($monthlyCost + $profitPerTest - 1, $profitPerTest);
    }
}
