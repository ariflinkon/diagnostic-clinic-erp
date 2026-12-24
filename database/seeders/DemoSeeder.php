<?php

namespace Database\Seeders;

use App\Domain\Digits;
use App\Models\Admission;
use App\Models\Attendance;
use App\Models\Bed;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Contract;
use App\Models\Control;
use App\Models\Counter;
use App\Models\Critical;
use App\Models\Doctor;
use App\Models\Item;
use App\Models\Licence;
use App\Models\Machine;
use App\Models\Member;
use App\Models\Operation;
use App\Models\Order;
use App\Models\Org;
use App\Models\Package;
use App\Models\Panel;
use App\Models\Partner;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Range;
use App\Models\Referrer;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Serial;
use App\Models\StaffJob;
use App\Models\Study;
use App\Models\Supplier;
use App\Models\Test;
use App\Models\TestField;
use App\Models\TestItem;
use App\Models\User;
use App\Models\WardOrder;
use App\Models\Waste;
use App\Services\BillDesk;
use App\Services\Books;
use App\Services\CriticalDesk;
use App\Services\DoctorDesk;
use App\Services\ImagingDesk;
use App\Services\LabDesk;
use App\Services\Ledger;
use App\Services\OrgSetup;
use App\Services\PatientDesk;
use App\Services\Pins;
use App\Services\PriceList;
use App\Services\QcDesk;
use App\Services\ReportDesk;
use App\Services\SampleDesk;
use App\Services\ShiftDesk;
use App\Services\StockDesk;
use App\Services\TheatreDesk;
use App\Services\WardDesk;
use App\Support\Catalogue;
use App\Support\Tenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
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

    /** name, kind, unit, temperature, what one test uses */
    private const SHELF = [
        ['CBC reagent (demo)', 'reagent', 'test', '15-30°C', ['cbc' => 1, 'hb' => 1]], ['Creatinine kit (demo)', 'reagent', 'test', '2-8°C', ['cre' => 1]], ['Glucose kit (demo)', 'reagent', 'test', '2-8°C', ['fbs' => 1, '2hpp' => 1, 'rbs' => 1]], ['HbA1c cartridge (demo)', 'reagent', 'test', '2-8°C', ['a1c' => 1]], ['Lipid kit (demo)', 'reagent', 'test', '2-8°C', ['lip' => 1]],
        ['ALT/AST kit (demo)', 'reagent', 'test', '2-8°C', ['alt' => 1, 'ast' => 1]], ['TSH kit (demo)', 'reagent', 'test', '2-8°C', ['tsh' => 1]], ['Dengue NS1 device (demo)', 'reagent', 'test', '2-30°C', ['ns1' => 1]], ['Electrolyte pack (demo)', 'reagent', 'test', '15-30°C', ['elec' => 1]], ['Blood tube (demo)', 'supply', 'pcs', null, ['cbc' => 1, 'cre' => 1, 'fbs' => 1, 'lip' => 1, 'tsh' => 1, 'elec' => 1]], ['X-ray film 14x17 (demo)', 'supply', 'pcs', null, ['xr-chest' => 1]],
    ];

    private CarbonImmutable $now;

    protected array $tests = [];

    protected array $people = [];

    private int $phone = 0;

    public function run(): void
    {
        mt_srand(2026);
        config(['hashing.bcrypt.rounds' => 4, 'hashing.argon.memory' => 1024, 'hashing.argon.time' => 1]);
        app()->forgetInstance('hash');
        Hash::clearResolvedInstances();
        $real = CarbonImmutable::now();
        $this->now = $real;
        $days = max(3, (int) env('DEMO_DAYS', 365));
        foreach ([['diagnostic', 'শাপলা ডায়াগনস্টিক (ডেমো)', 'Shapla Diagnostic (Demo)'], ['chamber', 'কদম চেম্বার (ডেমো)', 'Kadam Chamber (Demo)'], ['both', 'শিমুল ক্লিনিক ও ডায়াগনস্টিক (ডেমো)', 'Shimul Clinic & Diagnostic (Demo)']] as $i => [$kind, $name, $en]) {
            Carbon::setTestNow($real->subDays($days + 1)->setTime(8, 0));
            CarbonImmutable::setTestNow(Carbon::getTestNow());
            $org = $this->organisation($i + 1, $kind, $name, $en);
            for ($d = $days; $d >= 0; $d--) {
                $this->office($org, $real->subDays($d), $d, $d === $days);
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
        Branch::first()->update(['licence_address' => 'বানানো সড়ক, নমুনা শহর', 'address' => 'বানানো সড়ক, নমুনা শহর']);
        $this->people = ['owner' => $me];
        $roles = [['manager', 'ডেমো ম্যানেজার', []], ['reception', 'ডেমো রিসেপশন', ['discount_limit' => '10']], ['accountant', 'ডেমো হিসাবরক্ষক', []], ['store', 'ডেমো স্টোর', []]];
        $lab = [['technologist', 'ডেমো টেকনোলজিস্ট', ['title' => 'Medical Technologist (demo)']], ['signer', 'ডেমো প্যাথলজিস্ট', ['qualified' => true, 'bmdc_no' => 'DEMO-0001', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Consultant Pathologist (demo)', 'degrees' => 'MBBS, demo only', 'sees_secret' => true, 'on_licence' => true]],
            ['radiographer', 'ডেমো রেডিওগ্রাফার', []], ['radiologist', 'ডেমো রেডিওলজিস্ট', ['qualified' => true, 'bmdc_no' => 'DEMO-0002', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Consultant Radiologist (demo)', 'degrees' => 'MBBS, demo only', 'on_licence' => true]]];
        $doctors = [['doctor', 'ডা. নমুনা এক (ডেমো)', ['qualified' => true, 'bmdc_no' => 'DEMO-0003', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Medicine (demo)', 'degrees' => 'MBBS, demo only']], ['doctor', 'ডা. নমুনা দুই (ডেমো)', ['qualified' => true, 'bmdc_no' => 'DEMO-0004', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Gynaecology (demo)', 'degrees' => 'MBBS, demo only']]];
        foreach ([...$roles, ...($org->hasLab() ? $lab : []), ...$doctors, ...($org->hasClinic() ? [['nurse', 'ডেমো নার্স', []], ['nurse', 'ডেমো নার্স দুই', []], ['doctor', 'ডা. নমুনা তিন (ডেমো)', ['qualified' => true, 'bmdc_no' => 'DEMO-0005', 'bmdc_until' => now()->addYears(3)->format('Y-m-d'), 'title' => 'Anaesthesiology (demo)', 'degrees' => 'MBBS, demo only']]] : [])] as $i => [$role, $person, $more]) {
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
        foreach (Panel::all() as $panel) {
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
        foreach (array_slice($this->doctors(), 0, 2) as $m) {
            Doctor::create(['member_id' => $m->id, 'speciality' => $m->title, 'fee_new' => 80000, 'fee_old' => 50000, 'fee_report' => 20000, 'old_days' => 30, 'centre_percent' => '20', 'tax_percent' => '10', 'minutes' => 10, 'daily_limit' => 60, 'hours' => $hours, 'away' => [], 'online' => true, 'active' => true,
                'own' => ['pad' => ['mode' => 'plain', 'size' => 'A4', 'top' => 45, 'bottom' => 20, 'left' => 12, 'right' => 12, 'head' => 'MBBS (demo)', 'chamber' => 'বানানো সড়ক, নমুনা শহর'],
                    'medicines' => [['name' => 'Tab. Demo-A', 'dose' => '1+0+1', 'when' => 'খাওয়ার পরে', 'days' => '৭ দিন'], ['name' => 'Cap. Demo-B', 'dose' => '0+0+1', 'when' => 'খাওয়ার আগে', 'days' => '১৪ দিন'], ['name' => 'Syp. Demo-C', 'dose' => '1+1+1', 'when' => 'খাওয়ার পরে', 'days' => '৫ দিন']]]]);
        }
        Partner::insert(array_map(fn ($p) => ['org_id' => $org->id, 'name' => $p[0], 'share' => $p[1], 'active' => true, 'created_at' => now(), 'updated_at' => now()], [['ডেমো অংশীদার এক', '60'], ['ডেমো অংশীদার দুই', '40']]));
        app(Books::class)->partner(Partner::firstOrFail(), 'capital', 60000000, 'bank', (string) Str::uuid());
        foreach (['manager' => 2800000, 'reception' => 1600000, 'accountant' => 2000000, 'store' => 1500000, 'technologist' => 2200000, 'nurse' => 1800000] as $role => $salary) {
            isset($this->people[$role]) && StaffJob::create(['member_id' => $this->people[$role]->id, 'salary' => $salary, 'shift_from' => '08:00', 'shift_to' => '17:00']);
        }
        $org->hasLab() && $this->shelf($org);
        $org->hasClinic() && $this->building($org);
        $org->hasLab() && ReportTemplate::create(['dept' => 'usg', 'name' => 'USG, demo only', 'is_normal' => false, 'active' => true, 'sections' => [['title' => 'Findings', 'text' => 'SAMPLE TEXT, NOT FOR PATIENTS. CBD measures {CBD} mm.'], ['title' => 'Impression', 'text' => 'Sample impression, demo only.']]]);
    }

    /** @return list<Member> */
    private function doctors(): array
    {
        return array_values(array_filter($this->people, fn ($m, $k) => preg_match('/^doctor\d+$/', (string) $k) === 1, ARRAY_FILTER_USE_BOTH));
    }

    /** Twelve beds as they stand, a package, and medicines that do not exist. */
    private function building(Org $org): void
    {
        $branch = Branch::firstOrFail()->id;
        foreach ([['মহিলা ওয়ার্ড', 'F', 'bed', 120000, 6], ['পুরুষ ওয়ার্ড', 'M', 'bed', 120000, 4], ['কেবিন', 'C', 'cabin', 300000, 3]] as [$ward, $letter, $kind, $rate, $count]) {
            for ($i = 0; $i < $count; $i++) {
                // Two rows with the passage between them; cabins stand in one.
                Bed::create(['branch_id' => $branch, 'ward' => $ward, 'label' => $letter.($i + 1), 'kind' => $kind, 'rate' => $rate, 'col' => $kind === 'cabin' ? $i + 1 : intdiv($i, 2) + 1, 'row' => $kind === 'cabin' ? 1 : $i % 2 + 1, 'state' => 'free', 'active' => true]);
            }
        }
        Package::create(['name' => 'সিজার প্যাকেজ (নমুনা)', 'price' => 2500000, 'bed_days' => 3, 'drugs' => true, 'operation' => true, 'includes' => 'অপারেশন, অজ্ঞান করা, তিন রাত বেড, ওয়ার্ডের ওষুধ', 'excludes' => 'রক্ত, শিশুর আলাদা চিকিৎসা, চতুর্থ রাত থেকে বেড, টেস্ট', 'active' => true]);
        foreach ([['Inj. Demo-P', 'drug', 6000, false], ['Tab. Demo-A', 'drug', 1200, false], ['Saline Demo 500 ml', 'drug', 12000, false], ['Inj. Demo-Controlled', 'drug', 9000, true], ['IV set (demo)', 'supply', 8000, false], ['Gauze pack (demo)', 'supply', 5000, false]] as [$name, $kind, $sell, $controlled]) {
            Item::create(['name' => $name, 'kind' => $kind, 'unit' => 'pcs', 'lead_days' => 3, 'sell' => $sell, 'controlled' => $controlled]);
        }
        $org->put('consent_text', array_fill_keys(array_keys(WardDesk::CONSENTS), "নমুনা লেখা, সই নেওয়ার জন্য নয়।\nএখানে আপনার আইনজীবী ও ডাক্তারের দেখা লেখা বসবে।"));
    }

    /** Admissions, doses, an operation now and then, and going home. */
    private function wards(Org $org, CarbonImmutable $day, int $ago, CarbonImmutable $real): void
    {
        $ward = app(WardDesk::class);
        $nurse = $this->people['nurse'];
        $doctors = $this->doctors();
        $end = $ago === 0 ? $real : $day->setTime(21, 0);
        $go = function (int $h, int $m, Member $who) use ($org, $day, $end): bool {
            $at = $day->setTime($h, $m);
            $this->at($at->min($end));
            Tenant::enter($org, $who);

            return $at->lt($end);
        };
        $this->at($day->setTime(0, 5));
        Tenant::enter($org, $this->people['owner']);
        $ward->midnight();
        Bed::where('state', 'cleaning')->update(['state' => 'free']);
        foreach (Admission::with('patient')->whereIn('state', ['admitted', 'treated'])->get() as $a) {
            $nights = (int) $a->admitted_at->startOfDay()->diffInDays($day->startOfDay());
            foreach (['08:00' => 8, '14:00' => 14, '20:00' => 20] as $slot => $hour) {
                if (! $go($hour, mt_rand(2, 20), $nurse)) {
                    break;
                }
                $ward->write($a, 'vital', ['bp' => mt_rand(108, 136).'/'.mt_rand(68, 88), 'pulse' => (string) mt_rand(68, 96), 'temp' => $this->near(98.8, 0.6, 1), 'resp' => (string) mt_rand(14, 20), 'spo2' => (string) mt_rand(95, 99)]);
                foreach (WardOrder::where('admission_id', $a->id)->whereNull('stopped_at')->get() as $o) {
                    in_array($slot, $o->times ?? [], true) && $ward->give($o, ['slot' => $slot, 'given' => true, 'qty' => 1]);
                }
            }
            if ($nights >= 1 + $a->id % 4 && $ago > 0 && $a->operations()->whereIn('state', ['planned', 'started'])->doesntExist()) {
                $go(20, 30, Member::findOrFail($a->doctor_id));
                $a = $ward->discharge($a, ['way' => 'home', 'diagnosis' => 'নমুনা, বানানো', 'treatment' => 'নমুনা চিকিৎসা, বানানো', 'medicines' => ['Tab. Demo-A, 1+0+1, ৫ দিন'], 'advice' => 'নমুনা লেখা, রোগীর কাজে নয়', 'return_on' => $day->addDays(7)->format('Y-m-d')], self::PIN);
                $go(20, 45, $this->people['reception']);
                $due = $ward->sums($a)['due'];
                $due > 0 && $ward->pay($a, ['uuid' => (string) Str::uuid(), 'amount' => $due, 'method' => 'cash'], null);
                $ward->leave($ward->settle($a, 'cash', null, null), $a->births()->pluck('pair_code')->all());
            }
        }
        $new = $ago === 0 ? 2 : (mt_rand(0, 2) > 0 ? 1 : 0) + ($ago < 3 ? 2 : 0);
        for ($i = 0; $i < $new; $i++) {
            $cut = $ago < 3 ? $i === 0 : mt_rand(0, 3) === 0;
            $who = $this->somebody();
            $cut && $who = ['sex' => 'female', 'age' => (string) mt_rand(21, 36), 'name' => self::WOMEN[array_rand(self::WOMEN)]] + $who;
            $bed = Bed::where('state', 'free')->where('label', 'like', (mt_rand(0, 3) === 0 ? 'C' : ($who['sex'] === 'male' ? 'M' : 'F')).'%')->orderBy('id')->first();
            if ($bed === null || ! $go(10, 10 + $i * 7, $this->people['reception'])) {
                continue;
            }
            $doctor = $doctors[$i % 2];
            $a = $ward->admit(['uuid' => (string) Str::uuid(), 'patient' => $who, 'doctor_id' => $doctor->id, 'bed_id' => $bed->id, 'package_id' => $cut ? Package::value('id') : null, 'guardian' => 'নমুনা স্বজন', 'guardian_phone' => '01000000000', 'reason' => 'নমুনা কারণ, বানানো', 'consents' => $cut ? ['admission', 'operation', 'anaesthesia'] : ['admission'], 'advance' => $cut ? 1500000 : 500000, 'method' => mt_rand(0, 2) ? 'cash' : 'bkash'], null);
            if (! $go(10, 40, $doctor)) {
                continue;
            }
            $ward->order($a, ['kind' => 'drug', 'text' => 'Inj. Demo-P, নমুনা নির্দেশ', 'times' => ['08:00', '14:00', '20:00'], 'item_id' => Item::where('name', 'Inj. Demo-P')->value('id')]);
            $ward->order($a, ['kind' => 'fluid', 'text' => 'Saline Demo 500 ml, নমুনা নির্দেশ', 'times' => ['14:00'], 'item_id' => Item::where('name', 'Saline Demo 500 ml')->value('id')]);
            $pain = $ward->order($a, ['kind' => 'drug', 'text' => 'Inj. Demo-Controlled, দরকার হলে (নমুনা)', 'item_id' => Item::where('controlled', true)->value('id')]);
            if ($cut) {
                $theatre = app(TheatreDesk::class);
                $busy = Operation::whereDate('starts_at', $day->format('Y-m-d'))->whereIn('state', ['planned', 'started'])->exists();
                if ($busy) {
                    continue;
                }
                $o = $theatre->plan($a, ['name' => 'নমুনা অপারেশন (ডেমো)', 'starts_at' => ($ago === 0 ? $real->addHours(2) : $day->setTime(16, 0))->toIso8601String(), 'minutes' => 60, 'surgeon_id' => $doctors[1]->id, 'assistant_id' => $doctors[0]->id, 'anaesthetist_id' => $doctors[2]->id, 'charge' => 1200000, 'surgeon_fee' => 600000]);
                if ($ago > 0) {
                    $go(16, 2, $doctors[1]);
                    $theatre->start($o, array_keys(TheatreDesk::BEFORE));
                    $go(16, 40, $doctors[1]);
                    $theatre->born($a, ['born_at' => now()->toIso8601String(), 'grams' => mt_rand(2500, 3600), 'way' => 'caesarean', 'sex' => mt_rand(0, 1) ? 'male' : 'female', 'father' => 'নমুনা বাবা']);
                    $go(17, 0, $doctors[1]);
                    $theatre->finish($o, array_keys(TheatreDesk::AFTER), [['item_id' => Item::where('name', 'Gauze pack (demo)')->value('id'), 'qty' => 3]], 'নমুনা নোট, রোগীর কাজে নয়।');
                    $go(18, 0, $nurse);
                    $ward->give($pain, ['given' => true, 'qty' => 1, 'witness_id' => $doctors[2]->id]);
                }
            }
        }
    }

    /** What one test uses, and two suppliers with different prices. */
    private function shelf(Org $org): void
    {
        foreach (['ডেমো সাপ্লাই এক', 'ডেমো সাপ্লাই দুই'] as $name) {
            Supplier::create(['name' => $name, 'phone' => '01000000000']);
        }
        foreach (self::SHELF as [$name, $kind, $unit, $heat, $tests]) {
            $item = Item::create(['name' => $name, 'kind' => $kind, 'unit' => $unit, 'temperature' => $heat, 'open_days' => $kind === 'reagent' ? 60 : null, 'lead_days' => $kind === 'reagent' ? 7 : 4]);
            foreach ($tests as $code => $qty) {
                isset($this->tests[$code]) && TestItem::create(['test_id' => $this->tests[$code]->id, 'item_id' => $item->id, 'qty' => $qty]);
            }
        }
        Contract::create(['machine_id' => Machine::firstOrFail()->id, 'kind' => 'reagent', 'monthly' => 1200000, 'min_tests' => 40, 'starts_on' => now()->format('Y-m-d'), 'ends_on' => now()->addDays(700)->format('Y-m-d'), 'terms' => 'বানানো শর্ত']);
        foreach ([['environment', 'DEMO-ENV-02', 52], ['fire', 'DEMO-FIRE-03', 24], ['trade', 'DEMO-TRADE-04', 200], ['radiation', 'DEMO-RAD-05', 300]] as [$kind, $no, $left]) {
            Licence::create(['kind' => $kind, 'no' => $no, 'address' => 'বানানো সড়ক, নমুনা শহর', 'categories' => [], 'ends_on' => $this->now->addDays($left)->format('Y-m-d')]);
        }
        $org->put('notifiable', [['disease' => 'Dengue', 'test_ids' => [$this->tests['ns1']->id]]]);
    }

    /** Once a month: rent and power, salaries, and what the shelf needs. */
    private function office(Org $org, CarbonImmutable $day, int $ago, bool $first): void
    {
        $this->at($day->setTime(8, 2));
        Tenant::enter($org, $this->people['owner']);
        $books = app(Books::class);
        if ($day->day === 5 || $first) {
            foreach ([['5100', 3500000], ['5120', 900000]] as [$account, $amount]) {
                $books->expense(['uuid' => (string) Str::uuid(), 'account' => $account, 'amount' => $amount, 'method' => 'bank', 'day' => $day->format('Y-m-d'), 'note' => 'বানানো হিসাব']);
            }
        }
        if ($day->day === 1 && ! $first) {
            foreach (StaffJob::with('member')->get() as $job) {
                $books->pay($job->member, $day->subDay()->format('Y-m'), 0, 0, 'bank');
            }
        }
        // On Sunday the drawers are emptied into the bank.
        if ($day->dayOfWeek === 0 && ($cash = Ledger::balance('1000') - 1000000) >= 100000) {
            $books->transfer('cash', 'bank', intdiv($cash, 100000) * 100000, (string) Str::uuid(), 'ব্যাংকে জমা, বানানো');
        }
        foreach (StaffJob::pluck('member_id') as $id) {
            $come = $day->setTime(7, 55)->addMinutes(mt_rand(0, 9) ? mt_rand(0, 14) : 34);
            if ($come->gt($this->now)) {
                continue;
            }
            $away = mt_rand(0, 24) === 0;
            Attendance::create(['member_id' => $id, 'day' => $day->format('Y-m-d'), 'kind' => $away ? 'leave' : 'present', 'in_at' => $away ? null : $come, 'out_at' => $away || $ago === 0 ? null : $day->setTime(17, mt_rand(0, 25))]);
        }
        if ($org->hasLab()) {
            if ($day->dayOfWeek === 0) {
                Waste::create(['day' => $day->format('Y-m-d'), 'kind' => 'infectious', 'grams' => mt_rand(900, 4200), 'taken_by' => 'ডেমো বর্জ্য সেবা', 'manifest' => 'DEMO-'.$day->format('md'), 'member_id' => $this->people['store']->id]);
                Waste::create(['day' => $day->format('Y-m-d'), 'kind' => 'sharp', 'grams' => mt_rand(200, 900), 'taken_by' => 'ডেমো বর্জ্য সেবা', 'manifest' => 'DEMO-'.$day->format('md'), 'member_id' => $this->people['store']->id]);
            }
            foreach (Item::all() as $item) {
                $old = (int) app(StockDesk::class)->lots($item)->filter(fn ($l) => $l->left > 0 && $l->ends !== null && $l->ends < $day->format('Y-m-d'))->sum('left');
                $old > 0 && app(StockDesk::class)->use($item, $old, 'expired', null, 'মেয়াদ শেষ, ফেলা হলো');
            }
            $low = array_filter(app(StockDesk::class)->shelf(), fn ($i) => $i['good'] < ($first ? 1 : ($ago < 12 ? 6 : 25)));
            foreach (array_chunk($low, 5) as $n => $some) {
                $supplier = Supplier::orderBy('id')->skip(mt_rand(0, 1))->first();
                $lines = array_map(fn ($i) => ['item_id' => $i['id'], 'lot' => 'D'.$day->format('ymd').$i['id'], 'expires_on' => $day->addDays($i['kind'] === 'reagent' ? 240 : 900)->format('Y-m-d'), 'qty' => $i['kind'] === 'reagent' ? 100 : 300, 'cost' => ($i['kind'] === 'reagent' ? mt_rand(45, 80) * 100 : mt_rand(6, 9) * 300) * 100], array_values($some));
                $bought = app(StockDesk::class)->buy(['uuid' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'invoice' => 'DM-'.$day->format('ymd').$n, 'day' => $day->format('Y-m-d'), 'paid' => 0, 'method' => 'bank', 'lines' => $lines]);
                $ago > 20 && app(StockDesk::class)->paySupplier($supplier, $bought->total, 'bank');
            }
        }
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
                $known = mt_rand(0, 2) > 0 ? Patient::inRandomOrder(mt_rand())->first() : null;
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
                    // Now and then a control fails and is run again after the machine was cleaned.
                    $ago > 0 && mt_rand(0, 34) === 0 && app(QcDesk::class)->fix(app(QcDesk::class)->run($c->machine, $c->field_id, [$c->id => (string) round((float) $c->mean + 3.4 * (float) $c->sd, 3)]), 'পরিষ্কার করে আবার চালানো হলো (ডেমো)');
                    app(QcDesk::class)->run($c->machine, $c->field_id, [$c->id => (string) round((float) $c->mean + max(-1.8, min(1.8, (float) $z)) * (float) $c->sd, 3)]);
                }
                $count = $ago === 0 ? 18 : mt_rand(3, 6);
                $open = (int) $start->diffInMinutes($end);
                for ($i = 0; $i < $count; $i++) {
                    // The last of today came a moment ago, so every desk has something to do.
                    $at = $ago === 0 && $i >= 11 ? $end->subMinutes(min($open, 5 * (18 - $i))) : $start->addMinutes((int) ($open * ($i + mt_rand(1, 9) / 10) / $count * ($ago === 0 ? 1 : 0.7)));
                    $this->visit($org, $at, $end, $ago === 0, $ago === 0 && in_array($i, [13, 15, 16], true));
                }
                if ($ago > 0) {
                    $this->at($end);
                    Tenant::enter($org, $this->people['reception']);
                    $sums = Payment::where('shift_id', $shift->id)->groupBy('method')->selectRaw('method, sum(amount) as total')->pluck('total', 'method')->map(fn ($v) => (int) $v)->all();
                    app(ShiftDesk::class)->close($shift, ['cash' => ($sums['cash'] ?? 0) + 200000] + $sums, null);
                }
            }
        }
        $this->dayMore($org, $day, $ago, $real);
        $org->hasClinic() && $this->wards($org, $day, $ago, $real);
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
    private function visit(Org $org, CarbonImmutable $time, CarbonImmutable $end, bool $today, bool $picture = false): void
    {
        $sets = $picture ? [['usg-wa'], ['xr-chest'], ['usg-preg'], ['ecg']] : [['cbc'], ['cbc', 'cre'], ['fbs', '2hpp', 'a1c'], ['lip', 'cre', 'fbs'], ['cbc', 'crp', 'ns1'], ['alt', 'ast', 'bil'], ['tsh'], ['cbc', 'esr', 'ure'], ['elec', 'cre'], ['ua', 'cre'], ['usg-wa'], ['xr-chest', 'cbc'], ['ecg'], ['bg', 'cbc']];
        $codes = array_values(array_filter($sets[array_rand($sets)], fn ($c) => isset($this->tests[$c])));
        $this->at($time);
        Tenant::enter($org, $this->people['reception']);
        $known = mt_rand(0, 9) < 2 ? Patient::inRandomOrder(mt_rand())->value('id') : null;
        $who = $known ? ['patient_id' => $known] : ['patient' => $this->somebody()];
        $desk = app(BillDesk::class);
        $bill = $desk->create(Counter::firstOrFail(), $who + ['uuid' => (string) Str::uuid(), 'items' => array_map(fn ($c) => ['type' => 'test', 'id' => $this->tests[$c]->id], $codes), 'urgent' => mt_rand(0, 19) === 0, 'referrer_id' => mt_rand(0, 2) ? null : Referrer::inRandomOrder(mt_rand())->value('id'), 'source' => 'self'] + (mt_rand(0, 6) ? [] : ['discounts' => [['kind' => 'percent', 'value' => '10']], 'discount_reason' => 'পরিচিত রোগী']));
        $part = mt_rand(0, 5) === 0 ? intdiv($bill->net, 20000) * 10000 : $bill->net;
        $part > 0 && $desk->pay($bill, ['uuid' => (string) Str::uuid(), 'method' => ['cash', 'cash', 'cash', 'bkash', 'nagad'][mt_rand(0, 4)], 'amount' => $part]);
        // Only today's work may still be on its way when the clock stops; a day that is over was finished.
        $step = function (int $from, int $to) use (&$time, $end, $today) {
            $time = $time->addMinutes(mt_rand($from, $to));
            $this->at($today ? $time->min($end) : $time);

            return ! $today || $time->lt($end);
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
        if (! $today && mt_rand(0, 59) === 0 && ($bad = $bill->samples()->first())) {
            $samples->reject($bad, array_rand(['clotted' => 1, 'hemolysed' => 1, 'short' => 1]));
            $step(10, 20);
            $samples->take($bill->samples()->where('state', 'waiting')->firstOrFail(), true);
        }
        foreach ($bill->samples()->where('state', 'taken')->get() as $s) {
            $samples->receive($s);
        }
        foreach (Study::with('order.test')->whereHas('order', fn ($q) => $q->where('bill_id', $bill->id))->get() as $study) {
            Tenant::enter($org, $this->people['radiographer']);
            app(ImagingDesk::class)->schedule($study, null, $this->people['radiologist']->id);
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
                if (! $today && mt_rand(0, 249) === 0 && $step(20, 60)) {
                    Tenant::enter($org, $this->people['signer']);
                    app(ReportDesk::class)->correct(Report::findOrFail($report->id), [], 'মন্তব্যে ভুল ছিল (ডেমো)', self::PIN, [], 'Comment corrected, demo only.');
                }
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
