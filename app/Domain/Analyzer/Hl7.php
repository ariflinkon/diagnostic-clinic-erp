<?php

namespace App\Domain\Analyzer;

use InvalidArgumentException;

/** HL7 v2 results (ORU^R01), with or without the MLLP bytes around them. */
final class Hl7
{
    /** @return list<array{sample: ?string, results: list<array{code: string, value: string, unit: ?string, flag: ?string, at: ?string}>}> */
    public static function parse(string $raw): array
    {
        [$segments, $sep, $parts] = self::segments($raw);
        $orders = [];
        foreach ($segments as $segment) {
            $f = explode($sep, $segment);
            if ($f[0] === 'OBR') {
                $id = trim(explode($parts[0], ($f[3] ?? '') !== '' ? $f[3] : ($f[2] ?? ''))[0]);
                $orders[] = ['sample' => $id === '' ? null : $id, 'results' => []];
            } elseif ($f[0] === 'OBX' && ($f[5] ?? '') !== '') {
                if ($orders === []) {
                    throw new InvalidArgumentException('A result stands before its order.');
                }
                $code = array_values(array_filter(explode($parts[0], $f[3] ?? ''), fn ($x) => $x !== ''))[0] ?? null;
                $code === null || $orders[count($orders) - 1]['results'][] = ['code' => $code, 'value' => self::plain(explode($parts[1], $f[5])[0], $sep, $parts),
                    'unit' => ($f[6] ?? '') === '' ? null : explode($parts[0], $f[6])[0], 'flag' => ($f[8] ?? '') ?: null, 'at' => ($f[14] ?? '') ?: null];
            }
        }

        return $orders;
    }

    /** The answer a machine waits for. */
    public static function acknowledge(string $raw, string $code = 'AA'): string
    {
        [$segments, $sep] = self::segments($raw);
        $f = explode($sep, $segments[0]);

        return "\x0b".implode($sep, ['MSH', $f[1] ?? '^~\\&', $f[4] ?? '', $f[5] ?? '', $f[2] ?? '', $f[3] ?? '', gmdate('YmdHis'), '', 'ACK', $f[9] ?? '', 'P', $f[11] ?? '2.3.1'])."\r"
            .implode($sep, ['MSA', $code, $f[9] ?? ''])."\r\x1c\r";
    }

    private static function segments(string $raw): array
    {
        $segments = array_values(array_filter(preg_split('/[\r\n]+/', trim($raw, "\x0b\x1c\r\n ")), fn ($s) => trim($s, "\x1c\x0b") !== ''));
        if ($segments === [] || ! str_starts_with($segments[0], 'MSH') || strlen($segments[0]) < 8) {
            throw new InvalidArgumentException('Not an HL7 message: MSH is missing.');
        }

        return [$segments, $segments[0][3], str_split(substr($segments[0], 4, 4))];
    }

    private static function plain(string $text, string $sep, array $parts): string
    {
        $e = $parts[2];

        return strtr($text, [$e.'F'.$e => $sep, $e.'S'.$e => $parts[0], $e.'R'.$e => $parts[1], $e.'T'.$e => $parts[3], $e.'E'.$e => $e]);
    }
}
