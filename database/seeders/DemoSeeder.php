<?php

namespace Database\Seeders;

use App\Domain\Digits;
use App\Models\Bill;
use App\Models\Control;
use App\Models\Counter;
use App\Models\Critical;
use App\Models\Doctor;
use App\Models\Licence;
use App\Models\Machine;
use App\Models\Member;
use App\Models\Order;
use App\Models\Org;
use App\Models\Range;
use App\Models\Referrer;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Serial;
use App\Models\Study;
use App\Models\Test;
use App\Models\TestField;
use App\Models\User;
use App\Services\BillDesk;
use App\Services\CriticalDesk;
use App\Services\DoctorDesk;
use App\Services\ImagingDesk;
use App\Services\LabDesk;
use App\Services\OrgSetup;
use App\Services\PatientDesk;
use App\Services\Pins;
use App\Services\PriceList;
use App\Services\QcDesk;
use App\Services\ReportDesk;
use App\Services\SampleDesk;
use App\Services\ShiftDesk;
use App\Support\Catalogue;
use App\Support\Tenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Three invented organisations with a year of invented work, made through the same services the screens use.
 * No name, phone or number belongs to anybody: the phones are from a block that is not in use, and every range is a sample.
 * DEMO_DAYS makes it shorter.
 */
class DemoSeeder extends Seeder
{
    public const PIN = '135790';

    private const NOTE = 'নমুনা, রোগীর কাজে নয়';

    protected const WOMEN = ['রহিমা বেগম', 'সালমা আক্তার', 'নাসরিন সুলতানা', 'ফাতেমা খাতুন', 'শিউলি রানী দাস', 'মরিয়ম বেগম', 'তাসলিমা আক্তার', 'জাহানারা বেগম', 'রোকেয়া খাতুন', 'সুমাইয়া ইসলাম', 'নুসরাত জাহান', 'অঞ্জলি বিশ্বাস', 'হাসিনা পারভীন', 'লাভলী আক্তার', 'মাহমুদা খানম', 'শারমিন নাহার'];

    protected const MEN = ['আব্দুল করিম', 'মো. রফিকুল ইসলাম', 'সুব্রত কুমার পাল', 'জসিম উদ্দিন', 'মো. শাহ আলম', 'কামরুল হাসান', 'আনোয়ার হোসেন', 'বিমল চন্দ্র রায়', 'মোস্তাফিজুর রহমান', 'হাবিবুর রহমান', 'নজরুল ইসলাম', 'সোহেল রানা', 'তপন সরকার', 'আবুল কালাম', 'মিজানুর রহমান', 'দেলোয়ার হোসেন'];

    private const PRICES = ['cbc' => 400, 'hb' => 150, 'esr' => 150, 'bg' => 150, 'fbs' => 150, '2hpp' => 150, 'rbs' => 150, 'a1c' => 900, 'cre' => 350, 'urea' => 300, 'ua' => 350, 'elec' => 900, 'lip' => 1000, 'bil' => 250, 'alt' => 350, 'ast' => 350, 'alp' => 350, 'tp' => 500, 'ca' => 400, 'crp' => 600, 'ns1' => 500, 'tsh' => 700, 'ure' => 200, 'usg-wa' => 1200, 'usg-preg' => 1200, 'xr-chest' => 500, 'ecg' => 300, 'echo' => 2000];

    /** field => [low, high, critical low, critical high, usual, spread]. Samples for a demonstration, never for a patient. */
    private const SAMPLE = [
        'cbc.HGB' => ['12.0', '16.0', '7.0', '20.0', 12.8, 1.6], 'cbc.WBC' => ['4.00', '11.00', '2.00', '30.00', 7.8, 2.2], 'cbc.RBC' => ['4.00', '5.50', null, null, 4.6, 0.4], 'cbc.HCT' => ['36.0', '46.0', '20.0', '60.0', 39, 3.5], 'cbc.PLT' => ['150', '400', '50', '1000', 250, 60],
        'cre.CREA' => ['0.60', '1.20', null, '5.00', 0.95, 0.25], 'fbs.FBS' => ['3.9', '6.1', '2.5', '25.0', 6.0, 1.7], 'rbs.RBS' => ['3.9', '7.8', '2.5', '25.0', 7.4, 2.2], 'a1c.A1C' => ['4.0', '5.6', null, null, 6.3, 1.2], 'lip.CHOL' => ['120', '200', null, null, 192, 30], 'lip.HDL' => ['40', '60', null, null, 45, 6], 'lip.TG' => ['50', '150', null, null, 160, 45],
        'alt.ALT' => ['7', '56', null, null, 38, 18], 'ast.AST' => ['5', '40', null, null, 30, 12], 'bil.BILT' => ['0.2', '1.2', null, '15.0', 0.8, 0.3], 'ua.UA' => ['3.5', '7.2', null, null, 5.8, 1.1], 'urea.UREA' => ['15', '40', null, '200', 28, 7], 'crp.CRP' => ['0.0', '6.0', null, null, 7, 5], 'tsh.TSH' => ['0.40', '4.00', null, null, 2.4, 1.1],
        'elec.NA' => ['135', '145', '120', '160', 139, 3], 'elec.K' => ['3.5', '5.1', '2.8', '6.2', 4.2, 0.4], 'elec.CL' => ['98', '107', null, null, 102, 2.5], 'elec.HCO3' => ['22', '29', null, null, 25, 1.8], 'esr.ESR' => ['0', '20', null, null, 18, 10], 'hb.HGB' => ['12.0', '16.0', '7.0', '20.0', 12.6, 1.5],
    ];

    protected array $tests = [];

    protected array $people = [];

    private int $phone = 0;

    public function run(): void
    {
        mt_srand(2026);
        config(['hashing.bcrypt.rounds' => 4, 'hashing.argon.memory' => 1024, 'hashing.argon.time' => 1]);
        app()->forgetInstance('hash');
        \Illuminate\Support\Facades\Hash::clearResolvedInstances();
        $real = CarbonImmutable::now();
        $days = max(3, (int) env('DEMO_DAYS', 365));
        foreach ([['diagnostic', 'শাপলা ডায়াগনস্টিক (ডেমো)', 'Shapla Diagnostic (Demo)'], ['chamber', 'কদম চেম্বার (ডেমো)', 'Kadam Chamber (Demo)'], ['both', 'শিমুল ক্লিনিক ও ডায়াগনস্টিক (ডেমো)', 'Shimul Clinic & Diagnostic (Demo)']] as $i => [$kind, $name, $en]) {
            Carbon::setTestNow($real->subDays($days + 1)->setTime(8, 0));
            CarbonImmutable::setTestNow(Carbon::getTestNow());
            $org = $this->organisation($i + 1, $kind, $name, $en);
            for ($d = $days; $d >= 0; $d--) {
                $this->day($org, $real->subDays($d), $d, $real);
            }
            Tenant::leave();
            $this->command?->info("$name: ".Bill::withoutGlobalScope('org')->where('org_id', $org->id)->count().' bills');
        }
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    protected function at(CarbonImmutable $time): void
    {
        Carbon::setTestNow($time);
        CarbonImmutable::setTestNow($time);
    }

    private function organisation(int $n, string $kind, string $name, string $en): Org
    {
        $owner = User::updateOrCreate(['hub_id' => 900000 + $n * 100], ['name' => 'ডেমো মালিক '.Digits::bn((string) $n), 'locale' => 'bn']);
        $org = app(OrgSetup::class)->create($owner, $name, $kind, ['is_demo' => true, 'address' => 'বানানো সড়ক, নমুনা শহর', 'phone' => '01000-000000']);
        $org->update(['name_en' => $en, 'setup_done_at' => now()]);
        Tenant::enter($org);
        $me = Member::firstOrFail();
        Tenant::enter($org, $me);
        Pins::set($me, self::PIN);
        \App\Models\Branch::first()->update(['licence_address' => 'বানানো সড়ক, নমুনা শহর', 'address' => 'বানানো সড়ক, নমুনা শহর']);
        $this->people = ['owner' => $me];
        $roles = [['manager', 'ডেমো ম্যানেজার', []], ['reception', 'ডেমো রিসেপশন', ['discount_limit' => '10']], ['accountant', 'ডেমো হিসাবরক্ষক', []], ['store', 'ডেমো স্টোর', []]];
        $lab = [['technologist', 'ডেমো টেকনোলজিস্ট', ['title' => 'Medical Technologist (demo)']], ['signer', 'ডেমো প্যাথলজিস্ট', ['qualified' => true, 'bmdc_no' => 'DEMO-0001', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Consultant Pathologist (demo)', 'degrees' => 'MBBS, demo only', 'sees_secret' => true, 'on_licence' => true]],
            ['radiographer', 'ডেমো রেডিওগ্রাফার', []], ['radiologist', 'ডেমো রেডিওলজিস্ট', ['qualified' => true, 'bmdc_no' => 'DEMO-0002', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Consultant Radiologist (demo)', 'degrees' => 'MBBS, demo only', 'on_licence' => true]]];
        $doctors = [['doctor', 'ডা. নমুনা এক (ডেমো)', ['qualified' => true, 'bmdc_no' => 'DEMO-0003', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Medicine (demo)', 'degrees' => 'MBBS, demo only']], ['doctor', 'ডা. নমুনা দুই (ডেমো)', ['qualified' => true, 'bmdc_no' => 'DEMO-0004', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Gynaecology (demo)', 'degrees' => 'MBBS, demo only']]];
        foreach ([...$roles, ...($org->hasLab() ? $lab : []), ...$doctors, ...($org->hasClinic() ? [['nurse', 'ডেমো নার্স', []]] : [])] as $i => [$role, $person, $more]) {
            $user = User::updateOrCreate(['hub_id' => 900000 + $n * 100 + $i + 1], ['name' => $person, 'locale' => 'bn']);
            $m = Member::create($more + ['user_id' => $user->id, 'name' => $person, 'roles' => [$role], 'discount_limit' => '10']);
            Pins::set($m, self::PIN);
            $this->people[$role] ??= $m;
            $this->people[$role.($i)] = $m;
        }
        foreach (['ডা. পাঠান এক (বানানো)', 'ডা. পাঠান দুই (বানানো)'] as $r) {
            Referrer::create(['name' => $r, 'kind' => 'doctor']);
        }
        if ($org->hasLab()) {
            $this->laboratory($org);
        }
        $this->more($org);

        return $org;
    }

    private function laboratory(Org $org): void
    {
        Catalogue::install();
        $this->tests = Test::with('fields')->get()->keyBy('code')->all();
        foreach ($this->tests as $code => $test) {
            PriceList::set('test', $test->id, (self::PRICES[$code] ?? 500) * 100);
        }
        foreach (\App\Models\Panel::all() as $panel) {
            PriceList::set('panel', $panel->id, (int) round(collect($panel->test_ids)->sum(fn ($id) => PriceList::of('test', $id) ?? 0) * 0.9 / 5000) * 5000);
        }
        foreach (self::SAMPLE as $key => [$low, $high, $cl, $ch]) {
            [$test, $field] = explode('.', $key);
            isset($this->tests[$test]) && Range::create(['field_id' => $this->tests[$test]->fields->firstWhere('code', $field)->id, 'from_days' => 0, 'low' => $low, 'high' => $high, 'crit_low' => $cl, 'crit_high' => $ch, 'source' => self::NOTE, 'starts_on' => now()->format('Y-m-d'), 'proposed_by' => $this->people['signer']->id, 'approved_by' => $this->people['signer']->id, 'approved_at' => now()]);
        }
        $cell = Machine::create(['name' => 'Cell counter (demo)', 'model' => 'Demo 3-part', 'dept' => 'hematology', 'test_ids' => [$this->tests['cbc']->id], 'map' => collect(['HGB', 'WBC', 'RBC', 'HCT', 'PLT'])->mapWithKeys(fn ($c) => [$c => ['field' => $c]])->all(), 'calibrated_on' => now()->format('Y-m-d'), 'calibrate_by' => now()->addDays(400)->format('Y-m-d')]);
        $bio = Machine::create(['name' => 'Biochemistry analyser (demo)', 'model' => 'Demo semi-auto', 'dept' => 'biochemistry', 'test_ids' => [$this->tests['cre']->id], 'map' => ['CREA' => ['field' => 'CREA']], 'calibrated_on' => now()->format('Y-m-d'), 'calibrate_by' => now()->addDays(360)->format('Y-m-d')]);
        foreach ([[$cell, 'cbc', 'HGB', '12.5', '0.3'], [$bio, 'cre', 'CREA', '1.20', '0.06']] as [$m, $t, $f, $mean, $sd]) {
            Control::create(['machine_id' => $m->id, 'field_id' => $this->tests[$t]->fields->firstWhere('code', $f)->id, 'level' => 'L1', 'lot' => 'DEMO-01', 'mean' => $mean, 'sd' => $sd, 'source' => self::NOTE, 'expires_on' => now()->addYears(2)->format('Y-m-d')]);
        }
        Licence::create(['kind' => 'dghs', 'no' => 'DEMO-HSM-0001', 'address' => 'বানানো সড়ক, নমুনা শহর', 'categories' => [], 'ends_on' => now()->addDays(400)->format('Y-m-d')]);
    }

    /** Beds, stock, doctors and the like: written with the step that built them. */
    protected function more(Org $org): void
    {
        $hours = array_fill_keys([1, 2, 3, 4, 5, 6, 7], ['09:00', '21:30']);
        foreach (array_filter($this->people, fn ($m, $k) => preg_match('/^doctor\d+$/', (string) $k), ARRAY_FILTER_USE_BOTH) as $i => $m) {
            Doctor::create(['member_id' => $m->id, 'speciality' => $m->title, 'fee_new' => 80000, 'fee_old' => 50000, 'fee_report' => 20000, 'old_days' => 30, 'centre_percent' => '20', 'tax_percent' => '10', 'minutes' => 10, 'daily_limit' => 60, 'hours' => $hours, 'away' => [], 'online' => true, 'active' => true,
                'own' => ['pad' => ['mode' => 'plain', 'size' => 'A4', 'top' => 45, 'bottom' => 20, 'left' => 12, 'right' => 12, 'head' => 'MBBS (demo)', 'chamber' => 'বানানো সড়ক, নমুনা শহর'],
                'medicines' => [['name' => 'Tab. Demo-A', 'dose' => '1+0+1', 'when' => 'খাওয়ার পরে', 'days' => '৭ দিন'], ['name' => 'Cap. Demo-B', 'dose' => '0+0+1', 'when' => 'খাওয়ার আগে', 'days' => '১৪ দিন'], ['name' => 'Syp. Demo-C', 'dose' => '1+1+1', 'when' => 'খাওয়ার পরে', 'days' => '৫ দিন']]]]);
        }
        $org->hasLab() && ReportTemplate::create(['dept' => 'usg', 'name' => 'USG, demo only', 'is_normal' => false, 'active' => true, 'sections' => [['title' => 'Findings', 'text' => 'SAMPLE TEXT, NOT FOR PATIENTS. CBD measures {CBD} mm.'], ['title' => 'Impression', 'text' => 'Sample impression, demo only.']]]);
    }

    protected function dayMore(Org $org, CarbonImmutable $day, int $ago, CarbonImmutable $real): void
    {
        $desk = app(DoctorDesk::class);
        $open = $day->setTime(9, 5);
        if ($ago === 0 && $real->lt($open)) {
            return;
        }
        foreach (Doctor::with('member')->get() as $doctor) {
            $this->at($open);
            Tenant::enter($org, $this->people['reception']);
            $count = $ago === 0 ? 9 : mt_rand(1, 3);
            for ($i = 0; $i < $count; $i++) {
                $known = mt_rand(0, 2) > 0 ? \App\Models\Patient::inRandomOrder(mt_rand())->first() : null;
                $patient = $known ?? app(PatientDesk::class)->create($this->somebody());
                if (Serial::where('doctor_id', $doctor->id)->where('patient_id', $patient->id)->where('day', $day->format('Y-m-d'))->exists()) {
                    continue;
                }
                $serial = $desk->book($doctor, $patient, ['uuid' => (string) Str::uuid(), 'day' => $day->format('Y-m-d')]);
                if ($ago === 0 && $i > 6) {
                    continue;
                }
                $desk->step($serial, 'arrived');
                if ($serial->fee > 0) {
                    $bill = app(BillDesk::class)->create(Counter::firstOrFail(), ['uuid' => (string) Str::uuid(), 'patient_id' => $patient->id, 'items' => [['type' => 'fee', 'id' => $serial->id]]]);
                    app(BillDesk::class)->pay($bill, ['uuid' => (string) Str::uuid(), 'method' => 'cash', 'amount' => $bill->net]);
                }
                if ($ago === 0 && $i > 3) {
                    continue;
                }
                Tenant::enter($org, $doctor->member);
                $visit = $desk->visit($serial->refresh());
                $this->at(CarbonImmutable::now()->addMinutes(9)->min($ago === 0 ? $real : $day->setTime(20, 0)));
                $tests = $this->tests && mt_rand(0, 2) === 0 ? [$this->tests['cbc']->id, $this->tests['cre']->id] : [];
                $desk->save($visit, ['complaints' => 'নমুনা অভিযোগ, বানানো', 'vitals' => ['bp' => mt_rand(110, 135).'/'.mt_rand(70, 88), 'pulse' => (string) mt_rand(68, 92), 'weight' => (string) mt_rand(48, 82)], 'diagnosis' => 'Demo entry', 'advice' => 'নমুনা পরামর্শ, রোগীর কাজে নয়', 'medicines' => array_slice($doctor->own['medicines'], 0, mt_rand(1, 3)), 'test_ids' => $tests, 'follow_up' => mt_rand(0, 2) ? null : $day->addDays(mt_rand(3, 14))->format('Y-m-d')], true);
                Tenant::enter($org, $this->people['reception']);
            }
        }
    }

    private function day(Org $org, CarbonImmutable $day, int $ago, CarbonImmutable $real): void
    {
        if ($org->hasLab()) {
            $counter = Counter::firstOrFail();
            $end = $ago === 0 ? $real : $day->setTime(21, 0);
            $this->at($start = $day->setTime(8, 5));
            if ($start->lt($end)) {
                Tenant::enter($org, $this->people['reception']);
                $shift = app(ShiftDesk::class)->open($counter, 200000);
                Tenant::enter($org, $this->people['technologist']);
                foreach (Control::with('machine')->get() as $c) {
                    $z = $this->near(0, 0.8, 2);
                    app(QcDesk::class)->run($c->machine, $c->field_id, [$c->id => (string) round((float) $c->mean + max(-1.8, min(1.8, (float) $z)) * (float) $c->sd, 3)]);
                }
                $count = $ago === 0 ? 18 : mt_rand(3, 6);
                $open = (int) $start->diffInMinutes($end);
                for ($i = 0; $i < $count; $i++) {
                    // The last of today came a moment ago, so every desk has something to do.
                    $at = $ago === 0 && $i >= 11 ? $end->subMinutes(min($open, 5 * (18 - $i))) : $start->addMinutes((int) ($open * ($i + mt_rand(1, 9) / 10) / $count * ($ago === 0 ? 1 : 0.7)));
                    $this->visit($org, $at, $end, $ago === 0);
                }
                if ($ago > 0) {
                    $this->at($end);
                    Tenant::enter($org, $this->people['reception']);
                    $sums = \App\Models\Payment::where('shift_id', $shift->id)->groupBy('method')->selectRaw('method, sum(amount) as total')->pluck('total', 'method')->map(fn ($v) => (int) $v)->all();
                    app(ShiftDesk::class)->close($shift, ['cash' => ($sums['cash'] ?? 0) + 200000] + $sums, null);
                }
            }
        }
        $this->dayMore($org, $day, $ago, $real);
    }

    /** @return array{name: string, sex: string, age: string, phone: string, new_for_sure: true, consent: true} */
    protected function somebody(): array
    {
        $sex = mt_rand(0, 9) < 5 ? 'female' : 'male';
        $names = $sex === 'female' ? self::WOMEN : self::MEN;

        return ['name' => $names[array_rand($names)], 'sex' => $sex, 'age' => (string) mt_rand(4, 78), 'phone' => '01000'.str_pad((string) (++$this->phone % 1000000), 6, '0', STR_PAD_LEFT), 'new_for_sure' => true, 'consent' => true];
    }

    protected function near(float $mean, float $spread, int $decimals): string
    {
        $z = sqrt(-2 * log(max(1e-9, mt_rand() / mt_getrandmax()))) * cos(2 * M_PI * mt_rand() / mt_getrandmax());

        return number_format($mean + $z * $spread, $decimals, '.', '');
    }

    /** One patient from the counter to the handing over, as far as the time allows. */
    private function visit(Org $org, CarbonImmutable $time, CarbonImmutable $end, bool $today): void
    {
        $sets = [['cbc'], ['cbc', 'cre'], ['fbs', '2hpp', 'a1c'], ['lip', 'cre', 'fbs'], ['cbc', 'crp', 'ns1'], ['alt', 'ast', 'bil'], ['tsh'], ['cbc', 'esr', 'ure'], ['elec', 'cre'], ['ua', 'cre'], ['usg-wa'], ['xr-chest', 'cbc'], ['ecg'], ['bg', 'cbc']];
        $codes = array_values(array_filter($sets[array_rand($sets)], fn ($c) => isset($this->tests[$c])));
        $this->at($time);
        Tenant::enter($org, $this->people['reception']);
        $known = mt_rand(0, 9) < 2 ? \App\Models\Patient::inRandomOrder(mt_rand())->value('id') : null;
        $who = $known ? ['patient_id' => $known] : ['patient' => $this->somebody()];
        $desk = app(BillDesk::class);
        $bill = $desk->create(Counter::firstOrFail(), $who + ['uuid' => (string) Str::uuid(), 'items' => array_map(fn ($c) => ['type' => 'test', 'id' => $this->tests[$c]->id], $codes), 'urgent' => mt_rand(0, 19) === 0, 'referrer_id' => mt_rand(0, 2) ? null : Referrer::inRandomOrder(mt_rand())->value('id'), 'source' => 'self'] + (mt_rand(0, 6) ? [] : ['discounts' => [['kind' => 'percent', 'value' => '10']], 'discount_reason' => 'পরিচিত রোগী']));
        $part = mt_rand(0, 5) === 0 ? intdiv($bill->net, 20000) * 10000 : $bill->net;
        $part > 0 && $desk->pay($bill, ['uuid' => (string) Str::uuid(), 'method' => ['cash', 'cash', 'cash', 'bkash', 'nagad'][mt_rand(0, 4)], 'amount' => $part]);
        $step = function (int $from, int $to) use (&$time, $end) {
            $time = $time->addMinutes(mt_rand($from, $to));
            $this->at($time->min($end));

            return $time->lt($end);
        };
        if (! $step(4, 14)) {
            return;
        }
        $samples = app(SampleDesk::class);
        foreach ($bill->samples()->get() as $s) {
            $samples->take($s, true);
        }
        if (! $step(8, 25)) {
            return;
        }
        Tenant::enter($org, $this->people['technologist']);
        foreach ($bill->samples()->get() as $s) {
            $samples->receive($s);
        }
        foreach (Study::with('order.test')->whereHas('order', fn ($q) => $q->where('bill_id', $bill->id))->get() as $study) {
            if (! $step(5, 20)) {
                return;
            }
            Tenant::enter($org, $this->people['radiographer']);
            $imaging = app(ImagingDesk::class);
            $imaging->take($study, ['pregnancy_asked' => true, 'films' => $study->order->test->dept === 'xray' ? [['size' => '14x17', 'count' => 1]] : []]);
            if (! $step(10, 40)) {
                return;
            }
            Tenant::enter($org, $this->people['radiologist']);
            $imaging->write($study->refresh(), ['sections' => [['title' => 'Findings', 'text' => 'SAMPLE TEXT, NOT FOR PATIENTS.'], ['title' => 'Impression', 'text' => 'Sample impression, demo only.']], 'seen_all' => true]);
            if (! $step(5, 30)) {
                return;
            }
            app(ReportDesk::class)->approve(Order::with(['test', 'sample', 'bill', 'patient'])->findOrFail($study->order_id), self::PIN);
        }
        $lab = app(LabDesk::class);
        foreach (Order::with(['test.fields', 'sample', 'patient', 'bill'])->where('bill_id', $bill->id)->get()->filter(fn ($o) => $o->test->kind === 'lab') as $order) {
            if (! $step(12, 45)) {
                return;
            }
            Tenant::enter($org, $this->people['technologist']);
            $values = $this->values($order);
            $lab->enter($order, $values);
            if ($order->test->double_entry) {
                Tenant::enter($org, $this->people['signer']);
                $lab->enter($order, $values);
                Tenant::enter($org, $this->people['technologist']);
            }
            foreach ($order->results()->where('current', true)->where('delta_open', true)->get() as $r) {
                $lab->acceptDelta($r, 'নমুনা ও নাম মিলিয়ে দেখা হয়েছে');
            }
            foreach (Critical::where('order_id', $order->id)->where('state', '!=', 'told')->get() as $c) {
                if (! $today) {
                    $this->at(CarbonImmutable::now()->addMinutes(4));
                    app(CriticalDesk::class)->call($c, 'ডা. পাঠান এক (বানানো)', '01000000000', true, true);
                }
            }
            if (! $step(4, 20)) {
                return;
            }
            $lab->verify($order->refresh());
            if (! $step(5, 40)) {
                return;
            }
            Tenant::enter($org, $this->people['signer']);
            $report = app(ReportDesk::class)->approve($order->refresh()->load(['test', 'sample', 'bill', 'patient']), self::PIN);
            if ($step(15, 90) && mt_rand(0, 9) > 0) {
                Tenant::enter($org, $this->people['reception']);
                $report = app(ReportDesk::class)->signed(Report::findOrFail($report->id));
                app(ReportDesk::class)->deliver($report, $bill->patient->name);
            }
        }
        $this->at($end);
    }

    /** @return array<string, string> */
    private function values(Order $order): array
    {
        $out = [];
        $differential = ['NEU' => 58, 'LYM' => 32, 'MON' => 5, 'EOS' => 4, 'BAS' => 1];
        foreach ($order->test->fields->whereNull('formula') as $f) {
            /** @var TestField $f */
            $s = self::SAMPLE[$order->test->code.'.'.$f->code] ?? null;
            $out[$f->code] = match (true) {
                isset($differential[$f->code]) => (string) $differential[$f->code], $f->kind === 'choice' => $f->choices[mt_rand(0, 9) ? 0 : count($f->choices) - 1], $f->kind === 'text' => 'Sample text, demo', $f->code === 'RDW' => $this->near(13.5, 0.7, 1),
                $s !== null => (string) max((float) $s[0] * 0.55, (float) $this->near($s[4], $s[5], $f->decimals ?? 0)), default => $this->near(6, 0.8, $f->decimals ?? 0)
            };
        }

        return $out;
    }
}
