<?php

namespace App\Domain;

use DomainException;

/** Section 8 of the specification. The server refuses every other change of state. */
final class Flow
{
    private const MAPS = [
        'bill' => [
            'draft' => ['final', 'part_paid', 'paid'],
            'final' => ['part_paid', 'paid', 'part_cancelled', 'cancelled'],
            'part_paid' => ['paid', 'part_cancelled', 'cancelled'],
            'paid' => ['part_cancelled', 'cancelled', 'refunded'],
            'part_cancelled' => ['part_cancelled', 'cancelled', 'refunded'],
            'cancelled' => ['refunded'],
            'refunded' => ['part_cancelled', 'cancelled'],
        ],
        'sample' => [
            'waiting' => ['taken', 'cancelled'],
            'taken' => ['sent', 'received', 'rejected'],
            'sent' => ['received', 'rejected'],
            'received' => ['testing', 'rejected'],
            'testing' => ['stored', 'rejected'],
            'stored' => ['testing', 'discarded'],
            'rejected' => ['retaken'],
        ],
        'test' => [
            'billed' => ['received', 'cancelled'],
            'received' => ['entered', 'outside', 'billed', 'cancelled'],
            'outside' => ['entered', 'billed', 'cancelled'],
            'entered' => ['entered', 'verified', 'repeat', 'billed'],
            'repeat' => ['entered', 'billed'],
            'verified' => ['approved', 'repeat', 'billed'],
            'approved' => ['delivered', 'approved'],
            'delivered' => ['delivered'],
        ],
        'report' => [
            'draft' => ['approved'],
            'approved' => ['signed', 'delivered', 'corrected', 'withdrawn'],
            'signed' => ['scanned', 'delivered', 'corrected', 'withdrawn'],
            'scanned' => ['delivered', 'corrected', 'withdrawn'],
            'delivered' => ['corrected', 'withdrawn', 'scanned'],
        ],
        'critical' => ['found' => ['trying', 'told', 'unreached'], 'trying' => ['trying', 'told', 'unreached'], 'unreached' => ['trying', 'told']],
        'serial' => ['taken' => ['arrived', 'absent', 'cancelled'], 'arrived' => ['inside', 'absent', 'cancelled'], 'inside' => ['done'], 'absent' => ['arrived']],
        'operation' => ['planned' => ['started', 'cancelled'], 'started' => ['done']],
        'admission' => [
            'admitted' => ['treated', 'referred', 'left', 'died'],
            'treated' => ['discharge_ordered', 'referred', 'left', 'died'],
            'discharge_ordered' => ['settled', 'treated'],
            'settled' => ['discharged'], 'referred' => ['settled'], 'left' => ['settled'], 'died' => ['settled'],
        ],
    ];

    public static function can(string $kind, string $from, string $to): bool
    {
        return in_array($to, self::MAPS[$kind][$from] ?? [], true);
    }

    public static function must(string $kind, string $from, string $to): string
    {
        return self::can($kind, $from, $to) ? $to : throw new DomainException("$kind: $from → $to");
    }
}
