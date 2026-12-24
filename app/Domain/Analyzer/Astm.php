<?php

namespace App\Domain\Analyzer;

use InvalidArgumentException;

/** ASTM E1394 records, with or without the E1381 frames around them. */
final class Astm
{
    /** @return list<array{sample: ?string, results: list<array{code: string, value: string, unit: ?string, flag: ?string, at: ?string}>}> */
    public static function parse(string $raw): array
    {
        $text = self::unframe($raw);
        $records = array_values(array_filter(preg_split('/[\r\n]+/', $text), fn ($line) => $line !== ''));
        if ($records === [] || $records[0][0] !== 'H' || strlen($records[0]) < 5) {
            throw new InvalidArgumentException('Not an ASTM message: the header is missing.');
        }
        [$field, $repeat, $part] = [$records[0][1], $records[0][2], $records[0][3]];
        $orders = [];
        foreach ($records as $record) {
            $f = explode($field, $record);
            if ($f[0] === 'O') {
                $id = trim(explode($part, explode($repeat, $f[2] ?? '')[0])[0]);
                $orders[] = ['sample' => $id === '' ? null : $id, 'results' => []];
            } elseif ($f[0] === 'R') {
                if ($orders === []) {
                    throw new InvalidArgumentException('A result stands before its order.');
                }
                $names = array_values(array_filter(explode($part, $f[2] ?? ''), fn ($x) => $x !== ''));
                $value = explode($part, $f[3] ?? '')[0];
                if ($names !== [] && $value !== '') {
                    $orders[count($orders) - 1]['results'][] = ['code' => $names[0], 'value' => $value, 'unit' => ($f[4] ?? '') ?: null, 'flag' => ($f[6] ?? '') ?: null, 'at' => ($f[12] ?? '') ?: null];
                }
            }
        }

        return $orders;
    }

    /** Two hexadecimal digits: the sum of the bytes from the frame number up to and including ETX or ETB. */
    public static function checksum(string $frame): string
    {
        return strtoupper(str_pad(dechex(array_sum(unpack('C*', $frame)) % 256), 2, '0', STR_PAD_LEFT));
    }

    private static function unframe(string $raw): string
    {
        if (! str_contains($raw, "\x02")) {
            return trim($raw, "\x04\x05\x06");
        }
        $text = '';
        $next = null;
        preg_match_all('/\x02(([0-7])([^\x02\x03\x17]*)[\x03\x17])([0-9A-Fa-f]{2})/s', $raw, $frames, PREG_SET_ORDER);
        if (count($frames) !== substr_count($raw, "\x02")) {
            throw new InvalidArgumentException('A frame is cut off.');
        }
        foreach ($frames as $frame) {
            if (self::checksum($frame[1]) !== strtoupper($frame[4])) {
                throw new InvalidArgumentException('The checksum of a frame is wrong.');
            }
            if ($next !== null && (int) $frame[2] === ($next + 7) % 8) {
                continue; // sent again
            }
            if ($next !== null && (int) $frame[2] !== $next) {
                throw new InvalidArgumentException('A frame is missing.');
            }
            $text .= $frame[3];
            $next = ((int) $frame[2] + 1) % 8;
        }

        return $text;
    }
}
