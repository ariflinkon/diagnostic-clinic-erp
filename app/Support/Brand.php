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

    /** The logo for a light and a dark background, the small icon, the favicon, a PNG for mails, and the icon of a phone, a PNG that the website's admin draws. */
    public const PICTURES = ['light', 'dark', 'icon', 'favicon', 'mail', 'app'];

    /** Ready pairs: a main colour that carries white words, and a light one that carries dark words. None is red: that is only for danger. */
    public const THEMES = [
        ['name' => 'Eosin', 'main' => '#6B1737', 'accent' => '#F7C9D3'], ['name' => 'Violet stain', 'main' => '#4B2E83', 'accent' => '#DDD3F2'],
        ['name' => 'Methylene blue', 'main' => '#1B4F8A', 'accent' => '#CFE0F5'], ['name' => 'Deep teal', 'main' => '#0F5C63', 'accent' => '#C9E6E8'],
        ['name' => 'Forest', 'main' => '#14573C', 'accent' => '#CFE8DA'], ['name' => 'Night blue', 'main' => '#1F3A5F', 'accent' => '#D6E0EC'],
        ['name' => 'Plum', 'main' => '#6E2C6B', 'accent' => '#EFD3EC'], ['name' => 'Slate', 'main' => '#37474F', 'accent' => '#DCE3E6'],
    ];

    /** Letters for Bangla and English apart: name for the admin, family, file in public/brand-fonts. "store" are the fonts of the website it is sold on. */
    public const FONTS = [
        'font' => ['own' => ['Anek Bangla', 'Anek', null], 'noto' => ['Noto Sans Bengali', 'Noto Sans Bengali', 'noto-sans-bengali-bengali'], 'baloo' => ['Baloo Da 2', 'Baloo Da 2', 'baloo-da-2-bengali'], 'serif' => ['Noto Serif Bengali', 'Noto Serif Bengali', 'noto-serif-bengali-bengali']],
        'font_en' => ['own' => ['Anek', 'Anek Latin', 'anek-bangla-latin'], 'inter' => ['Inter', 'Inter', 'inter-latin'], 'source' => ['Source Sans 3', 'Source Sans 3', 'source-sans-3-latin'], 'atkinson' => ['Atkinson Hyperlegible Next', 'Atkinson Hyperlegible Next', 'atkinson-hyperlegible-next-latin']],
    ];

    private const RANGES = ['font' => 'U+0951-0952,U+0964-0965,U+0980-09FE,U+200C-200D,U+20B9,U+25CC', 'font_en' => 'U+0000-00FF,U+2010-2027,U+2030-205E,U+2190-2193,U+2212'];

    /** The paper and the quiet words of the dark theme in resources/css/app.css. */
    private const NIGHT = ['ground' => '#16171A', 'sheet' => '#212327', 'ink' => '#ECE9EA', 'soft' => '#B5AEB1'];

    private const MOST = 2 * 1024 * 1024;

    /** @return array{name: string, name_en: string, title: ?string, title_en: ?string, main: string, accent: string, font: string, font_en: string, pictures: array<string, ?string>} */
    public static function stored(?array $value = null): array
    {
        $b = $value ?? Platform::get('brand') ?? [];
        $font = $b['font'] ?? 'own';

        // Before English letters were chosen apart, the fonts of the website counted for both.
        return ['name' => $b['name'] ?? 'ডায়াগনস্টিক ও ক্লিনিক', 'name_en' => $b['name_en'] ?? 'Diagnostic & Clinic', 'title' => $b['title'] ?? null, 'title_en' => $b['title_en'] ?? null, 'main' => $b['main'] ?? self::COLOURS['main'], 'accent' => $b['accent'] ?? self::COLOURS['accent'],
            'font' => $font, 'font_en' => $b['font_en'] ?? ($font === 'store' ? 'store' : 'own'), 'pictures' => array_replace(array_fill_keys(self::PICTURES, null), array_intersect_key($b['pictures'] ?? [], array_flip(self::PICTURES)))];
    }

    /** What a page needs to wear the brand. A title that was not given follows the name. @return array<string, mixed> */
    public static function now(): array
    {
        $b = self::stored();

        return ['title' => $b['title'] ?? $b['name'], 'title_en' => $b['title_en'] ?? $b['name_en'], 'pictures' => self::addresses($b['pictures']) + ['mark' => self::mark($b['main'], $b['accent'])], 'colours' => self::colours($b),
            'fonts_css' => in_array('store', [$b['font'], $b['font_en']], true) && ($v = StoreFonts::version()) !== null ? url('brand/fonts.css?v='.$v) : null] + $b;
    }

    /** @param array<string, mixed> $b @return array<string, string> */
    public static function colours(array $b): array
    {
        return ['main' => $b['main'], 'accent' => $b['accent'], 'deep' => $b['main'] === self::COLOURS['main'] ? self::COLOURS['deep'] : self::mix($b['main'], '#000000', 30)] + self::COLOURS;
    }

    /** The built-in sign in the colours of the brand. */
    public static function mark(string $main, string $accent): string
    {
        return url('mark/'.strtolower(ltrim($main, '#').'-'.ltrim($accent, '#')).'.svg');
    }

    /** The rules a page adds after its own style sheet: colours for the light and the dark theme, and the chosen letters. Empty while nothing was changed. */
    public static function css(bool $themes = true): string
    {
        $b = self::stored();
        $css = '';
        if ([$b['main'], $b['accent']] !== [self::COLOURS['main'], self::COLOURS['accent']]) {
            $night = self::until($b['main'], '#FFFFFF', fn (string $c) => min(self::contrast($c, self::NIGHT['ground']), self::contrast($c, self::NIGHT['sheet'])) >= 6);
            $band = self::until($b['main'], self::NIGHT['ground'], fn (string $c) => min(self::contrast($c, self::NIGHT['soft']), self::contrast($c, $night)) >= 4.5);
            $light = "--wine:{$b['main']};--eosin:{$b['accent']};--press:".self::mix($b['main'], '#000000', 22);
            $dark = "--wine:$night;--eosin:$band;--press:".self::mix($night, '#FFFFFF', 40);
            $css = $themes ? ":root{{$light}}@media(prefers-color-scheme:dark){:root:not([data-theme='light']){{$dark}}}:root[data-theme='dark']{{$dark}}" : ":root{{$light}}@media(prefers-color-scheme:dark){:root{{$dark}}}";
        }
        if ([$b['font'], $b['font_en']] !== ['own', 'own']) {
            $stack = [];
            foreach (self::RANGES as $key => $range) {
                [, $family, $file] = self::FONTS[$key][$b[$key]] ?? [null, null, null];
                if ($file !== null) {
                    $css .= "@font-face{font-family:'$family';src:url('".self::fontFile($file)."') format('woff2');font-weight:100 900;font-display:swap;unicode-range:$range}";
                    $stack[] = $family;
                }
            }
            // Each of ours holds one kind of letters, so the website's fonts behind them fill in the other.
            in_array('store', [$b['font'], $b['font_en']], true) && array_push($stack, ...StoreFonts::families());
            $css .= $stack === [] ? '' : ':root{--own-font:'.implode(',', array_map(fn (string $n): string => "'$n'", $stack)).'}';
        }

        return $css;
    }

    /** @return array<string, string> key and name, for a list to choose from */
    public static function fontNames(string $key): array
    {
        return array_map(fn (array $f): string => $f[0], self::FONTS[$key]);
    }

    /** @return array<string, string> key and address, for the preview */
    public static function fontFiles(string $key): array
    {
        return array_map(fn (array $f): string => self::fontFile($f[2] ?? 'anek-bangla-bengali'), self::FONTS[$key]);
    }

    private static function fontFile(string $file): string
    {
        return url("brand-fonts/$file-wght-normal.woff2");
    }

    private static function mix(string $a, string $b, int $percent): string
    {
        $parts = fn (string $c): array => array_map(hexdec(...), str_split(ltrim($c, '#'), 2));

        return vsprintf('#%02X%02X%02X', array_map(fn (int $x, int $y): int => intdiv($x * (100 - $percent) + $y * $percent, 100), $parts($a), $parts($b)));
    }

    /** The first shade on the way from one colour to another that is good enough. @param callable(string): bool $good */
    private static function until(string $from, string $to, callable $good): string
    {
        for ($percent = 0; $percent < 100; $percent += 4) {
            if ($good($shade = self::mix($from, $to, $percent))) {
                return $shade;
            }
        }

        return $to;
    }

    /** @param array<string, ?string> $pictures @return array<string, ?string> */
    public static function addresses(array $pictures): array
    {
        return array_map(fn (?string $name) => $name === null ? null : url('brand/'.$name), $pictures);
    }

    /**
     * @param  array<string, mixed>  $sent  name, name_en, title, title_en, main, accent, font, font_en; what is left out stays, and an empty title follows the name
     * @param  array<string, ?string>  $pictures  bytes of a new picture, or null for the plain name; what is left out stays
     */
    public static function save(array $sent, array $pictures): void
    {
        $b = self::stored();
        $new = ['name' => trim($sent['name']), 'name_en' => trim($sent['name_en'])] + $b;
        foreach (['title', 'title_en'] as $key) {
            array_key_exists($key, $sent) && $new[$key] = blank($sent[$key]) ? null : trim($sent[$key]);
        }
        foreach (['font', 'font_en'] as $key) {
            $new[$key] = $sent[$key] ?? $b[$key];
        }
        foreach (['main', 'accent'] as $key) {
            $new[$key] = strtoupper($sent[$key] ?? $b[$key]);
        }
        if ([$new['main'], $new['accent']] !== [$b['main'], $b['accent']]) {
            min(self::contrast($new['main'], '#FFFFFF'), self::contrast($new['main'], self::COLOURS['ground'])) >= 4.5 || throw new Refused('White letters cannot be read on this main colour. Choose a darker one.', 'CONTRAST');
            // The quiet words of resources/css/app.css stand on it too.
            self::contrast($new['accent'], '#5E5459') >= 4.5 || throw new Refused('Dark letters cannot be read on this supporting colour. Choose a lighter one.', 'CONTRAST');
        }
        $files = array_map(fn (?string $bytes) => $bytes === null ? null : self::keep($bytes), array_intersect_key($pictures, array_flip(self::PICTURES)));
        // A picture for mails that belongs to an older logo is worse than none.
        if (array_key_exists('light', $files) && ! array_key_exists('mail', $files)) {
            $files['mail'] = str_ends_with((string) $files['light'], '.png') ? $files['light'] : null;
        }
        // The same for the icon of a phone, which was drawn from the icon or the colours.
        if (! isset($files['app']) && (array_key_exists('icon', $files) || [$new['main'], $new['accent']] !== [$b['main'], $b['accent']])) {
            $files['app'] = null;
        }
        Platform::put('brand', ['pictures' => $files + $b['pictures']] + $new);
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
