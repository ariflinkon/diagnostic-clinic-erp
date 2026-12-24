<?php

namespace App\Domain\Analyzer;

use InvalidArgumentException;

/**
 * A file of a machine that writes tables: either one row for a sample with a column for each code, or one row for each result.
 * The first row must name the columns. Which column holds the sample is never guessed from the numbers in it.
 */
final class Csv
{
    private const SAMPLE = ['sample', 'sampleid', 'sampleno', 'samplenumber', 'barcode', 'specimen', 'specimenid', 'tubeid'];

    private const CODE = ['test', 'testcode', 'code', 'item', 'parameter', 'analyte', 'assay'];

    private const VALUE = ['result', 'value'];

    private const REST = ['unit', 'units', 'flag', 'date', 'time', 'datetime', 'no', 'rack', 'position', 'operator', 'name', 'patient', 'patientname', 'age', 'sex', 'gender', 'mode'];

    public static function looks(string $raw): bool
    {
        try {
            return self::head($raw) !== null;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** @return list<array{sample: ?string, results: list<array{code: string, value: string, unit: ?string, flag: ?string, at: ?string}>}> */
    public static function parse(string $raw): array
    {
        [$rows, $sample] = self::head($raw) ?? throw new InvalidArgumentException('Not a table: no column names the sample.');
        $head = array_shift($rows);
        $names = array_map(self::plain(...), $head);
        $find = fn (array $of) => ($hit = array_keys(array_intersect($names, $of))) === [] ? null : $hit[0];
        [$code, $value, $unit] = [$find(self::CODE), $find(self::VALUE), $find(['unit', 'units'])];
        $orders = [];
        foreach ($rows as $n => $row) {
            if (count($row) !== count($head)) {
                throw new InvalidArgumentException('Row '.($n + 2).' has another number of columns than the first.');
            }
            $id = trim($row[$sample]);
            // Excel shows a long barcode as 1.00001E+11: digits are lost, so it is nobody's.
            $id = $id === '' || preg_match('/^\d(\.\d+)?E\+\d+$/i', $id) ? '' : $id;
            $orders[$id] ??= ['sample' => $id === '' ? null : $id, 'results' => []];
            foreach ($code !== null && $value !== null ? [[trim($row[$code]), $row[$value], $unit === null ? '' : $row[$unit]]] : array_map(fn ($i) => in_array($names[$i], self::REST, true) || $i === $sample ? ['', '', ''] : [trim($head[$i]), $row[$i], ''], array_keys($head)) as [$c, $v, $u]) {
                if ($c !== '' && trim($v) !== '') {
                    $orders[$id]['results'][] = ['code' => $c, 'value' => trim($v), 'unit' => trim($u) ?: null, 'flag' => null, 'at' => null];
                }
            }
        }

        return array_values($orders);
    }

    /** @return ?array{list<list<string>>, int} */
    private static function head(string $raw): ?array
    {
        $text = str_starts_with($raw, "\xFF\xFE") ? mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE') : preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $text), fn ($l) => trim($l) !== ''));
        if (count($lines) < 2) {
            return null;
        }
        foreach ([',', ';', "\t"] as $by) {
            $first = str_getcsv($lines[0], $by, '"', '');
            $hit = array_keys(array_intersect(array_map(self::plain(...), $first), self::SAMPLE));
            if (count($first) > 1 && count($hit) === 1) {
                return [array_map(fn ($l) => array_map(fn ($c) => (string) $c, str_getcsv($l, $by, '"', '')), $lines), $hit[0]];
            }
        }

        return null;
    }

    private static function plain(?string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $name));
    }
}
