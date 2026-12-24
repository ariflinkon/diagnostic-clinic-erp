<?php

namespace App\Domain;

/** A result as it came: every digit is kept. "<0.01", ">1000" and "Trace" are not numbers but kinds of their own. */
final class ResultValue
{
    /** @return array{kind: 'numeric'|'below'|'above'|'text', text: string, number: ?string} */
    public static function parse(string $typed): array
    {
        $text = trim(Digits::en($typed));
        if (preg_match('/^([<>])\s*=?\s*([+-]?(?:\d+(?:\.\d*)?|\.\d+))$/', $text, $m)) {
            return ['kind' => $m[1] === '<' ? 'below' : 'above', 'text' => $text, 'number' => $m[2]];
        }

        return Number::valid($text) ? ['kind' => 'numeric', 'text' => $text, 'number' => $text] : ['kind' => 'text', 'text' => trim($typed), 'number' => null];
    }

    /** The number with the decimals a test is shown with. The stored result stays as it came. */
    public static function show(string $stored, ?int $decimals): string
    {
        $value = self::parse($stored);

        return $value['kind'] === 'numeric' && $decimals !== null ? (string) Number::of($value['number'])->toScale($decimals, Number::UP) : $stored;
    }
}
