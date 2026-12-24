<?php

namespace App\Domain;

/** Picks the reference range of a result. A range has: sex (null = both), from_days, to_days (null = no end), pregnant (null = either), method (null = any). */
final class Ranges
{
    /** The most exact range that fits, or null. Null is shown as "no range set", never as normal. */
    public static function pick(array $ranges, ?int $ageDays, ?string $sex, ?bool $pregnant, ?string $method): ?array
    {
        $fits = array_filter($ranges, fn ($r) => ($r['sex'] === null || $r['sex'] === $sex)
            && ($r['pregnant'] === null || $r['pregnant'] === (bool) $pregnant) && ($r['method'] === null || $r['method'] === $method)
            && ($ageDays === null ? $r['from_days'] === 0 && $r['to_days'] === null : $ageDays >= $r['from_days'] && ($r['to_days'] === null || $ageDays <= $r['to_days'])));
        usort($fits, fn ($a, $b) => self::exact($b) <=> self::exact($a));

        return $fits[0] ?? null;
    }

    private static function exact(array $r): int
    {
        return ($r['pregnant'] !== null ? 4 : 0) + ($r['method'] !== null ? 2 : 0) + ($r['sex'] !== null ? 1 : 0);
    }

    /**
     * Ages that no range covers and ages that two equally exact ranges cover.
     *
     * @return list<array{kind: 'gap'|'overlap', sex: string, from: int, to: ?int}>
     */
    public static function problems(array $ranges): array
    {
        $found = [];
        foreach (['male', 'female'] as $sex) {
            $plain = array_values(array_filter($ranges, fn ($r) => in_array($r['sex'], [null, $sex], true)));
            $groups = [];
            foreach ($plain as $r) {
                $groups[json_encode([$r['sex'], $r['pregnant'], $r['method']])][] = $r;
            }
            foreach ($groups as $group) {
                usort($group, fn ($a, $b) => $a['from_days'] <=> $b['from_days']);
                for ($i = 1; $i < count($group); $i++) {
                    $end = $group[$i - 1]['to_days'];
                    if ($end === null || $group[$i]['from_days'] <= $end) {
                        $found[] = ['kind' => 'overlap', 'sex' => $sex, 'from' => $group[$i]['from_days'], 'to' => $end];
                    }
                }
            }
            // Special ranges for a pregnancy or a method stand on top of the plain ones, so only the plain ones must have no gap.
            $base = array_filter($plain, fn ($r) => $r['pregnant'] !== true && ($r['method'] === null || ! array_filter($plain, fn ($x) => $x['method'] === null)));
            usort($base, fn ($a, $b) => $a['from_days'] <=> $b['from_days']);
            $next = 0;
            foreach ($base as $r) {
                if ($next !== null && $r['from_days'] > $next) {
                    $found[] = ['kind' => 'gap', 'sex' => $sex, 'from' => $next, 'to' => $r['from_days'] - 1];
                }
                $next = $next === null || $r['to_days'] === null ? null : max($next, $r['to_days'] + 1);
            }
            if ($next !== null) {
                $found[] = ['kind' => 'gap', 'sex' => $sex, 'from' => $next, 'to' => null];
            }
        }

        return $found;
    }
}
