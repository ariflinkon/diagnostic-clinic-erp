<?php

namespace App\Domain;

use DateTimeImmutable;

/** Weeks and expected date. What they are based on (LMP or a scan) is always written beside them. */
final class Pregnancy
{
    private const DAYS = 280;

    public static function due(DateTimeImmutable $lmp): DateTimeImmutable
    {
        return $lmp->modify('+'.self::DAYS.' days');
    }

    /** @return array{int, int}|null weeks and days; null before the LMP or after 45 weeks */
    public static function age(DateTimeImmutable $lmp, DateTimeImmutable $at): ?array
    {
        $days = Age::days($lmp, $at);

        return $days < 0 || $days > 315 ? null : [intdiv($days, 7), $days % 7];
    }

    /** The LMP that a scan stands for: on that day the pregnancy was so many weeks and days old. */
    public static function lmpFromScan(DateTimeImmutable $scan, int $weeks, int $days): DateTimeImmutable
    {
        return $scan->modify('-'.($weeks * 7 + $days).' days');
    }
}
