<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The name and look of the product itself, set in the admin of the website. Never GeckoX's own, and not the letterhead of an organisation. */
final class Brand
{
    /** The slide of a pathologist: eosin, from pink to deep wine. */
    public const COLOURS = ['main' => '#6B1737', 'accent' => '#F7C9D3', 'deep' => '#4A2230', 'ground' => '#F4F5F7', 'ink' => '#221A1D'];

    public const START = ['name' => 'ডায়াগনস্টিক ও ক্লিনিক', 'name_en' => 'Diagnostic & Clinic', 'font' => 'own', 'main' => '#6B1737', 'pictures' => []];

    /** @return array<string, mixed> */
    public static function stored(): array
    {
        return Cache::rememberForever('brand', fn () => json_decode(DB::table('platform_settings')->where('key', 'brand')->value('value') ?? '[]', true)) + self::START;
    }

    /** @return array{name: string, name_en: string, main: string, font: string, pictures: array<string, ?string>} */
    public static function now(): array
    {
        $b = self::stored();
        $pictures = [];
        foreach (['light', 'dark', 'icon', 'favicon', 'mail'] as $key) {
            $pictures[$key] = isset($b['pictures'][$key]) ? url('brand/'.$key.'-'.substr($b['pictures'][$key]['hash'], 0, 12).'.'.$b['pictures'][$key]['ext']) : null;
        }

        return ['name' => $b['name'], 'name_en' => $b['name_en'], 'main' => $b['main'], 'font' => $b['font'], 'pictures' => $pictures, 'fonts_css' => Cache::get('store_fonts_css_version') && $b['font'] === 'store' ? url('brand/fonts.css?v='.Cache::get('store_fonts_css_version')) : null];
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
