<?php

namespace App\Domain;

/**
 * Results that are worked out from other results. Each answer names its formula; when a condition is not met there is a reason and no number.
 * Units: Hb g/dL, Hct %, RBC million/µL, lipids and creatinine and calcium mg/dL, albumin and protein g/dL.
 */
final class Formulas
{
    public const VERSION = '2026-12';

    /** key => [name on the report, needs] */
    public const ALL = [
        'mcv' => ['MCV = Hct × 10 / RBC', ['HCT', 'RBC']],
        'mch' => ['MCH = Hb × 10 / RBC', ['HGB', 'RBC']],
        'mchc' => ['MCHC = Hb × 100 / Hct', ['HGB', 'HCT']],
        'ldl' => ['LDL: Friedewald', ['CHOL', 'HDL', 'TG']],
        'ag' => ['A/G = Albumin / (Protein − Albumin)', ['ALB', 'TP']],
        'ca' => ['Corrected Ca = Ca + 0.8 × (4 − Albumin)', ['CA', 'ALB']],
        'egfr' => ['eGFR: CKD-EPI 2021', ['CREA']],
    ];

    public static function mcv(string $hct, string $rbc): array
    {
        return self::ratio('mcv', $hct, $rbc, 10);
    }

    public static function mch(string $hb, string $rbc): array
    {
        return self::ratio('mch', $hb, $rbc, 10);
    }

    public static function mchc(string $hb, string $hct): array
    {
        return self::ratio('mchc', $hb, $hct, 100);
    }

    public static function ldl(string $tc, string $hdl, string $tg): array
    {
        if (! self::numbers($tc, $hdl, $tg)) {
            return self::none('ldl', 'TC, HDL ও TG সংখ্যা হতে হবে');
        }
        if (Number::of($tg)->isGreaterThan(400)) {
            return self::none('ldl', 'TG ৪০০ mg/dL-এর বেশি, তাই Friedewald সূত্রে LDL হিসাব করা যায় না');
        }
        $ldl = Number::of($tc)->minus($hdl)->minus(Number::of($tg)->dividedBy(5, 4, Number::UP));

        return $ldl->isNegative() ? self::none('ldl', 'হিসাবের ফল শূন্যের নিচে, মানগুলো মিলিয়ে দেখুন') : self::value('ldl', (string) $ldl->toScale(0, Number::UP));
    }

    public static function ag(string $albumin, string $protein): array
    {
        if (! self::numbers($albumin, $protein) || Number::of($protein)->isLessThanOrEqualTo($albumin)) {
            return self::none('ag', 'Total protein অ্যালবুমিনের চেয়ে বেশি হতে হবে');
        }

        return self::value('ag', (string) Number::of($albumin)->dividedBy(Number::of($protein)->minus($albumin), 1, Number::UP));
    }

    public static function correctedCalcium(string $calcium, string $albumin): array
    {
        if (! self::numbers($calcium, $albumin)) {
            return self::none('ca', 'Calcium ও albumin সংখ্যা হতে হবে');
        }

        return self::value('ca', (string) Number::of($calcium)->plus(Number::of(4)->minus($albumin)->multipliedBy('0.8'))->toScale(1, Number::UP));
    }

    /** CKD-EPI 2021, creatinine only, for adults. */
    public static function egfr(string $creatinine, ?int $years, ?string $sex): array
    {
        if ($years === null || ! in_array($sex, ['male', 'female'], true)) {
            return self::none('egfr', 'বয়স ও লিঙ্গ ছাড়া eGFR হিসাব হয় না');
        }
        if ($years < 18) {
            return self::none('egfr', 'এই সূত্র ১৮ বছরের নিচে নয়');
        }
        if (! self::numbers($creatinine) || Number::of($creatinine)->isNegativeOrZero()) {
            return self::none('egfr', 'Creatinine সংখ্যা হতে হবে');
        }
        [$k, $a, $f] = $sex === 'female' ? [0.7, -0.241, 1.012] : [0.9, -0.302, 1.0];
        $r = (float) $creatinine / $k;

        return self::value('egfr', (string) (int) round(142 * min($r, 1) ** $a * max($r, 1) ** -1.2 * 0.9938 ** $years * $f));
    }

    /** @param array<string, string> $v results by code; only plain numbers */
    public static function run(string $key, array $v, ?int $years, ?string $sex): array
    {
        foreach (self::ALL[$key][1] as $code) {
            if (! isset($v[$code])) {
                return self::none($key, "$code-এর ফল নেই");
            }
        }

        return match ($key) {
            'mcv' => self::mcv($v['HCT'], $v['RBC']), 'mch' => self::mch($v['HGB'], $v['RBC']), 'mchc' => self::mchc($v['HGB'], $v['HCT']),
            'ldl' => self::ldl($v['CHOL'], $v['HDL'], $v['TG']), 'ag' => self::ag($v['ALB'], $v['TP']), 'ca' => self::correctedCalcium($v['CA'], $v['ALB']),
            'egfr' => self::egfr($v['CREA'], $years, $sex),
        };
    }

    private static function ratio(string $key, string $a, string $b, int $times): array
    {
        if (! self::numbers($a, $b) || Number::of($b)->isNegativeOrZero()) {
            return self::none($key, 'মানগুলো শূন্যের বেশি সংখ্যা হতে হবে');
        }

        return self::value($key, (string) Number::of($a)->multipliedBy($times)->dividedBy($b, 1, Number::UP));
    }

    private static function numbers(string ...$values): bool
    {
        return array_filter($values, fn ($v) => ! Number::valid($v)) === [];
    }

    private static function value(string $key, string $value): array
    {
        return ['value' => $value, 'reason' => null, 'formula' => self::ALL[$key][0]];
    }

    private static function none(string $key, string $reason): array
    {
        return ['value' => null, 'reason' => $reason, 'formula' => self::ALL[$key][0]];
    }
}
