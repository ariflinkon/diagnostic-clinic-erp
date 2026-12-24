<?php

namespace Tests\Feature;

use App\Exceptions\Refused;
use App\Models\Admission;
use App\Models\AdmissionPayment;
use App\Models\Bed;
use App\Models\Charge;
use App\Models\Counter;
use App\Models\Item;
use App\Models\Member;
use App\Models\Package;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Services\Books;
use App\Services\Ledger;
use App\Services\TheatreDesk;
use App\Services\WardDesk;
use App\Support\Sheet;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\WardCase;

/** Wards: F071 to F079. */
class WardTest extends WardCase
{
    use RefreshDatabase;

    public function test_a_stay_from_the_door_to_the_door_and_every_taka_of_it(): void
    {
        $owner = $this->ward();
        $a = $this->admitted(['advance' => 500000]);
        $this->assertSame('busy', $a->bed->state);
        $this->assertSame(-500000, Ledger::balance('2300'));
        $this->assertSame('BED', $this->refused('BED', fn () => $this->admitted())->reason);

        // Two nights in the ward, then a cabin for one.
        $this->travel(2)->days();
        app(WardDesk::class)->midnight();
        app(WardDesk::class)->midnight();
        $this->assertSame(200000, app(WardDesk::class)->sums($a)['charges']);
        $cabin = Bed::where('kind', 'cabin')->firstOrFail();
        $a = app(WardDesk::class)->move($a, $cabin->id);
        $this->assertSame('cleaning', Bed::where('label', 'W1')->value('state'));
        $bill = $this->bill(['cbc'], ['patient_id' => $a->patient_id]);
        $this->travel(1)->days();

        $this->as($this->doctor);
        $this->refused('NOT_SIGNED', function () use ($a, $owner) {
            $this->as($owner);
            Admission::whereKey($a->id)->update(['state' => 'discharge_ordered']);
            try {
                app(WardDesk::class)->settle($a, 'cash', null, null);
            } finally {
                Admission::whereKey($a->id)->update(['state' => 'admitted']);
            }
        });
        $this->as($this->doctor);
        $a = app(WardDesk::class)->discharge($a, self::PAPER, self::PIN);
        $this->as($owner);
        // 2 x 1000 + 3000 + the 400 of the test, out of an advance of 5000: 400 are still to come.
        $this->assertSame(['charges' => 500000, 'paid' => 500000, 'bills' => 40000, 'bills_due' => 40000, 'due' => 40000], app(WardDesk::class)->sums($a));
        $this->refused('DUE', fn () => app(WardDesk::class)->settle($a, 'cash', null, null));
        app(WardDesk::class)->pay($a, ['uuid' => (string) Str::uuid(), 'amount' => 60000, 'method' => 'bkash'], null);
        $a = app(WardDesk::class)->settle($a, 'cash', null, Counter::first());
        $this->assertSame('settled', $a->state);
        $this->assertSame(0, $bill->refresh()->due());
        $this->assertSame(0, Ledger::balance('2300'));
        $this->assertSame(0, Ledger::balance('1100'));
        // 5600 came, 200 went back.
        $this->assertSame(540000, array_sum(array_map(fn ($c) => Ledger::balance($c), Ledger::METHODS)));
        $this->assertTrue(app(Books::class)->sheet(now()->format('Y-m-d'))['balanced']);
        $this->refused('SETTLED', fn () => app(WardDesk::class)->add($a, (string) Str::uuid(), 'Late', 100, 1));
        app(WardDesk::class)->leave($a, []);
        $this->assertSame('cleaning', $cabin->refresh()->state);
    }

    public function test_a_package_covers_what_it_says_and_no_more(): void
    {
        $this->ward();
        $p = Package::create(['name' => 'নমুনা প্যাকেজ', 'price' => 2000000, 'includes' => 'OT', 'excludes' => 'Blood', 'bed_days' => 1, 'drugs' => true, 'operation' => true, 'active' => true]);
        $a = $this->admitted(['package_id' => $p->id]);
        $this->travel(2)->days();
        app(WardDesk::class)->midnight();
        $this->assertSame([[0, true], [100000, false]], Charge::where('kind', 'bed')->orderBy('day')->get()->map(fn ($c) => [$c->amount, $c->in_package])->all());
        $this->assertSame(2100000, app(WardDesk::class)->sums($a)['charges']);
        $this->web(Member::firstOrFail())->get('/api/ward/packages/'.$p->id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_somebody_who_leaves_on_the_same_day_pays_one_night(): void
    {
        $owner = $this->ward();
        $a = $this->admitted(['advance' => 100000]);
        $this->as($this->doctor);
        app(WardDesk::class)->discharge($a, self::PAPER, self::PIN);
        $this->as($owner);
        app(WardDesk::class)->settle($a, 'cash', null, null);
        $this->assertSame(100000, (int) Charge::sum('amount'));
        $this->assertSame(0, Ledger::balance('1100'));
    }

    public function test_a_nurse_gives_only_what_a_doctor_wrote_and_once(): void
    {
        $this->ward();
        $a = $this->admitted();
        $drug = $this->drug('Demo tablet', false, 5000);
        $this->as($this->nurse);
        $this->refused('FORBIDDEN', fn () => app(WardDesk::class)->order($a, ['kind' => 'drug', 'text' => 'x']));
        $this->as($this->doctor);
        $o = app(WardDesk::class)->order($a, ['kind' => 'drug', 'text' => 'Demo tablet', 'times' => ['08:00', '20:00'], 'item_id' => $drug->id]);
        $this->as($this->nurse);
        $this->refused('SLOT', fn () => app(WardDesk::class)->give($o, ['slot' => '09:00', 'given' => true]));
        app(WardDesk::class)->give($o, ['slot' => '08:00', 'given' => true]);
        $this->refused('TWICE', fn () => app(WardDesk::class)->give($o, ['slot' => '08:00', 'given' => true]));
        $this->refused('WHY', fn () => app(WardDesk::class)->give($o, ['slot' => '20:00', 'given' => false]));
        $this->assertSame(9, (int) StockMove::where('item_id', $drug->id)->sum('qty'));
        $this->assertSame(5000, (int) Charge::where('kind', 'drug')->sum('amount'));
        $this->as($this->doctor);
        app(WardDesk::class)->stop($o);
        $this->as($this->nurse);
        $this->refused('STOPPED', fn () => app(WardDesk::class)->give($o, ['slot' => '20:00', 'given' => true]));
    }

    public function test_a_controlled_medicine_has_a_witness_and_its_own_book_and_an_old_lot_is_never_given(): void
    {
        $owner = $this->ward();
        $a = $this->admitted();
        $drug = $this->drug('Demo controlled', true, 0);
        $old = $this->drug('Demo old', false, 0, now()->addDay()->format('Y-m-d'));
        $this->as($this->doctor);
        $o = app(WardDesk::class)->order($a, ['kind' => 'drug', 'text' => 'Demo controlled', 'item_id' => $drug->id]);
        $x = app(WardDesk::class)->order($a, ['kind' => 'drug', 'text' => 'Demo old', 'item_id' => $old->id]);
        $this->as($this->nurse);
        $this->refused('WITNESS', fn () => app(WardDesk::class)->give($o, ['given' => true, 'witness_id' => $this->nurse->id]));
        app(WardDesk::class)->give($o, ['given' => true, 'witness_id' => $this->doctor->id]);
        $this->travel(2)->days();
        $before = StockMove::count();
        try {
            app(WardDesk::class)->give($x, ['given' => true]);
            $this->fail('An expired lot was given.');
        } catch (Refused) {
            $this->assertSame($before, StockMove::count());
        }
        $this->as($owner);
        $book = $this->web($owner)->getJson('/api/ward/controlled')->assertOk()->json('items.0');
        $this->assertSame(9, $book['left']);
        $this->assertSame($this->doctor->name, $book['lines'][1]['witness']);
        $this->assertStringContainsString($a->no, $book['lines'][1]['for']);
        $this->web($owner)->get('/api/ward/medicines.xlsx')->assertOk();
    }

    public function test_no_time_for_an_operation_without_a_registered_team_and_no_start_without_the_list(): void
    {
        $owner = $this->ward();
        $a = $this->admitted();
        $b = $this->registered('b');
        $c = $this->registered('c');
        $none = $this->member(['doctor']);
        $plan = ['name' => 'Demo operation', 'starts_at' => now()->addHour()->toIso8601String(), 'minutes' => 60, 'surgeon_id' => $this->doctor->id, 'assistant_id' => $b->id, 'anaesthetist_id' => $c->id, 'charge' => 1000000, 'surgeon_fee' => 400000];
        $desk = app(TheatreDesk::class);
        $this->refused('BMDC', fn () => $desk->plan($a, ['assistant_id' => $none->id] + $plan));
        $this->refused('TEAM', fn () => $desk->plan($a, ['assistant_id' => $this->doctor->id] + $plan));
        $o = $desk->plan($a, $plan);
        $this->refused('BUSY', fn () => $desk->plan($a, ['starts_at' => now()->addMinutes(90)->toIso8601String()] + $plan));
        $this->refused('LIST', fn () => $desk->start($o, ['who']));
        $this->refused('CONSENT', fn () => $desk->start($o, array_keys(TheatreDesk::BEFORE)));
        app(WardDesk::class)->consent($a, 'operation');
        app(WardDesk::class)->consent($a, 'anaesthesia');
        $desk->start($o, array_keys(TheatreDesk::BEFORE));
        $this->as($this->doctor);
        $this->refused('OPERATION', fn () => app(WardDesk::class)->discharge($a, self::PAPER, self::PIN));
        $this->as($owner);
        $gauze = $this->drug('Demo gauze', false, 1000, null, 'supply');
        $desk->finish($o, array_keys(TheatreDesk::AFTER), [['item_id' => $gauze->id, 'qty' => 2]], 'Went as planned');
        $this->assertSame(1002000, app(WardDesk::class)->sums($a)['charges']);
        $this->assertSame(-400000, Ledger::balance('2100', party: ['members', $this->doctor->id]));
    }

    public function test_a_mother_and_her_baby_leave_together_by_the_code(): void
    {
        $owner = $this->ward();
        $a = $this->admitted(['advance' => 100000]);
        $birth = app(TheatreDesk::class)->born($a, ['born_at' => now()->toIso8601String(), 'grams' => 2900, 'way' => 'normal', 'sex' => 'female', 'father' => 'নমুনা বাবা']);
        $this->assertSame(6, strlen($birth->pair_code));
        $this->as($this->doctor);
        app(WardDesk::class)->discharge($a, self::PAPER, self::PIN);
        $this->as($owner);
        app(WardDesk::class)->settle($a, 'cash', null, null);
        $this->refused('PAIR', fn () => app(WardDesk::class)->leave($a, []));
        $this->refused('PAIR', fn () => app(WardDesk::class)->leave($a, ['AAAAAA']));
        app(WardDesk::class)->leave($a, [strtolower($birth->pair_code)]);
        $this->assertSame('discharged', $a->refresh()->state);
        $this->web($owner)->get("/api/ward/admissions/$a->id/paper/birth")->assertOk();
        $this->web($owner)->get("/api/ward/admissions/$a->id/paper/wrist")->assertOk();
    }

    public function test_nobody_leaves_without_the_signature_of_a_registered_doctor(): void
    {
        $owner = $this->ward();
        $a = $this->admitted();
        $this->web($owner)->getJson("/api/ward/admissions/$a->id/paper/discharge")->assertStatus(422)->assertJsonPath('reason', 'NOT_SIGNED');
        $this->as($this->member(['doctor']));
        $this->refused('DOCTOR', fn () => app(WardDesk::class)->discharge($a, self::PAPER, self::PIN));
        $this->as($this->doctor);
        $this->web($this->doctor)->postJson("/api/ward/admissions/$a->id/discharge", ['pin' => '000001'] + self::PAPER)->assertStatus(422);
        $this->web($this->doctor)->postJson("/api/ward/admissions/$a->id/discharge", ['pin' => self::PIN] + self::PAPER)->assertOk()->assertJsonPath('state', 'discharge_ordered');
        $this->web($this->doctor)->get("/api/ward/admissions/$a->id/paper/discharge")->assertOk();
    }

    public function test_each_reads_only_the_part_that_is_theirs(): void
    {
        $owner = $this->ward();
        $a = $this->admitted(['advance' => 100000]);
        $front = $this->member(['reception']);
        $other = $this->registered('other');
        $this->web($front)->getJson("/api/ward/admissions/$a->id")->assertOk()->assertJsonPath('care', null)->assertJsonPath('money.sums.paid', 100000);
        $this->web($this->nurse)->getJson("/api/ward/admissions/$a->id")->assertOk()->assertJsonPath('money', null)->assertJsonPath('care.reason', 'Demo reason');
        $this->web($other)->getJson("/api/ward/admissions/$a->id")->assertStatus(403);
        $this->web($other)->postJson("/api/ward/admissions/$a->id/discharge", ['pin' => self::PIN] + self::PAPER)->assertStatus(403);
        $this->web($this->nurse)->postJson("/api/ward/admissions/$a->id/pay", ['uuid' => (string) Str::uuid(), 'amount' => 100, 'method' => 'cash'])->assertStatus(403);
        $this->web($front)->postJson("/api/ward/admissions/$a->id/pay", ['uuid' => (string) Str::uuid(), 'amount' => -100, 'method' => 'cash'])->assertStatus(403);
        $this->web($front)->get("/api/ward/admissions/$a->id/paper/bill")->assertOk();
        $this->web($front)->getJson("/api/ward/admissions/$a->id/paper/consent?kind=admission")->assertJsonPath('reason', 'NO_TEXT');
        Tenant::org()->update(['settings' => ['consent_text' => ['admission' => 'নমুনা লেখা']] + (Tenant::org()->settings ?? [])]);
        $this->web($front)->get("/api/ward/admissions/$a->id/paper/consent?kind=admission")->assertOk();
        $this->web($front)->getJson('/api/ward')->assertOk()->assertJsonPath('beds.0.in.no', $a->no);

        // Another clinic never meets this patient.
        Tenant::leave();
        $this->org('both', 'অন্য ক্লিনিক');
        $stranger = Member::firstOrFail();
        $this->web($stranger)->getJson("/api/ward/admissions/$a->id")->assertStatus(404);
        $this->web($stranger)->postJson("/api/ward/admissions/$a->id/charge", ['uuid' => (string) Str::uuid(), 'name' => 'xx', 'amount' => 100])->assertStatus(404);
        $this->web($stranger)->getJson('/api/ward')->assertJsonCount(0, 'beds');
    }

    public function test_admission_over_the_web_happens_once_and_a_wrong_line_is_taken_back(): void
    {
        $owner = $this->ward();
        $body = ['uuid' => (string) Str::uuid(), 'patient' => ['name' => 'নমুনা রোগী', 'age' => '40', 'sex' => 'female', 'phone' => '01712345679'], 'doctor_id' => $this->doctor->id, 'bed_id' => Bed::first()->id, 'guardian' => 'নমুনা স্বজন', 'consents' => ['admission'], 'advance' => 50000, 'method' => 'cash'];
        $this->web($owner)->postJson('/api/ward/admissions', ['consents' => []] + $body)->assertJsonPath('reason', 'CONSENT');
        $id = $this->web($owner)->postJson('/api/ward/admissions', $body)->assertCreated()->json('id');
        $this->web($owner)->postJson('/api/ward/admissions', $body)->assertCreated()->assertJsonPath('id', $id);
        $this->assertSame(1, AdmissionPayment::count());
        $line = ['uuid' => (string) Str::uuid(), 'name' => 'Oxygen', 'amount' => 30000];
        $this->web($owner)->postJson("/api/ward/admissions/$id/charge", $line)->assertOk();
        $c = $this->web($owner)->postJson("/api/ward/admissions/$id/charge", $line)->assertOk()->assertJsonPath('money.sums.charges', 30000)->json('money.charges.0.id');
        $this->web($owner)->postJson("/api/ward/charges/$c/undo", ['why' => 'wrong patient'])->assertOk()->assertJsonPath('money.sums.charges', 0);
        $this->web($owner)->postJson("/api/ward/charges/$c/undo", ['why' => 'wrong patient'])->assertStatus(409);
        $this->assertSame(0, Ledger::balance('4030'));
        $this->assertSame(50000, app(Books::class)->today(now()->format('Y-m-d'))['sum']);
    }

    public function test_a_delivery_file_comes_in_whole_or_not_at_all(): void
    {
        $owner = $this->ward();
        $s = Supplier::create(['name' => 'Demo pharmacy']);
        $file = fn (array $rows) => UploadedFile::fake()->createWithContent('in.xlsx', Sheet::write(['in' => [['name', 'lot', 'expires_on', 'qty', 'cost'], ...$rows]]));
        $send = fn (array $rows) => $this->web($owner)->post('/api/ward/medicines', ['uuid' => (string) Str::uuid(), 'supplier_id' => $s->id, 'file' => $file($rows)], ['Accept' => 'application/json']);
        $send([['Demo A', 'L1', '2030-01-31', '20', '100.50'], ['Demo B', '', '', '5', '10']])->assertStatus(422);
        $this->assertSame(0, Item::where('name', 'Demo A')->count());
        $send([['Demo A', 'L1', '2030-01-31', '20', '100.50'], ['demo a', 'L2', '', '5', '10']])->assertCreated()->assertJson(['lines' => 2, 'new' => 1]);
        $this->assertSame(25, (int) StockMove::sum('qty'));
        $this->assertSame(11050, Ledger::balance('1200'));
    }
}
