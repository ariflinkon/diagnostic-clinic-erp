<?php

namespace App\Domain;

use InvalidArgumentException;

/** Money is a whole number of paisa everywhere. No float touches it. */
final class Money
{
    /** What somebody typed in taka: "১,২৩৪.৫" or "1234.50". */
    public static function parse(string|int $typed): int
    {
        $text = str_replace([',', ' ', '৳', "\u{A0}"], '', Digits::en(trim((string) $typed)));
        if (! preg_match('/^(-?)(\d{1,12})(?:\.(\d{1,2}))?$/', $text, $m)) {
            throw new InvalidArgumentException('Not an amount in taka.');
        }

        return ($m[1] === '-' ? -1 : 1) * ((int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0'));
    }

    /** ৳১২,৩৪,৫৬৭. Paisa are only written when there are any. */
    public static function show(int $paisa, string $locale = 'bn'): string
    {
        $whole = (string) intdiv(abs($paisa), 100);
        $rest = abs($paisa) % 100;
        $grouped = strlen($whole) > 3 ? preg_replace('/\B(?=(\d{2})+$)/', ',', substr($whole, 0, -3)).','.substr($whole, -3) : $whole;
        $text = '৳'.$grouped.($rest ? '.'.str_pad((string) $rest, 2, '0', STR_PAD_LEFT) : '');

        return ($paisa < 0 ? '−' : '').($locale === 'bn' ? Digits::bn($text) : $text);
    }

    /**
     * Splits an amount by weight. The parts always add up to it: paisa left over go to the largest remainders, the first line before the next.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function split(int $amount, array $weights): array
    {
        $sum = array_sum($weights);
        if ($weights === [] || $sum <= 0 || min($weights) < 0) {
            throw new InvalidArgumentException('Nothing to split over.');
        }
        $sign = $amount < 0 ? -1 : 1;
        $amount = abs($amount);
        $parts = $rests = [];
        foreach ($weights as $i => $weight) {
            $parts[$i] = intdiv($amount * $weight, $sum);
            $rests[$i] = $amount * $weight % $sum;
        }
        $left = $amount - array_sum($parts);
        uksort($rests, fn ($a, $b) => [$rests[$b], $a] <=> [$rests[$a], $b]);
        foreach (array_slice(array_keys($rests), 0, $left) as $i) {
            $parts[$i]++;
        }

        return array_map(fn (int $part) => $sign * $part, $parts);
    }

    /** A percentage such as "12.5" of an amount, rounded half up once. */
    public static function percent(int $amount, string $percent): int
    {
        return (int) (string) Number::of($amount)->multipliedBy(Number::of($percent))->dividedBy(100, 0, Number::UP);
    }
}
