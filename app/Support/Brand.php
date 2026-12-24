<?php

namespace App\Support;

use App\Exceptions\Refused;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Support\Facades\DB;

/** The name and look of the product itself, set in the admin of the website. Never GeckoX's own, and not the letterhead of an organisation. */
final class Brand
{
    /** The slide of a pathologist: eosin, from pink to deep wine. */
    public const COLOURS = ['main' => '#6B1737', 'accent' => '#F7C9D3', 'deep' => '#4A2230', 'ground' => '#F4F5F7', 'ink' => '#221A1D'];

    /** The logo for a light and a dark background, the small icon, the favicon, and a PNG for mails. */
    public const PICTURES = ['light', 'dark', 'icon', 'favicon', 'mail'];

    /** The tool's own font, or the fonts of the website it is sold on. */
    public const FONTS = ['own' => 'Anek Bangla'];

    private const MOST = 2 * 1024 * 1024;

    /** @return array{name: string, name_en: string, font: string, pictures: array<string, ?string>} */
    public static function stored(?array $value = null): array
    {
        $b = $value ?? Platform::get('brand') ?? [];

        return ['name' => $b['name'] ?? 'ডায়াগনস্টিক ও ক্লিনিক', 'name_en' => $b['name_en'] ?? 'Diagnostic & Clinic', 'font' => $b['font'] ?? 'own', 'pictures' => array_replace(array_fill_keys(self::PICTURES, null), array_intersect_key($b['pictures'] ?? [], array_flip(self::PICTURES)))];
    }

    /** @return array{name: string, name_en: string, font: string, pictures: array<string, ?string>, fonts_css: ?string} */
    public static function now(): array
    {
        $b = self::stored();

        return ['pictures' => self::addresses($b['pictures']), 'fonts_css' => $b['font'] === 'store' && ($v = StoreFonts::version()) !== null ? url('brand/fonts.css?v='.$v) : null] + $b;
    }

    /** @param array<string, ?string> $pictures @return array<string, ?string> */
    public static function addresses(array $pictures): array
    {
        return array_map(fn (?string $name) => $name === null ? null : url('brand/'.$name), $pictures);
    }

    /** @param array<string, ?string> $pictures bytes of a new picture, or null for the plain name; what is left out stays */
    public static function save(string $name, string $en, ?string $font, array $pictures): void
    {
        $b = self::stored();
        $new = array_map(fn (?string $bytes) => $bytes === null ? null : self::keep($bytes), array_intersect_key($pictures, array_flip(self::PICTURES)));
        // A picture for mails that belongs to an older logo is worse than none.
        if (array_key_exists('light', $new) && ! array_key_exists('mail', $new)) {
            $new['mail'] = str_ends_with((string) $new['light'], '.png') ? $new['light'] : null;
        }
        Platform::put('brand', ['name' => trim($name), 'name_en' => trim($en), 'font' => $font ?? $b['font'], 'pictures' => $new + $b['pictures']]);
    }

    /** Changes places with the one before, so pressing it twice changes nothing. */
    public static function back(): void
    {
        Platform::put('brand', Platform::before('brand') ?? throw new Refused('There is no earlier brand to go back to.', 'NO_BEFORE'));
    }

    /** @return array{type: string, body: string}|null */
    public static function file(string $name): ?array
    {
        $row = DB::table('platform_files')->where('name', $name)->first();

        return $row === null ? null : ['type' => $row->type, 'body' => (string) base64_decode($row->body, true)];
    }

    private static function keep(string $bytes): string
    {
        [$type, $end, $clean] = self::check($bytes);
        $name = substr(hash('sha256', $clean), 0, 32).".$end";
        DB::table('platform_files')->insertOrIgnore(['name' => $name, 'type' => $type, 'body' => base64_encode($clean), 'created_at' => now(), 'updated_at' => now()]);

        return $name;
    }

    /** Only PNG and SVG, by what is inside. An SVG can carry a script, so only what draws is kept. @return array{0: string, 1: string, 2: string} */
    private static function check(string $bytes): array
    {
        strlen($bytes) <= self::MOST || throw new Refused('The picture is larger than 2 MB.', 'TOO_BIG');
        $wrong = new Refused('Only a PNG or SVG picture can be used.', 'TYPE');
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            $size = @getimagesizefromstring($bytes);
            $size !== false && min($size[0], $size[1]) >= 8 && $size[0] * $size[1] <= 25_000_000 && @imagecreatefromstring($bytes) !== false || throw $wrong;

            return ['image/png', 'png', $bytes];
        }
        stripos($bytes, '<svg') !== false || throw $wrong;
        $washer = new Sanitizer;
        $washer->removeRemoteReferences(true);
        $washer->minify(true);
        $clean = $washer->sanitize($bytes);
        is_string($clean) && stripos($clean, '<svg') !== false || throw $wrong;

        return ['image/svg+xml', 'svg', $clean];
    }

    /** WCAG contrast between two colours. */
    public static function contrast(string $a, string $b): float
    {
        $l = function (string $hex): float {
            $c = array_map(function ($part) {
                $v = hexdec($part) / 255;

                return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$x, $y] = [$l($a), $l($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
