<?php

namespace App\Domain;

final class Profit
{
    /** @param array{discount?: int, reagent?: int, consumables?: int, reader?: int, outsource?: int, referral?: int} $costs paisa */
    public static function ofTest(int $price, array $costs): int
    {
        return $price - array_sum($costs);
    }
}
