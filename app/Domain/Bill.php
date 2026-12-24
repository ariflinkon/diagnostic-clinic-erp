<?php

namespace App\Domain;

/** Totals of a bill. A discount is written on the lines it belongs to, so a line can be cancelled later without touching the others. */
final class Bill
{
    /**
     * @param  list<array{id: int|string, price: int, dept: string}>  $lines
     * @param  list<array{kind: 'percent'|'amount', value: string|int, dept?: ?string, lines?: list<int|string>}>  $discounts  an amount is in paisa
     * @return array{gross: int, discount: int, net: int, lines: list<array<string, mixed>>}
     */
    public static function total(array $lines, array $discounts): array
    {
        $lines = array_map(fn ($line) => $line + ['discount' => 0], array_values($lines));
        foreach ($discounts as $discount) {
            $on = array_values(array_filter(array_keys($lines), fn ($i) => (! isset($discount['dept']) || $lines[$i]['dept'] === $discount['dept'])
                && (! isset($discount['lines']) || in_array($lines[$i]['id'], $discount['lines'], true)) && $lines[$i]['price'] > $lines[$i]['discount']));
            if ($on === []) {
                continue;
            }
            $open = array_map(fn ($i) => $lines[$i]['price'] - $lines[$i]['discount'], $on);
            if ($discount['kind'] === 'percent') {
                $parts = array_map(fn ($i) => Money::percent($lines[$i]['price'], (string) $discount['value']), $on);
            } else {
                $parts = Money::split(min((int) $discount['value'], array_sum($open)), $open);
            }
            foreach ($on as $k => $i) {
                $lines[$i]['discount'] += min($parts[$k], $open[$k]);
            }
        }

        return self::sum($lines);
    }

    public static function due(int $net, int $paid): int
    {
        return max(0, $net - $paid);
    }

    /**
     * @param  list<array<string, mixed>>  $lines  as total() gave them
     * @param  list<int|string>  $ids
     * @return array{gross: int, discount: int, net: int, lines: list<array<string, mixed>>, refund: int}
     */
    public static function cancel(array $lines, array $ids, int $paid): array
    {
        $left = self::sum(array_values(array_filter($lines, fn ($line) => ! in_array($line['id'], $ids, true))));

        return $left + ['refund' => max(0, $paid - $left['net'])];
    }

    private static function sum(array $lines): array
    {
        $gross = array_sum(array_column($lines, 'price'));
        $discount = array_sum(array_column($lines, 'discount'));

        return ['gross' => $gross, 'discount' => $discount, 'net' => $gross - $discount, 'lines' => $lines];
    }
}
