<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

/** The next number of a series. The row stays locked until the transaction ends, so a number is used once and none is skipped. */
final class Series
{
    public static function next(string $column): int
    {
        self::inside();
        $row = DB::table('org_locks')->where('org_id', Tenant::id())->lockForUpdate()->first();
        DB::table('org_locks')->where('id', $row->id)->update([$column => $row->$column + 1]);

        return $row->$column;
    }

    /** One after the other for everything that must not run twice at once in an organisation. */
    public static function inside(): void
    {
        DB::transactionLevel() > 0 || throw new LogicException('A number is only given inside a transaction.');
    }

    /** Counter (2), bill (6), tube (2) and a check digit. A counter without internet can work it out by itself. */
    public static function barcode(string $letter, int $seq, int $tube): string
    {
        $body = str_pad((string) self::letterNo($letter), 2, '0', STR_PAD_LEFT).str_pad((string) $seq, 6, '0', STR_PAD_LEFT).str_pad((string) $tube, 2, '0', STR_PAD_LEFT);

        return $body.self::luhn($body);
    }

    public static function letterNo(string $letter): int
    {
        return strlen($letter) === 1 ? ord($letter) - 64 : (ord($letter[0]) - 64) * 26 + ord($letter[1]) - 64;
    }

    public static function letter(int $no): string
    {
        return $no <= 26 ? chr(64 + $no) : chr(64 + intdiv($no - 1, 26)).chr(65 + ($no - 1) % 26);
    }

    private static function luhn(string $digits): int
    {
        $sum = 0;
        foreach (str_split(strrev($digits)) as $i => $digit) {
            $n = (int) $digit * ($i % 2 === 0 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return (10 - $sum % 10) % 10;
    }
}
