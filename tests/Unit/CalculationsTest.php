<?php

namespace Tests\Unit;

use App\Domain\Age;
use App\Domain\Bill;
use App\Domain\Delta;
use App\Domain\DoctorShare;
use App\Domain\Flag;
use App\Domain\Formulas;
use App\Domain\Money;
use App\Domain\Pregnancy;
use App\Domain\Profit;
use App\Domain\Ranges;
use App\Domain\Reagents;
use App\Domain\ResultValue;
use App\Domain\Turnaround;
use App\Domain\Units;
use App\Domain\Westgard;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Section 14 of docs/SPEC.md, tests 1 to 15. The numbers come from there. The ranges here are for tests only, never for patients. */
class CalculationsTest extends TestCase
{
    private function lines(): array
    {
        return [
            ['id' => 1, 'price' => 40000, 'dept' => 'pathology'], ['id' => 2, 'price' => 100000, 'dept' => 'pathology'],
            ['id' => 3, 'price' => 35000, 'dept' => 'pathology'], ['id' => 4, 'price' => 120000, 'dept' => 'imaging'],
        ];
    }

    public function test_01_bill_with_a_discount_on_one_department(): void
    {
        $this->assertSame(295000, Bill::total($this->lines(), [])['net']);
        $bill = Bill::total($this->lines(), [['kind' => 'percent', 'value' => '10', 'dept' => 'pathology']]);
        $this->assertSame(277500, $bill['net']);
        $this->assertSame(77500, Bill::due($bill['net'], 200000));
    }

    public function test_02_cancelling_a_line_gives_money_back_and_leaves_the_other_discounts_alone(): void
    {
        $bill = Bill::total($this->lines(), [['kind' => 'percent', 'value' => '10', 'dept' => 'pathology']]);
        $after = Bill::cancel($bill['lines'], [4], 200000);
        $this->assertSame(157500, $after['net']);
        $this->assertSame(42500, $after['refund']);
        $this->assertSame(17500, $after['discount']);
    }

    public function test_03_a_discount_is_split_to_the_last_paisa(): void
    {
        $this->assertSame([3334, 3333, 3333], Money::split(10000, [500, 500, 500]));
        $this->assertSame(10000, array_sum(Money::split(10000, [1, 7, 13])));
    }

    public function test_04_ldl_by_friedewald(): void
    {
        $this->assertSame('129', Formulas::ldl('210', '45', '180')['value']);
        $high = Formulas::ldl('210', '45', '420');
        $this->assertNull($high['value']);
        $this->assertNotEmpty($high['reason']);
    }

    public function test_05_red_cell_indices(): void
    {
        $this->assertSame('80.0', Formulas::mcv('36', '4.5')['value']);
        $this->assertSame('26.7', Formulas::mch('12', '4.5')['value']);
        $this->assertSame('33.3', Formulas::mchc('12', '36')['value']);
        $this->assertNull(Formulas::mcv('36', '0')['value']);
    }

    public function test_06_corrected_calcium(): void
    {
        $this->assertSame('9.2', Formulas::correctedCalcium('8.0', '2.5')['value']);
    }

    public function test_07_egfr_ckd_epi_2021(): void
    {
        $this->assertSame('61', Formulas::egfr('1.1', 50, 'female')['value']);
        $this->assertSame('84', Formulas::egfr('1.1', 45, 'male')['value']);
        $this->assertNull(Formulas::egfr('1.1', null, 'male')['value']);
        $this->assertNull(Formulas::egfr('1.1', 45, null)['value']);
        $this->assertNull(Formulas::egfr('1.1', 17, 'male')['value']);
    }

    public function test_08_a_unit_change_also_changes_the_range(): void
    {
        $this->assertSame('88.4', Units::convert('1.0', '88.4', 1));
        $range = Units::range(['low' => '0.5', 'high' => '1.5', 'crit_low' => null, 'crit_high' => '7'], '88.4', 1);
        $this->assertSame(['low' => '44.2', 'high' => '132.6', 'crit_low' => null, 'crit_high' => '618.8'], $range);
    }

    public function test_09_pregnancy_from_lmp(): void
    {
        $lmp = new DateTimeImmutable('2027-01-10');
        $this->assertSame('2027-10-17', Pregnancy::due($lmp)->format('Y-m-d'));
        $this->assertSame([20, 2], Pregnancy::age($lmp, new DateTimeImmutable('2027-06-01')));
    }

    public function test_10_the_range_follows_the_age_when_the_sample_was_taken(): void
    {
        $days = Age::days(new DateTimeImmutable('2026-12-24 08:00', new \DateTimeZone('Asia/Dhaka')), new DateTimeImmutable('2027-01-05 02:00', new \DateTimeZone('Asia/Dhaka')));
        $this->assertSame(12, $days);
        $ranges = [
            ['id' => 1, 'sex' => null, 'from_days' => 0, 'to_days' => 14, 'pregnant' => null, 'method' => null, 'low' => '1', 'high' => '2'],
            ['id' => 2, 'sex' => null, 'from_days' => 15, 'to_days' => 60, 'pregnant' => null, 'method' => null, 'low' => '3', 'high' => '4'],
        ];
        $this->assertSame(1, Ranges::pick($ranges, $days, 'male', false, null)['id']);
        $this->assertNull(Ranges::pick($ranges, 61, 'male', false, null));
    }

    public function test_11_westgard(): void
    {
        $judge = fn (array $runs) => Westgard::judge($runs, '100', '2');
        $this->assertSame(['warning', '1-2s'], $judge([['104.5']]));
        $this->assertSame(['rejected', '1-3s'], $judge([['106.5']]));
        $this->assertSame(['rejected', '2-2s'], $judge([['104.2'], ['104.6']]));
        $this->assertSame(['rejected', 'R-4s'], $judge([['104.2', '95.8']]));
        $this->assertSame(['ok', null], $judge([['104.5'], ['100.1']]));
        $this->assertSame(['ok', null], $judge([['104']]));
    }

    public function test_12_reagent_match(): void
    {
        $match = Reagents::match(500, 412, 9, 8, 5, 48);
        $this->assertSame([66, 18], [$match['expected'], $match['difference']]);
    }

    public function test_13_profit_of_a_test(): void
    {
        $this->assertSame(24000, Profit::ofTest(40000, ['discount' => 4000, 'reagent' => 8500, 'consumables' => 1500, 'reader' => 2000]));
    }

    public function test_14_doctor_share(): void
    {
        $this->assertSame(['total' => 1440000, 'centre' => 360000, 'doctor' => 1080000],
            DoctorShare::of([...array_fill(0, 17, 80000), ...array_fill(0, 2, 40000), 0, 0, 0], '25'));
    }

    public function test_15_turnaround(): void
    {
        $t = Turnaround::of(new DateTimeImmutable('2027-01-05 09:10'), new DateTimeImmutable('2027-01-05 12:40'), 240);
        $this->assertSame(['minutes' => 210, 'on_time' => true], $t);
    }

    public function test_results_keep_their_digits_and_signs(): void
    {
        $this->assertSame(['numeric', '.50'], [ResultValue::parse('.50')['kind'], ResultValue::parse('.50')['text']]);
        $this->assertSame(['below', '0.01'], [ResultValue::parse('<0.01')['kind'], ResultValue::parse('<0.01')['number']]);
        $this->assertSame('above', ResultValue::parse('> 1000')['kind']);
        $this->assertSame('text', ResultValue::parse('Trace')['kind']);
        $this->assertSame('12.5', ResultValue::parse('১২.৫')['text']);
    }

    public function test_flags(): void
    {
        $range = ['low' => '10', 'high' => '20', 'crit_low' => '5', 'crit_high' => '30'];
        foreach (['9.9' => 'L', '10' => '', '20' => '', '20.1' => 'H', '5' => 'LL', '30' => 'HH', '>40' => 'HH', '<3' => 'LL', '<15' => '?', 'Trace' => '?'] as $value => $flag) {
            $this->assertSame($flag, Flag::of((string) $value, $range), (string) $value);
        }
        $this->assertSame('none', Flag::of('12', null));
    }

    public function test_17_delta(): void
    {
        $delta = Delta::check('12.5', '7.9', 3, '30', 30);
        $this->assertSame(['-36.8', true], [$delta['percent'], $delta['stop']]);
        $this->assertFalse(Delta::check('12.5', '12.1', 3, '30', 30)['stop']);
        $this->assertFalse(Delta::check('12.5', '7.9', 90, '30', 30)['stop']);
    }

    public function test_ranges_with_a_gap_or_an_overlap_are_found(): void
    {
        $r = fn ($id, $from, $to, $sex = null) => ['id' => $id, 'sex' => $sex, 'from_days' => $from, 'to_days' => $to, 'pregnant' => null, 'method' => null, 'low' => '1', 'high' => '2'];
        $this->assertSame([], Ranges::problems([$r(1, 0, 100), $r(2, 101, null)]));
        $this->assertSame('gap', Ranges::problems([$r(1, 0, 100), $r(2, 110, null)])[0]['kind']);
        $this->assertSame('overlap', Ranges::problems([$r(1, 0, 100), $r(2, 90, null)])[0]['kind']);
        $this->assertSame([], Ranges::problems([$r(1, 0, null, 'male'), $r(2, 0, null, 'female')]));
        $this->assertSame('gap', Ranges::problems([$r(1, 0, null, 'male')])[0]['kind']);
    }

    public function test_money_is_typed_and_shown_the_way_a_counter_writes_it(): void
    {
        $this->assertSame(123456750, Money::parse('১২,৩৪,৫৬৭.৫'));
        $this->assertSame('৳১২,৩৪,৫৬৭.৫০', Money::show(123456750));
        $this->assertSame('৳12,34,567', Money::show(123456700, 'en'));
        $this->assertSame('−৳১০০', Money::show(-10000));
        $this->expectException(\InvalidArgumentException::class);
        Money::parse('12.345');
    }
}
