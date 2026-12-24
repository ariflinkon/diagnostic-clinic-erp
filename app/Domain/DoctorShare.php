<?php

namespace App\Domain;

final class DoctorShare
{
    /** @param list<int> $fees @return array{total: int, centre: int, doctor: int} */
    public static function of(array $fees, string $centrePercent): array
    {
        $total = array_sum($fees);
        $centre = Money::percent($total, $centrePercent);

        return ['total' => $total, 'centre' => $centre, 'doctor' => $total - $centre];
    }
}
