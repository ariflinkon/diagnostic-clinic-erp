<?php

namespace App\Domain;

/** Quality control. Which rules reject a run is a setting of the laboratory. */
final class Westgard
{
    public const REJECT = ['1-3s', 'R-4s', '2-2s', '4-1s', '10x'];

    /**
     * Judges the last run.
     *
     * @param  list<list<string>>  $runs  oldest first; a run has one value for each level that was measured
     * @param  list<string>  $rules  the rules that reject
     * @return array{'ok'|'warning'|'rejected', ?string}
     */
    public static function judge(array $runs, string $mean, string $sd, array $rules = ['1-3s', 'R-4s', '2-2s']): array
    {
        if (! Number::of($sd)->isPositive()) {
            throw new \InvalidArgumentException('SD must be above zero.');
        }
        $distance = fn (string $value) => Number::of($value)->minus($mean);

        return self::judgeZ(array_map(fn (array $run) => array_map(fn ($v) => (string) $distance($v)->dividedBy($sd, 6, Number::UP), $run), $runs), $rules);
    }

    /** The same for values that are already in SD, so levels with their own mean and SD can stand in one run. */
    public static function judgeZ(array $runs, array $rules): array
    {
        $run = array_map(floatval(...), $runs === [] ? [] : end($runs));
        $all = array_map(floatval(...), array_merge(...array_values($runs)));
        if ($run === []) {
            return ['ok', null];
        }
        $beyond = fn (array $z, float $sd) => count($z) > 0 && (min($z) > $sd || max($z) < -$sd);
        $last = fn (int $n) => count($all) >= $n ? array_slice($all, -$n) : [];
        $broken = [
            '1-3s' => max(array_map(abs(...), $run)) > 3,
            'R-4s' => count($run) > 1 && max($run) > 2 && min($run) < -2 && max($run) - min($run) > 4,
            '2-2s' => $beyond($last(2), 2),
            '4-1s' => $beyond($last(4), 1),
            '10x' => $beyond($last(10), 0),
        ];
        foreach (self::REJECT as $rule) {
            if ($broken[$rule] && in_array($rule, $rules, true)) {
                return ['rejected', $rule];
            }
        }
        foreach (self::REJECT as $rule) {
            if ($broken[$rule]) {
                return ['warning', $rule];
            }
        }

        return max(array_map(abs(...), $run)) > 2 ? ['warning', '1-2s'] : ['ok', null];
    }
}
