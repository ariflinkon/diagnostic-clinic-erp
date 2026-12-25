<?php

namespace App\Support;

use App\Exceptions\Refused;

/** The fonts of the website the tool is sold on. It sends them when they change there and once an hour. The tool has a font of its own for when nothing came. */
final class StoreFonts
{
    /** @param array<string, mixed> $sent */
    public static function take(array $sent): void
    {
        $clean = self::clean($sent);
        $clean['faces'] !== [] && $clean['text'] !== [] || throw new Refused('The fonts cannot be read.', 'FONTS');
        // The hourly call brings the same again.
        Platform::get('fonts') == $clean || Platform::put('fonts', $clean);
    }

    public static function version(): ?string
    {
        $f = Platform::get('fonts');

        return $f === null ? null : substr(hash('sha256', json_encode($f)), 0, 12);
    }

    /** @return list<string> the names to put in a style, English before Bangla */
    public static function families(): array
    {
        return self::clean(Platform::get('fonts') ?? [])['text'];
    }

    public static function css(): string
    {
        $f = self::clean(Platform::get('fonts') ?? []);
        if ($f['faces'] === []) {
            return '';
        }

        return implode('', array_map(fn ($x) => "@font-face{font-family:'{$x['family']}';font-weight:{$x['weight']};font-display:swap;src:url({$x['file']}) format('woff2');unicode-range:{$x['range']}}", $f['faces']))
            .':root{--own-font:'.implode(',', array_map(fn ($n) => "'$n'", $f['text'])).'}';
    }

    /**
     * It ends up in a style sheet, so only what looks exactly like a font gets through, and only files of the same domain.
     *
     * @param  array<string, mixed>  $sent
     * @return array{text: list<string>, faces: list<array{family: string, weight: string, range: string, file: string}>}
     */
    private static function clean(array $sent): array
    {
        $fits = fn (mixed $v, string $form) => is_string($v) && preg_match("~^(?:$form)$~D", $v) === 1;
        $list = fn (string $key) => is_array($sent[$key] ?? null) ? array_slice($sent[$key], 0, 60) : [];
        $faces = [];
        foreach ($list('faces') as $f) {
            if (is_array($f) && $fits($f['family'] ?? null, '[A-Za-z0-9 ]{1,60}') && $fits($f['weight'] ?? null, '\d{3}( \d{3})?') && $fits($f['range'] ?? null, 'U\+[0-9A-Fa-f?]{1,6}(-[0-9A-Fa-f]{1,6})?(, ?U\+[0-9A-Fa-f?]{1,6}(-[0-9A-Fa-f]{1,6})?)*') && $fits($f['file'] ?? null, '/fonts/[A-Za-z0-9/_-]{1,120}\.woff2')) {
                $faces[] = ['family' => $f['family'], 'weight' => $f['weight'], 'range' => $f['range'], 'file' => $f['file']];
            }
        }

        return ['text' => array_values(array_unique(array_filter($list('text'), fn ($n) => in_array($n, array_column($faces, 'family'), true)))), 'faces' => $faces];
    }
}
