<?php

namespace App\Domain;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

/** A laboratory's own formula: numbers, + − × ÷, brackets, and other results as [CODE]. Nothing else is read, and nothing is ever run as code. */
final class Expression
{
    /** @return list<string> the codes it needs */
    public static function check(string $formula): array
    {
        $codes = [];
        self::walk($formula, function (string $code) use (&$codes) {
            $codes[] = $code;

            return BigDecimal::one();
        });

        return array_values(array_unique($codes));
    }

    /** @param array<string, string> $values */
    public static function evaluate(string $formula, array $values, int $decimals): ?string
    {
        foreach (self::check($formula) as $code) {
            if (! Number::valid($values[$code] ?? null)) {
                return null;
            }
        }
        $result = self::walk($formula, fn (string $code) => Number::of($values[$code]));

        return $result === null ? null : (string) $result->toScale($decimals, Number::UP);
    }

    private static function walk(string $formula, callable $value): ?BigDecimal
    {
        $formula = strtr(Digits::en($formula), ['×' => '*', '÷' => '/', '−' => '-']);
        $found = preg_match_all('/\s*(\d+(?:\.\d+)?|\[[A-Za-z0-9_%#-]{1,30}\]|[-+*\/()])\s*/A', $formula, $m);
        if (! $found || strlen(implode('', $m[0])) !== strlen($formula) || $found > 200) {
            throw new InvalidArgumentException('The formula has something that is not a number, a sign or a [CODE].');
        }
        $tokens = $m[1];
        $at = 0;
        $bad = fn () => throw new InvalidArgumentException('The formula is not complete.');
        $sum = null;
        // null stands for a division by zero, and stays null to the end.
        $atom = function () use (&$atom, &$sum, &$tokens, &$at, $value, $bad): ?BigDecimal {
            $t = $tokens[$at++] ?? $bad();
            if ($t === '-') {
                return $atom()?->negated();
            }
            if ($t === '(') {
                $inner = $sum();
                ($tokens[$at++] ?? '') === ')' || $bad();

                return $inner;
            }

            return $t[0] === '[' ? $value(substr($t, 1, -1)) : (ctype_digit($t[0]) ? Number::of($t) : $bad());
        };
        $product = function () use ($atom, &$tokens, &$at): ?BigDecimal {
            $left = $atom();
            while (in_array($tokens[$at] ?? '', ['*', '/'], true)) {
                $sign = $tokens[$at++];
                $right = $atom();
                $left = $left === null || $right === null || ($sign === '/' && $right->isZero()) ? null : ($sign === '*' ? $left->multipliedBy($right) : $left->dividedBy($right, 12, Number::UP));
            }

            return $left;
        };
        $sum = function () use ($product, &$tokens, &$at): ?BigDecimal {
            $left = $product();
            while (in_array($tokens[$at] ?? '', ['+', '-'], true)) {
                $sign = $tokens[$at++];
                $right = $product();
                $left = $left === null || $right === null ? null : ($sign === '+' ? $left->plus($right) : $left->minus($right));
            }

            return $left;
        };
        $result = $sum();
        $at === count($tokens) || $bad();

        return $result;
    }
}
