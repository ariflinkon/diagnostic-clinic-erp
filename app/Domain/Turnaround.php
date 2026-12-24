<?php

namespace App\Domain;

use DateTimeInterface;

final class Turnaround
{
    /** @return array{minutes: int, on_time: bool} */
    public static function of(DateTimeInterface $taken, DateTimeInterface $approved, int $promisedMinutes): array
    {
        $minutes = intdiv($approved->getTimestamp() - $taken->getTimestamp(), 60);

        return ['minutes' => $minutes, 'on_time' => $minutes <= $promisedMinutes];
    }
}
