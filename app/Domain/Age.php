<?php

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** Ages are counted in days of Dhaka, at the moment a sample was taken. */
final class Age
{
    public static function days(DateTimeInterface $birth, DateTimeInterface $at): int
    {
        return (int) self::day($birth)->diff(self::day($at))->format('%r%a');
    }

    public static function years(DateTimeInterface $birth, DateTimeInterface $at): int
    {
        $diff = self::day($birth)->diff(self::day($at));

        return $diff->invert ? 0 : $diff->y;
    }

    /** "৩৪ বছর", "৫ মাস", "১২ দিন", and hours for a newborn. */
    public static function label(DateTimeInterface $birth, DateTimeInterface $at, string $locale = 'bn', bool $timeKnown = false): string
    {
        $diff = self::day($birth)->diff(self::day($at));
        $hours = max(0, intdiv($at->getTimestamp() - $birth->getTimestamp(), 3600));
        [$n, $unit] = match (true) {
            $diff->invert === 1 => [0, 'd'],
            $timeKnown && $hours < 72 => [$hours, 'h'],
            $diff->y >= 3 => [$diff->y, 'y'],
            $diff->days >= 60 => [$diff->y * 12 + $diff->m, 'm'],
            default => [$diff->days, 'd'],
        };
        $words = ['bn' => ['h' => 'ঘণ্টা', 'd' => 'দিন', 'm' => 'মাস', 'y' => 'বছর'], 'en' => ['h' => 'h', 'd' => 'd', 'm' => 'mo', 'y' => 'Y']];

        return $locale === 'bn' ? Digits::bn($n).' '.$words['bn'][$unit] : $n.' '.$words['en'][$unit];
    }

    private static function day(DateTimeInterface $time): DateTimeImmutable
    {
        return new DateTimeImmutable(DateTimeImmutable::createFromInterface($time)->setTimezone(new DateTimeZone('Asia/Dhaka'))->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}
