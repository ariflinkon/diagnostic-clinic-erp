<?php

namespace Tests\Feature;

use App\Models\Control;
use App\Models\Critical;
use App\Models\Machine;
use App\Models\MachineResult;
use App\Models\Member;
use App\Models\Report;
use App\Models\Result;
use App\Models\Rule;
use App\Services\CriticalDesk;
use App\Services\LabDesk;
use App\Services\MachineDesk;
use App\Services\PriceList;
use App\Services\QcDesk;
use App\Services\ReportDesk;
use App\Services\SampleDesk;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Section 14 of docs/SPEC.md, tests 16 to 25. The ranges are for tests only. */
class ReportSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function desk(): ReportDesk
    {
        return app(ReportDesk::class);
    }

    public function test_10_the_range_of_a_newborn_stays_when_the_report_is_printed_later(): void
    {
        $this->travelTo('2027-01-05 10:00');
        $this->org();
        $this->range('HGB', 'hb', ['from_days' => 0, 'to_days' => 14, 'low' => '1', 'high' => '2']);
        $this->range('HGB', 'hb', ['from_days' => 15, 'to_days' => null, 'low' => '3', 'high' => '4']);
        PriceList::set('test', $this->oneTest('hb')->id, 100);
        $this->as($this->signer());
        $bill = $this->bill(['hb'], ['patient' => ['name' => 'Baby Demo', 'born_on' => '2026-12-24', 'sex' => 'male']]);
        $this->receive($bill);
        $report = $this->desk()->approve($this->verified($bill, 'hb', ['HGB' => '1.5']), self::PIN);
        $this->travelTo('2027-02-05 10:00');
        $row = $report->refresh()->snapshot['rows'][0];
        $this->assertSame(['1', '2', ''], [$row['range']['low'], $row['range']['high'], $row['flag']]);
        $this->assertSame('12 d', $report->snapshot['patient']['age']);
    }

    public function test_16_no_result_and_no_approval_without_a_received_sample(): void
    {
        $this->org();
        $this->as($this->signer());
        $bill = $this->bill(['cbc']);
        $this->refused('STATE', fn () => app(LabDesk::class)->enter($this->order($bill, 'cbc'), ['HGB' => '12']));
        // Also when somebody changes the state in another way.
        DB::table('orders')->where('bill_id', $bill->id)->update(['state' => 'received']);
        $this->refused('NO_SAMPLE', fn () => app(LabDesk::class)->enter($this->order($bill, 'cbc'), ['HGB' => '12']));
        DB::table('orders')->where('bill_id', $bill->id)->update(['state' => 'verified']);
        $this->refused('NO_SAMPLE', fn () => $this->desk()->approve($this->order($bill, 'cbc'), self::PIN));
        $this->assertSame([0, 0], [Result::count(), Report::count()]);
    }

    public function test_17_a_big_jump_stops_until_the_sample_was_compared(): void
    {
        $this->org();
        Tenant::org()->put('delta_percent', '30');
        Tenant::org()->put('delta_days', 30);
        $this->as($this->signer());
        $first = $this->bill(['cbc']);
        $this->receive($first);
        $this->desk()->approve($this->verified($first, 'cbc', ['HGB' => '12.5']), self::PIN);
        $this->travel(3)->days();
        $second = $this->bill(['cbc'], ['patient_id' => $first->patient_id]);
        $this->receive($second);
        $order = $this->verified($second, 'cbc', ['HGB' => '7.9']);
        $refused = $this->refused('DELTA', fn () => $this->desk()->approve($order, self::PIN));
        $this->assertStringContainsString('নমুনা মিলিয়ে দেখুন', $refused->getMessage());
        $this->assertStringContainsString('-36.8', $refused->getMessage());
        app(LabDesk::class)->acceptDelta(Result::where('order_id', $order->id)->where('delta_open', true)->sole(), 'টিউব ও রোগী মিলিয়েছি');
        $this->assertSame('approved', $this->desk()->approve($order, self::PIN)->state);
    }

    public function test_18_the_clock_of_a_dangerous_result(): void
    {
        $org = $this->org();
        $this->range('HGB', 'cbc', ['low' => '11', 'high' => '16', 'crit_low' => '7', 'crit_high' => '20']);
        $bill = $this->bill(['cbc']);
        $this->assertGreaterThan(0, $bill->due());
        $this->receive($bill);
        $this->as($this->member(['technologist']));
        app(LabDesk::class)->enter($this->order($bill, 'cbc'), ['HGB' => '6.1']);
        $critical = Critical::sole();
        $this->travel(31)->minutes();
        $this->assertSame(1, app(CriticalDesk::class)->escalate());
        $this->refused('WHO', fn () => app(CriticalDesk::class)->call($critical, ' ', null, true, true));
        $this->assertSame('trying', app(CriticalDesk::class)->call($critical, 'ডা. নমুনা', '01700000000', true, false)->state);
        $this->assertSame('told', app(CriticalDesk::class)->call($critical, 'ডা. নমুনা', '01700000000', true, true)->state);
        $this->assertStringNotContainsString('নমুনা', DB::table('critical_calls')->value('told_to'));
        $this->assertTrue($org->is(Tenant::org()));
    }

    public function test_19_a_rejected_control_closes_one_test_on_one_machine(): void
    {
        $this->org();
        $this->as($this->signer());
        $machine = Machine::create(['name' => 'Demo', 'dept' => 'biochemistry']);
        $control = Control::create(['machine_id' => $machine->id, 'field_id' => $this->field('CREA', 'cre')->id, 'level' => 'N', 'lot' => '1', 'mean' => '100', 'sd' => '2', 'source' => 'Test']);
        $qc = app(QcDesk::class);
        $run = $qc->run($machine, $control->field_id, [$control->id => '106.5']);
        $this->assertSame(['rejected', '1-3s'], [$run->verdict, $run->rule]);
        $bill = $this->bill(['cre', 'cbc']);
        $this->receive($bill);
        $lab = app(LabDesk::class);
        $order = $lab->verify($lab->enter($this->order($bill, 'cre'), ['CREA' => '1.1'], ['source' => 'machine', 'machine_id' => $machine->id]));
        $this->refused('QC', fn () => $this->desk()->approve($order, self::PIN));
        $this->assertSame('approved', $this->desk()->approve($this->verified($bill, 'cbc', ['HGB' => '12']), self::PIN)->state);
        $this->refused('FIX_NOTE', fn () => $qc->run($machine, $control->field_id, [$control->id => '100']));
        $qc->fix($run, 'নতুন calibrator দিয়ে আবার calibration');
        $this->refused('QC', fn () => $this->desk()->approve($order, self::PIN));
        $qc->run($machine, $control->field_id, [$control->id => '100.5']);
        $this->assertSame('approved', $this->desk()->approve($order, self::PIN)->state);
    }

    public function test_20_without_a_range_nothing_looks_normal(): void
    {
        $this->org();
        $this->as($this->signer());
        $bill = $this->bill(['cbc']);
        $this->receive($bill);
        $report = $this->desk()->approve($this->verified($bill, 'cbc', ['HGB' => '12']), self::PIN);
        $this->assertSame(['none', null], [$report->snapshot['rows'][0]['flag'], $report->snapshot['rows'][0]['range']]);
        // A range that nobody approved does not count either.
        $this->range('HGB', 'cbc', ['low' => '1', 'high' => '2', 'approved_at' => null, 'approved_by' => null]);
        $bill = $this->bill(['cbc'], ['patient_id' => $bill->patient_id]);
        $this->receive($bill);
        app(LabDesk::class)->enter($this->order($bill, 'cbc'), ['HGB' => '12']);
        $this->assertSame('none', Result::latest('id')->first()->flag);
    }

    public function test_21_who_must_sign(): void
    {
        $this->org();
        $chemist = $this->signer(['bmdc_no' => null, 'bmdc_until' => null]);
        $old = $this->signer(['bmdc_until' => now()->subDay()->format('Y-m-d')]);
        $doctor = $this->signer();
        $bill = $this->bill(['cbc', 'cre', 'esr']);
        $this->receive($bill);
        $orders = array_map(fn ($c, $v) => $this->verified($bill, $c, $v), ['cbc', 'cre', 'esr'], [['HGB' => '12'], ['CREA' => '1.1'], ['ESR' => '10']]);
        $this->as($chemist);
        $this->refused('BMDC', fn () => $this->desk()->approve($orders[0], self::PIN));
        $this->as($old);
        $this->refused('BMDC_EXPIRED', fn () => $this->desk()->approve($orders[0], self::PIN));
        $this->as($chemist);
        $first = $this->desk()->approve($orders[0], self::PIN, [$chemist->id, $doctor->id]);
        $this->assertCount(2, $first->snapshot['signers']);
        // The rule changes: only new reports follow it.
        Rule::create(['key' => 'signature', 'value' => ['signers' => 2, 'registered' => 2], 'starts_on' => now()->format('Y-m-d'), 'source' => 'Test']);
        $this->refused('BMDC', fn () => $this->desk()->approve($orders[1], self::PIN, [$chemist->id, $doctor->id]));
        $this->assertSame([1, ReportDesk::hash($first->snapshot)], [$first->refresh()->snapshot['rule']['registered'], $first->hash]);
        $this->as(Tenant::run(Tenant::org(), fn () => Member::where('user_id', Tenant::org()->owner_id)->first()));
        $this->refused('FORBIDDEN', fn () => $this->desk()->approve($orders[2], self::PIN));
    }

    public function test_22_a_correction_is_a_new_version(): void
    {
        $this->org();
        $this->as($this->signer());
        $bill = $this->bill(['cbc']);
        $this->receive($bill);
        $report = $this->desk()->approve($this->verified($bill, 'cbc', ['HGB' => '12']), self::PIN);
        $this->desk()->deliver($this->desk()->signed($report), 'স্বামী');
        $before = DB::table('reports')->where('id', $report->id)->value('snapshot');
        $this->refused('STATE', fn () => app(LabDesk::class)->enter($this->order($bill, 'cbc'), ['HGB' => '13']));
        $this->refused('REASON', fn () => $this->desk()->correct($report->refresh(), ['HGB' => '13'], '', self::PIN));
        $new = $this->desk()->correct($report->refresh(), ['HGB' => '13'], 'লেখার ভুল ছিল', self::PIN);
        $this->assertSame([2, $report->no, '13.0', 'লেখার ভুল ছিল'], [$new->version, $new->no, $new->snapshot['rows'][0]['value'], $new->snapshot['reason']]);
        $this->assertSame(['corrected', $before], [$report->refresh()->state, DB::table('reports')->where('id', $report->id)->value('snapshot')]);
        $this->refused('STATE', fn () => $this->desk()->correct($report, ['HGB' => '14'], 'আবার ভুল', self::PIN));
    }

    public function test_24_two_people_write_a_blood_group(): void
    {
        $this->org();
        [$a, $b, $signer] = [$this->member(['technologist']), $this->member(['technologist']), $this->signer()];
        $bill = $this->bill(['bg']);
        $this->receive($bill);
        $lab = app(LabDesk::class);
        $this->as($a);
        $lab->enter($this->order($bill, 'bg'), ['ABO' => 'A', 'RH' => 'Positive']);
        $lab->enter($this->order($bill, 'bg'), ['ABO' => 'A', 'RH' => 'Positive']);
        $this->assertSame([0, 'received'], [Result::count(), $this->order($bill, 'bg')->state]);
        $this->as($b);
        $this->refused('DOUBLE_MISMATCH', fn () => $lab->enter($this->order($bill, 'bg'), ['ABO' => 'B', 'RH' => 'Positive']));
        $this->assertSame([0, 'repeat', 2], [Result::count(), $this->order($bill, 'bg')->state, $this->order($bill, 'bg')->run]);
        foreach ([$a, $b] as $member) {
            $this->as($member);
            $lab->enter($this->order($bill, 'bg'), ['ABO' => 'B', 'RH' => 'Positive']);
        }
        $this->as($signer);
        $this->assertSame('approved', $this->desk()->approve($lab->verify($this->order($bill, 'bg')), self::PIN)->state);
        // Another group than last time stops as well.
        $next = $this->bill(['bg'], ['patient_id' => $bill->patient_id]);
        $this->travel(1)->minutes();
        $this->receive($next);
        foreach ([$a, $b] as $member) {
            $this->as($member);
            $lab->enter($this->order($next, 'bg'), ['ABO' => 'O', 'RH' => 'Positive']);
        }
        $this->as($signer);
        $order = $lab->verify($this->order($next, 'bg'));
        $this->refused('DELTA', fn () => $this->desk()->approve($order, self::PIN));
    }

    public function test_25_messages_of_a_machine(): void
    {
        $this->org();
        $this->as($this->member(['technologist']));
        $machine = Machine::create(['name' => 'Demo', 'dept' => 'hematology', 'map' => ['HGB' => ['field' => 'HGB', 'factor' => '0.1', 'decimals' => 1], 'WBC' => ['field' => 'WBC']]]);
        $bill = $this->bill(['cbc']);
        $this->receive($bill);
        $sample = $bill->samples()->sole();
        $message = fn (string $id, string $time = '1') => "H|\\^&|||Demo|||||||P|1|$time\rP|1\rO|1|$id||^^^CBC|R\rR|1|^^^HGB|125|g/L||N||F\rR|2|^^^WBC|7.20|10*3/uL||N||F\rL|1|N\r";
        $desk = app(MachineDesk::class);
        $this->assertTrue($desk->take($machine, $message($sample->barcode))['new']);
        $this->assertFalse($desk->take($machine, $message($sample->barcode))['new']);
        $desk->take($machine, $message($sample->barcode, '2'));
        $desk->take($machine, $message('99999999999'));
        $this->assertSame(['waiting', 'unknown'], MachineResult::orderBy('id')->pluck('state')->all());
        $this->assertSame(0, Result::count());
        $desk->accept(MachineResult::oldest('id')->first());
        $this->assertSame(['12.5', 'machine'], [Result::where('field_id', $this->field('HGB', 'cbc')->id)->sole()->value, Result::first()->source]);
        $this->assertSame('7.20', Result::where('field_id', $this->field('WBC', 'cbc')->id)->sole()->value);
        $this->refused('STATE', fn () => $desk->accept(MachineResult::latest('id')->first()));
    }

    public function test_formulas_on_a_bill(): void
    {
        $this->org();
        $this->as($this->member(['technologist']));
        $bill = $this->bill(['cbc', 'lip', 'cre', 'tp', 'ca']);
        $this->receive($bill);
        $lab = app(LabDesk::class);
        $lab->enter($this->order($bill, 'cbc'), ['HGB' => '12', 'HCT' => '36', 'RBC' => '4.5']);
        $lab->enter($this->order($bill, 'lip'), ['CHOL' => '210', 'HDL' => '45', 'TG' => '420']);
        $lab->enter($this->order($bill, 'tp'), ['TP' => '6.0', 'ALB' => '2.5']);
        $lab->enter($this->order($bill, 'ca'), ['CA' => '8.0']);
        $value = fn (string $f, string $t) => Result::where('field_id', $this->field($f, $t)->id)->where('current', true)->sole();
        $this->assertSame(['80.0', '26.7', '33.3', '9.2'], [$value('MCV', 'cbc')->value, $value('MCH', 'cbc')->value, $value('MCHC', 'cbc')->value, $value('CCA', 'ca')->value]);
        $this->assertSame('—', $value('LDL', 'lip')->value);
        $this->assertStringContainsString('৪০০', $value('LDL', 'lip')->note);
    }

    public function test_a_bad_sample_is_asked_for_again_without_a_new_charge(): void
    {
        $this->org();
        $bill = $this->bill(['cbc']);
        $this->receive($bill);
        $this->as($this->signer());
        $this->verified($bill, 'cbc', ['HGB' => '12']);
        $new = app(SampleDesk::class)->reject($bill->samples()->sole(), 'clotted');
        $this->assertSame(['waiting', 'billed', 40000], [$new->state, $this->order($bill, 'cbc')->state, $bill->refresh()->net]);
        $this->assertSame(0, Result::where('current', true)->count());
        $this->refused('NO_RESULT', function () use ($bill) {
            $this->receive($bill);
            DB::table('orders')->where('bill_id', $bill->id)->update(['state' => 'verified']);
            $this->desk()->approve($this->order($bill, 'cbc'), self::PIN);
        });
    }

    public function test_the_approver_shows_who_they_are(): void
    {
        $this->org();
        $this->as($this->signer());
        $bill = $this->bill(['cbc']);
        $this->receive($bill);
        $order = $this->verified($bill, 'cbc', ['HGB' => '12']);
        foreach (range(1, 5) as $i) {
            $this->refused('PIN_WRONG', fn () => $this->desk()->approve($order, '111112'));
        }
        $this->refused('PIN_LOCKED', fn () => $this->desk()->approve($order, self::PIN));
        $this->travel(16)->minutes();
        $this->assertTrue($this->desk()->approve($order, self::PIN)->own_entry);
    }
}
