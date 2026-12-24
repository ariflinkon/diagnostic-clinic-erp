<?php

namespace Tests\Feature;

use App\Models\Bed;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Contract;
use App\Models\Control;
use App\Models\Corporate;
use App\Models\Counter;
use App\Models\Expense;
use App\Models\Item;
use App\Models\Lot;
use App\Models\Machine;
use App\Models\Member;
use App\Models\Org;
use App\Models\Report;
use App\Models\Sample;
use App\Models\Study;
use App\Models\Supplier;
use App\Models\Visit;
use App\Services\Ledger;
use App\Services\Pins;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A day of work at each desk, over HTTP, with the buttons a person presses. */
class WorkTest extends TestCase
{
    use RefreshDatabase;

    private Org $org;

    private Member $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->setTime(11, 0));
        $this->org = $this->org();
        $this->owner = Tenant::member();
        Pins::set($this->owner, self::PIN);
    }

    private function id(): string
    {
        return (string) Str::uuid();
    }

    /** @param array<string, mixed> $data */
    private function thing(string $name, array $data): int
    {
        return $this->at($this->owner)->postJson("/api/things/$name", $data)->assertCreated()->json('id');
    }

    public function test_a_shift_is_counted_first_and_a_difference_needs_a_reason(): void
    {
        $reception = $this->member(['reception']);
        $at = $this->at($reception);
        $id = $at->postJson('/api/shift', ['float' => 50000])->assertCreated()->json('id');
        $at->postJson('/api/shift', ['float' => 1])->assertStatus(409)->assertJson(['reason' => 'OPEN']);
        $bill = $this->bill(['cbc'], ['payments' => [['uuid' => $this->id(), 'method' => 'cash', 'amount' => 30000]]]);
        $at->postJson("/api/bills/{$bill->id}/pay", ['uuid' => $this->id(), 'method' => 'bkash', 'amount' => 10000, 'ref' => 'TX1'])->assertOk()->assertJson(['due' => 0, 'state' => 'paid']);
        $at->postJson("/api/bills/{$bill->id}/pay", ['uuid' => $this->id(), 'method' => 'cash', 'amount' => 100])->assertStatus(422);
        $at->getJson('/api/shift')->assertJson(['open' => ['id' => $id, 'float' => 50000]]);
        $at->postJson("/api/shift/$id/close", ['counted' => ['cash' => 79000, 'bkash' => 10000]])->assertStatus(422)->assertJson(['reason' => 'DIFFERENCE', 'difference' => ['cash' => -1000]]);
        $at->postJson("/api/shift/$id/close", ['counted' => ['cash' => 79000, 'bkash' => 10000], 'reason' => 'ভাংতি কম দেওয়া হয়েছে'])->assertOk()->assertJson(['difference' => ['cash' => -1000, 'bkash' => 0]]);
        $this->assertSame(29000, Ledger::balance('1000'));
        $this->assertSame(1000, Ledger::balance('5900'));
        $at->postJson("/api/shift/$id/close", ['counted' => ['cash' => 0]])->assertStatus(409);
    }

    public function test_the_urgent_and_the_old_are_called_first(): void
    {
        $at = $this->at($this->member(['reception']));
        $this->assertSame([1, 2, 3], [$at->postJson('/api/queue/desk')->json('no'), $at->postJson('/api/queue/desk', ['priority' => 1])->json('no'), $at->postJson('/api/queue/desk')->json('no')]);
        $this->assertSame([2, 1, 3, null], array_map(fn () => $at->postJson('/api/queue/desk/next')->assertOk()->json('no'), range(1, 4)));
        $at->postJson('/api/queue/nowhere')->assertStatus(422);
        $this->bill(['cbc'], ['patient' => ['name' => 'আবদুল করিম', 'phone' => '01711111111', 'age' => '70', 'sex' => 'male', 'new_for_sure' => true]]);
        $this->assertSame(['desk', 'sample'], array_column($at->getJson('/api/queue')->json(), 'key'));
    }

    public function test_a_cancelled_test_waits_for_the_owner_and_the_money_goes_back_once(): void
    {
        $this->at($this->member(['reception']))->postJson('/api/bills', ['uuid' => $this->id(), 'patient' => ['name' => 'রহিমা বেগম', 'phone' => '01712345678', 'age' => '34', 'sex' => 'female', 'new_for_sure' => true], 'items' => [['type' => 'test', 'id' => $this->oneTest('cbc')->id], ['type' => 'test', 'id' => $this->oneTest('cre')->id]],
            'payments' => [['uuid' => $this->id(), 'method' => 'cash', 'amount' => 75000]]])->assertCreated();
        $bill = Bill::sole();
        $this->receive($bill);
        $line = $bill->lines()->where('price', 35000)->sole()->id;
        $at = $this->at($this->member(['reception'], ['name' => 'Second']));
        $at->postJson("/api/bills/{$bill->id}/cancel", ['lines' => [$line], 'reason' => 'রোগী করাতে চান না'])->assertOk()->assertJson(['asked' => true, 'bill' => ['net' => 75000]]);
        $at->getJson('/api/asks')->assertForbidden();
        $at = $this->at($this->owner);
        $ask = $at->getJson('/api/asks')->assertOk()->assertJsonCount(1)->json(0);
        $this->assertSame([35000, true], [$ask['amount'], $ask['after_sample']]);
        $at->postJson("/api/asks/{$ask['id']}", ['yes' => true])->assertOk();
        $uuid = $this->id();
        $at->postJson("/api/bills/{$bill->id}/refund", ['uuid' => $uuid, 'method' => 'cash'])->assertOk()->assertJson(['net' => 40000, 'paid' => 40000, 'back' => 0]);
        $at->postJson("/api/bills/{$bill->id}/refund", ['uuid' => $uuid, 'method' => 'cash']);
        $this->assertSame(40000, Ledger::balance('1000'));
    }

    public function test_people_are_found_joined_and_have_cards(): void
    {
        $at = $this->at($this->member(['reception']));
        $one = $at->postJson('/api/patients', ['name' => 'সালমা আক্তার', 'phone' => '০১৭১২৩৪৫৬৭৯', 'age' => '৩০', 'sex' => 'female', 'new_for_sure' => true])->assertCreated()->json();
        $two = $at->postJson('/api/patients', ['name' => 'সালমা আকতার', 'phone' => '01712345679', 'age' => '30', 'sex' => 'female', 'new_for_sure' => true])->json();
        foreach (['01712345679', '5679', 'সালমা', '01712'] as $q) {
            $at->getJson('/api/patients?q='.urlencode($q))->assertOk()->assertJsonCount(2);
        }
        $at->getJson('/api/patients?q='.$one['code'])->assertJsonCount(1)->assertJsonPath('0.id', $one['id']);
        $at->postJson("/api/patients/{$one['id']}", ['name' => 'সালমা আক্তার', 'phone' => '01712345679', 'allergies' => 'Penicillin'])->assertOk()->assertJson(['allergies' => 'Penicillin']);
        $bill = $this->bill(['cbc'], ['patient_id' => $two['id']]);
        $at->postJson('/api/patients/merge', ['keep' => $one['id'], 'away' => $two['id']])->assertOk();
        $this->assertSame($one['id'], $bill->refresh()->patient_id);
        // Typing the code of a patient where a bill is looked for finds the bills of that patient.
        $at->getJson('/api/find?q='.$one['code'])->assertOk()->assertJsonPath('0.no', $bill->no);

        $this->thing('cards', ['kind' => 'family', 'name' => 'সালমা', 'phone' => '01712345679', 'percent' => '১৫', 'until' => now()->addYear()->format('Y-m-d')]);
        $code = $this->getJson('/api/things/cards')->json('rows.0.code');
        $at = $this->at($this->member(['reception']));
        $at->getJson("/api/cards/$code")->assertOk()->assertJson(['percent' => '15']);
        $at->getJson('/api/cards/NONE')->assertNotFound();
        $at->postJson('/api/bills', ['uuid' => $this->id(), 'patient_id' => $one['id'], 'items' => [['type' => 'test', 'id' => $this->oneTest('cbc')->id]], 'card' => $code])->assertCreated()->assertJson(['net' => 34000]);
    }

    public function test_the_laboratory_repeats_sends_out_stores_and_throws_away(): void
    {
        $tech = $this->member(['technologist']);
        $bill = $this->bill(['cre', 'tp', 'esr']);
        $at = $this->at($tech);
        $at->getJson('/api/rack')->assertOk()->assertJsonPath('0.here', false);
        foreach (Sample::all() as $s) {
            $at->postJson("/api/samples/{$s->barcode}/take", ['identity' => false])->assertStatus(422);
            $at->postJson("/api/samples/{$s->barcode}/take", ['identity' => true])->assertOk();
            $at->postJson("/api/samples/{$s->barcode}/receive")->assertOk()->assertJson(['state' => 'received']);
        }
        $cre = $this->order($bill, 'cre');
        $at->postJson("/api/orders/{$cre->id}/results", ['values' => ['CREA' => '1.1']])->assertOk()->assertJson(['state' => 'entered']);
        $at->postJson("/api/orders/{$cre->id}/repeat", ['reason' => 'সন্দেহ হয়েছে'])->assertOk()->assertJson(['state' => 'repeat', 'run' => 2]);
        $again = $at->postJson("/api/orders/{$cre->id}/results", ['values' => ['CREA' => '১.২']])->assertOk();
        $this->assertContains('1.1', array_column($again->json('runs'), 'value'));
        $at->postJson("/api/orders/{$cre->id}/verify")->assertOk()->assertJson(['state' => 'verified']);

        $tp = $this->order($bill, 'tp');
        $lab = $this->thing('outside_labs', ['name' => 'Demo Lab', 'rates' => [$tp->test_id => ['cost' => 20000, 'hours' => 48]], 'active' => true]);
        $at = $this->at($tech);
        $at->getJson('/api/outside')->assertJsonCount(1);
        $at->postJson('/api/orders/'.$this->order($bill, 'esr')->id.'/outside', ['lab' => $lab])->assertStatus(422)->assertJson(['reason' => 'NO_RATE']);
        $at->postJson("/api/orders/{$tp->id}/outside", ['lab' => $lab])->assertOk();
        $this->assertSame(-20000, Ledger::balance('2400', party: ['outside_labs', $lab]));
        $at->post("/api/orders/{$tp->id}/paper", ['file' => UploadedFile::fake()->image('their.jpg', 300, 400)])->assertOk()->assertJsonCount(1, 'papers');
        $this->get('/api/papers/'.$at->getJson("/api/orders/{$tp->id}/special")->json('papers.0.id'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->at($this->member(['store']))->get('/api/papers/1')->assertForbidden();
        $this->at($this->owner)->postJson("/api/money/settle/outside_labs/$lab", ['method' => 'bank', 'uuid' => $this->id(), 'amount' => 30000])->assertStatus(422);
        $this->postJson("/api/money/settle/outside_labs/$lab", ['method' => 'bank', 'uuid' => $this->id()])->assertOk();
        $this->assertSame(0, Ledger::balance('2400'));

        $at = $this->at($tech);
        $code = $cre->sample->barcode;
        $at->postJson("/api/samples/$code/store", ['shelf' => 'Fridge 1, 2nd', 'days' => 7])->assertOk()->assertJson(['state' => 'stored']);
        $at->getJson('/api/stored')->assertJsonCount(1)->assertJsonPath('0.shelf', 'Fridge 1, 2nd')->assertJsonPath('0.keep_until', now()->addDays(7)->format('Y-m-d'));
        $at->postJson("/api/samples/$code/discard")->assertOk();
        $at->getJson('/api/stored')->assertJsonCount(0);
    }

    public function test_controls_calibration_and_a_dangerous_call(): void
    {
        $signer = $this->signer();
        $machine = $this->thing('machines', ['name' => 'Analyser', 'dept' => 'biochemistry', 'test_ids' => [$this->oneTest('cre')->id]]);
        $field = $this->field('CREA', 'cre')->id;
        $at = $this->at($signer);
        $at->postJson('/api/things/controls', ['machine_id' => $machine, 'field_id' => $field, 'level' => 'L1', 'lot' => 'A1', 'mean' => '100', 'sd' => '2', 'source' => 'Paper of the lot', 'active' => true])->assertCreated();
        $control = Control::sole()->id;
        $at = $this->at($tech = $this->member(['technologist']));
        $at->postJson("/api/machines/$machine/controls", ['field_id' => $field, 'values' => [$control => '১০০.৫']])->assertOk()->assertJson(['verdict' => 'ok']);
        $bad = $at->postJson("/api/machines/$machine/controls", ['field_id' => $field, 'values' => [$control => '107']])->assertOk()->assertJson(['verdict' => 'rejected', 'rule' => '1-3s'])->json('id');
        $at->getJson("/api/machines/$machine/controls")->assertJsonPath('0.blocked', true)->assertJsonCount(2, '0.runs');
        $at->postJson("/api/control-runs/$bad/fix", ['note' => 'ok'])->assertStatus(422);
        $at->postJson("/api/control-runs/$bad/fix", ['note' => 'নতুন কন্ট্রোল খোলা হয়েছে'])->assertOk();

        $at = $this->at($this->owner);
        $at->postJson("/api/machines/$machine/notes", ['kind' => 'calibration', 'note' => 'বার্ষিক', 'next_on' => now()->subDay()->format('Y-m-d')])->assertOk();
        $at->postJson("/api/machines/$machine/notes", ['kind' => 'down', 'note' => 'পাম্প নষ্ট'])->assertOk();
        $this->at($tech)->getJson('/api/machines')->assertJsonPath('0.overdue', true)->assertJsonPath('0.down_since', fn ($v) => $v !== null);
        $this->at($this->owner)->getJson("/api/machines/$machine/notes")->assertJsonCount(2);

        $this->range('CREA', 'cre', ['low' => '0.6', 'high' => '1.2', 'crit_high' => '5']);
        $bill = $this->bill(['cre']);
        $this->receive($bill);
        $this->verified($bill, 'cre', ['CREA' => '7.4']);
        $at = $this->at($tech);
        $c = $at->getJson('/api/criticals')->assertJsonCount(1)->assertJsonPath('0.value', '7.4')->json('0.id');
        $at->postJson("/api/criticals/$c/call", ['to' => 'Dr. Demo', 'phone' => '01000000001', 'reached' => false, 'read_back' => false])->assertOk()->assertJson(['state' => 'unreached']);
        $at->postJson("/api/criticals/$c/call", ['to' => 'Dr. Demo', 'phone' => '01000000001', 'reached' => true, 'read_back' => true])->assertJson(['state' => 'told']);
        $at->getJson('/api/criticals')->assertJsonCount(2, '0.calls');
    }

    public function test_the_signer_reviews_corrects_and_takes_back(): void
    {
        $signer = $this->signer();
        $this->org->put('sign', 'electronic');
        $bill = $this->bill(['cre']);
        $this->receive($bill);
        $order = $this->verified($bill, 'cre', ['CREA' => '1.0']);
        $at = $this->at($signer);
        $this->assertStringContainsString($bill->no, $at->getJson('/api/sign')->assertOk()->getContent());
        $at->getJson("/api/sign/{$order->id}")->assertOk();
        $this->assertStringContainsString('Creatinine', $at->get("/api/sign/{$order->id}/paper")->assertOk()->getContent());
        $at->postJson("/api/sign/{$order->id}", ['pin' => '000000'])->assertStatus(422);
        $at->postJson("/api/sign/{$order->id}", ['pin' => self::PIN])->assertCreated();
        $report = Report::sole();
        $this->get('/api/reports/print?ids='.$report->id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $at->postJson("/api/reports/{$report->id}/correct", ['values' => ['CREA' => '1.4'], 'reason' => 'লেখায় ভুল ছিল', 'pin' => self::PIN])->assertCreated();
        $this->assertSame([1, 2], Report::orderBy('version')->pluck('version')->all());
        $desk = $this->at($this->member(['reception']));
        $this->assertStringContainsString($bill->no, $desk->getJson('/api/ready')->assertOk()->getContent());
        $desk->getJson("/api/delivery/{$bill->id}")->assertOk();
        $at = $this->at($signer);
        $at->postJson('/api/reports/'.Report::where('version', 2)->sole()->id.'/withdraw', ['reason' => 'ভুল রোগীর নমুনা', 'pin' => self::PIN])->assertOk();
        $this->assertSame('withdrawn', Report::where('version', 2)->sole()->state);
    }

    public function test_the_desk_of_a_doctor(): void
    {
        $m = $this->member(['doctor'], ['bmdc_no' => 'TEST-9', 'bmdc_until' => now()->addYear()->format('Y-m-d')]);
        $doctor = $this->thing('doctors', ['member_id' => $m->id, 'fee_new' => 80000, 'fee_old' => 40000, 'fee_report' => 0, 'old_days' => 30, 'centre_percent' => '25', 'tax_percent' => '0', 'minutes' => 10, 'daily_limit' => 20, 'online' => true, 'active' => true,
            'hours' => collect(range(1, 7))->map(fn ($d) => ['day' => $d, 'from' => '09:00', 'to' => '21:00'])->all()]);
        $desk = $this->at($this->member(['reception']));
        $day = now()->format('Y-m-d');
        $s = $desk->postJson('/api/serials', ['uuid' => $this->id(), 'doctor_id' => $doctor, 'day' => $day, 'patient' => ['name' => 'রহিমা বেগম', 'phone' => '01712345678', 'age' => '34', 'sex' => 'female', 'new_for_sure' => true]])->assertCreated()->assertJson(['no' => 1, 'fee' => 80000])->json('id');
        $desk->postJson("/api/doctors/$doctor/late", ['minutes' => 30])->assertOk()->assertJsonCount(1, 'tell');
        $desk->getJson("/api/serials?day=$day")->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('doctors.0.late', 30);
        $desk->postJson("/api/serials/$s/step", ['to' => 'arrived'])->assertOk()->assertJson(['state' => 'arrived']);

        $at = $this->at($m);
        $at->postJson('/api/doctor', ['medicines' => [['name' => 'Demo 500', 'generic' => 'demo', 'when' => '১+০+১']], 'templates' => [['name' => 'জ্বর', 'advice' => 'বিশ্রাম']], 'pad' => ['mode' => 'pad', 'size' => 'A5', 'top' => 50]])->assertOk();
        $at->getJson('/api/doctor')->assertOk()->assertJsonPath('own.medicines.0.name', 'Demo 500')->assertJsonPath('own.pad.top', 50);
        $this->assertNull($at->getJson('/api/test-names')->assertOk()->json('items.0.price'));
        $visit = $at->postJson("/api/visits/open/$s")->assertOk()->json('id');
        $at->postJson("/api/visits/$visit", ['complaints' => 'জ্বর', 'vitals' => ['bp' => '120/80'], 'medicines' => [['name' => 'Demo 500', 'generic' => 'demo']], 'test_ids' => [$this->oneTest('cbc')->id], 'follow_up' => now()->addDay()->format('Y-m-d'), 'finish' => true])->assertOk()->assertJson(['finished' => true]);
        $this->assertStringStartsWith('%PDF', $at->get("/api/visits/$visit/paper")->assertOk()->getContent());

        // The test goes to reception by itself, and so does the reminder.
        $desk = $this->at($this->member(['reception']));
        $todo = $desk->getJson('/api/doctor-todo')->assertOk()->assertJsonCount(1, 'tests')->assertJsonCount(1, 'follow')->json();
        $bill = $desk->postJson('/api/bills', ['uuid' => $this->id(), 'patient_id' => $todo['tests'][0]['patient']['id'], 'visit_id' => $visit, 'items' => [['type' => 'test', 'id' => $todo['tests'][0]['items'][0]['id']]]])->assertCreated()->json('id');
        $desk->postJson("/api/follow/$visit")->assertOk();
        $desk->getJson('/api/doctor-todo')->assertJsonCount(0, 'tests')->assertJsonCount(0, 'follow');
        $this->assertSame($bill, Visit::sole()->bill_id);

        $desk->postJson("/api/doctors/$doctor/late", ['away' => now()->addDays(2)->format('Y-m-d')])->assertOk();
        $desk->postJson('/api/serials', ['uuid' => $this->id(), 'doctor_id' => $doctor, 'day' => now()->addDays(2)->format('Y-m-d'), 'patient_id' => $todo['tests'][0]['patient']['id']])->assertStatus(409);
        $this->at($m)->getJson('/api/earnings')->assertOk();
    }

    public function test_a_room_of_pictures(): void
    {
        $signer = $this->signer();
        $far = $this->member(['radiologist'], ['qualified' => true, 'degrees' => 'MD (demo)', 'bmdc_no' => 'TEST-3', 'bmdc_until' => now()->addYear()->format('Y-m-d')]);
        $bill = $this->bill(['usg-wa']);
        $study = Study::sole();
        $at = $this->at($this->member(['radiographer']));
        $at->getJson('/api/imaging')->assertOk()->assertJsonCount(1, 'rows');
        $at->postJson("/api/imaging/{$study->id}/schedule", ['at' => now()->addHour()->toIso8601String(), 'reader' => $far->id])->assertOk();
        $this->assertSame('12:00', $study->refresh()->scheduled_at->format('H:i'));
        $at->postJson("/api/imaging/{$study->id}/take", ['films' => [['size' => '8x10', 'count' => 1, 'spoiled' => 1]], 'dose' => ''])->assertOk()->assertJson(['state' => 'received']);
        $at->post("/api/imaging/{$study->id}/pictures", ['file' => UploadedFile::fake()->image('a.png', 200, 200)])->assertOk()->assertJson(['pictures' => [0]]);
        $at->post("/api/imaging/{$study->id}/pictures", ['file' => UploadedFile::fake()->image('b.png', 200, 200)])->assertJson(['pictures' => [0, 1]]);
        $at->postJson("/api/imaging/{$study->id}/pictures/1/drop")->assertOk()->assertJson(['pictures' => [0]]);
        $at = $this->at($far);
        $this->get("/api/imaging/{$study->id}/pictures/0")->assertOk()->assertHeader('Content-Type', 'image/png');
        $at->postJson("/api/imaging/{$study->id}", ['sections' => [['title' => 'Liver', 'text' => 'গর্ভের শিশু ছেলে']]])->assertOk()->assertJsonPath('words.0', fn ($w) => filled($w));
        $at->postJson("/api/imaging/{$study->id}", ['sections' => [['title' => 'Liver', 'text' => 'Normal in size'], ['title' => 'Impression', 'text' => 'Normal study']]])->assertOk()->assertJson(['words' => [], 'state' => 'entered']);
        $at->getJson('/api/earnings')->assertOk()->assertJson(['open' => 0]);
        $this->assertSame($bill->id, $study->order->bill_id);
    }

    public function test_the_store_buys_pays_and_knows_how_long_it_lasts(): void
    {
        $store = $this->member(['store']);
        $at = $this->at($store);
        $item = $at->postJson('/api/things/items', ['name' => 'Creatinine reagent', 'kind' => 'reagent', 'unit' => 'test', 'lead_days' => 10, 'open_days' => 30])->assertCreated()->json('id');
        $one = $at->postJson('/api/things/suppliers', ['name' => 'Supplier A', 'active' => true])->json('id');
        $two = $at->postJson('/api/things/suppliers', ['name' => 'Supplier B', 'active' => true])->json('id');
        $buy = fn ($from, $lot, $cost, $paid = 0) => $at->postJson('/api/stock/purchases', ['uuid' => $this->id(), 'supplier_id' => $from, 'invoice' => 'INV-'.$lot, 'day' => now()->format('Y-m-d'), 'paid' => $paid, 'method' => 'bank', 'lines' => [['item_id' => $item, 'lot' => $lot, 'expires_on' => now()->addYear()->format('Y-m-d'), 'qty' => 100, 'cost' => $cost]]])->assertOk();
        $buy($one, 'L1', 500000, 200000);
        $buy($two, 'L2', 450000);
        $this->assertSame(['Supplier B', 'Supplier A'], array_column($at->getJson('/api/stock/purchases')->assertOk()->json('prices.0.from'), 'supplier'));
        $at->postJson("/api/stock/suppliers/$one/pay", ['amount' => 400000, 'method' => 'cash', 'uuid' => $this->id()])->assertStatus(422)->assertJson(['reason' => 'TOO_MUCH']);
        $at->postJson("/api/stock/suppliers/$one/pay", ['amount' => 300000, 'method' => 'cash', 'uuid' => $this->id()])->assertOk();
        $this->assertSame(0, Ledger::balance('2000', party: ['suppliers', $one]));
        $lot = Item::findOrFail($item)->hasMany(Lot::class)->first()->id;
        $at->postJson("/api/stock/lots/$lot/open")->assertOk();
        $at->postJson("/api/stock/items/$item/take", ['qty' => 190, 'kind' => 'waste', 'note' => 'বিদ্যুৎ ছিল না'])->assertOk();
        $row = collect($at->getJson('/api/stock')->json('items'))->firstWhere('id', $item);
        $this->assertSame(10, $row['good'] ?? $row['left']);
        $this->assertNotEmpty($row['plan'], 'the shelf says how long it lasts');
        $at->postJson("/api/stock/items/$item/count", ['counted' => 8, 'note' => 'দুটি পড়ে গেছে'])->assertOk()->assertJsonPath('before.0.counted', 8);

        $at->postJson('/api/things/waste', ['day' => now()->format('Y-m-d'), 'kind' => 'sharp', 'grams' => 1500, 'taken_by' => 'Demo service', 'challan' => 'C-1'])->assertCreated();
        $at->getJson('/api/stock/waste')->assertOk()->assertJson(['sums' => ['sharp' => 1500]]);
        $machine = Machine::create(['name' => 'Analyser', 'dept' => 'biochemistry', 'test_ids' => [$this->oneTest('cre')->id], 'active' => true]);
        Contract::create(['machine_id' => $machine->id, 'kind' => 'rent', 'monthly' => 3000000, 'min_tests' => 100, 'starts_on' => '2026-01-01', 'profit_per_test' => 20000]);
        $this->assertStringContainsString('150', $this->at($this->owner)->getJson('/api/stock/contracts')->assertOk()->getContent());
        $this->assertSame(2, Supplier::count());
    }

    public function test_the_money_of_the_office(): void
    {
        $at = $this->at($acc = $this->member(['accountant']));
        $partner = $at->postJson('/api/things/partners', ['name' => 'অংশীদার ক', 'share' => '60', 'active' => true])->assertCreated()->json('id');
        $at->postJson("/api/money/partners/$partner", ['kind' => 'capital', 'amount' => 10000000, 'method' => 'bank', 'uuid' => $this->id()])->assertOk();
        $uuid = $this->id();
        foreach ([1, 2] as $_) {
            $at->postJson('/api/money/transfer', ['from' => 'bank', 'to' => 'cash', 'amount' => 4000000, 'uuid' => $uuid])->assertOk();
        }
        $this->assertSame([6000000, 4000000], [Ledger::balance(Ledger::METHODS['bank']), Ledger::balance('1000')]);
        $account = array_key_first($at->getJson('/api/money/expenses')->assertOk()->json('kinds'));
        $at->postJson('/api/money/expenses', ['uuid' => $this->id(), 'account' => (string) $account, 'day' => now()->format('Y-m-d'), 'amount' => 500000, 'method' => 'cash', 'note' => 'ভাড়া'])->assertOk()->assertJsonCount(1, 'rows');
        $expense = Expense::sole()->id;
        $at->postJson("/api/money/expenses/$expense/undo", ['reason' => 'দুবার লেখা'])->assertOk();
        $this->assertSame(4000000, Ledger::balance('1000'));

        $person = $this->member(['technologist']);
        $this->thing('jobs_of_staff', ['member_id' => $person->id, 'salary' => 2000000, 'shift_from' => '08:00', 'shift_to' => '16:00']);
        $this->at($person)->postJson('/api/money/here')->assertOk()->assertJsonPath('out', null);
        $this->travel(5)->hours();
        $this->at($person)->postJson('/api/money/here')->assertJsonPath('out', fn ($v) => $v !== null);
        $this->at($this->owner)->postJson("/api/money/staff/{$person->id}/day", ['day' => now()->subDay()->format('Y-m-d'), 'kind' => 'leave'])->assertOk();
        $at = $this->at($acc);
        $at->postJson("/api/money/staff/{$person->id}/advance", ['amount' => 300000, 'method' => 'cash', 'uuid' => $this->id()])->assertOk();
        $month = now()->format('Y-m');
        $at->postJson("/api/money/staff/{$person->id}/salary", ['month' => $month, 'cut' => 100000, 'back' => 300000, 'method' => 'cash'])->assertOk();
        $at->postJson("/api/money/staff/{$person->id}/salary", ['month' => $month, 'method' => 'cash'])->assertStatus(409);
        $row = collect($at->getJson("/api/money/staff?month=$month")->json('rows'))->firstWhere('id', $person->id);
        $this->assertSame([1600000, 0], [$row['slip']['net'], $row['advance']]);
        $this->assertTrue($row['days'][now()->day]['late']);
        $this->assertSame(4000000 - 300000 - 1600000, Ledger::balance('1000'));
        foreach (['today', 'partners', 'books?check=1', 'entries?account=1000', 'tests', 'sources'] as $page) {
            $at->getJson("/api/money/$page")->assertOk();
        }
        $this->at($this->owner)->getJson('/api/money/odd')->assertOk();
        $this->assertTrue($at->getJson('/api/money/books')->json('sheet.balanced'));
        $last = now()->subMonth()->format('Y-m');
        $this->at($acc)->postJson('/api/money/lock', ['month' => $last])->assertOk();
        $this->postJson('/api/money/expenses', ['uuid' => $this->id(), 'account' => (string) $account, 'day' => "$last-15", 'amount' => 100, 'method' => 'cash'])->assertStatus(422);
    }

    public function test_an_operation_over_http(): void
    {
        $d = fn ($n) => $this->member(['doctor'], ['name' => "Dr $n", 'qualified' => true, 'bmdc_no' => "TEST-$n", 'bmdc_until' => now()->addYear()->format('Y-m-d')]);
        [$a, $b, $c] = [$d(1), $d(2), $d(3)];
        $nurse = $this->member(['nurse']);
        $bed = $this->thing('beds', ['branch_id' => Branch::value('id'), 'ward' => 'মহিলা', 'label' => 'W1', 'kind' => 'bed', 'rate' => 100000, 'col' => 1, 'row' => 1, 'active' => true]);
        $other = $this->thing('beds', ['branch_id' => Branch::value('id'), 'ward' => 'মহিলা', 'label' => 'W2', 'kind' => 'bed', 'rate' => 100000, 'col' => 2, 'row' => 1, 'active' => true]);
        $desk = $this->at($this->member(['reception']));
        $id = $desk->postJson('/api/ward/admissions', ['uuid' => $this->id(), 'patient' => ['name' => 'রহিমা বেগম', 'phone' => '01712345678', 'age' => '34', 'sex' => 'female', 'new_for_sure' => true], 'doctor_id' => $a->id, 'bed_id' => $bed, 'guardian' => 'করিম', 'consents' => ['admission'], 'advance' => 0])->assertCreated()->json('id');
        $desk->postJson("/api/ward/admissions/$id/consent", ['kind' => 'operation'])->assertOk()->assertJson(['consents' => ['admission', 'operation']]);
        $desk->postJson("/api/ward/admissions/$id/consent", ['kind' => 'anaesthesia'])->assertOk();
        $desk->post("/api/ward/admissions/$id/scan", ['file' => UploadedFile::fake()->image('consent.jpg', 200, 300)])->assertOk();
        $desk->postJson("/api/ward/admissions/$id/move", ['bed_id' => $other])->assertOk()->assertJsonPath('bed.label', 'W2');
        $desk->postJson("/api/ward/beds/$bed", ['clean' => true])->assertOk();
        $this->assertSame('free', Bed::findOrFail($bed)->state);

        $at = $this->at($a);
        $at->postJson("/api/ward/admissions/$id/orders", ['kind' => 'care', 'text' => 'BP ৬ ঘণ্টা পরপর'])->assertOk();
        $order = $at->getJson("/api/ward/admissions/$id")->json('care.orders.0.id');
        $at->postJson("/api/ward/orders/$order/stop")->assertOk();
        $plan = ['name' => 'Demo operation', 'starts_at' => now()->addHours(2)->toIso8601String(), 'minutes' => 60, 'surgeon_id' => $a->id, 'assistant_id' => $b->id, 'anaesthetist_id' => $c->id];
        $op = $at->postJson("/api/ward/admissions/$id/operations", $plan)->assertOk()->json('care.operations.0');
        $this->assertStringContainsString('13:00', $op['at']);
        $board = $at->getJson('/api/ward/operations')->assertOk()->assertJsonCount(1, 'rows')->json();
        $at->postJson("/api/ward/operations/{$op['id']}/start", ['ticked' => []])->assertStatus(422);
        $at->postJson("/api/ward/operations/{$op['id']}/start", ['ticked' => array_keys($board['before'])])->assertOk();
        $at->postJson("/api/ward/operations/{$op['id']}/finish", ['ticked' => array_keys($board['after']), 'note' => 'Demo note'])->assertOk()->assertJsonPath('care.operations.0.state', 'done');
        $second = $at->postJson("/api/ward/admissions/$id/operations", ['starts_at' => now()->addDay()->toIso8601String()] + $plan)->assertOk()->json('care.operations.1.id');
        $at->postJson("/api/ward/operations/$second/cancel", ['why' => 'রোগী জ্বরে'])->assertOk();

        $n = $this->at($nurse);
        $n->postJson("/api/ward/admissions/$id/write", ['kind' => 'vital', 'data' => ['bp' => '120/80', 'pulse' => '78']])->assertOk()->assertJsonPath('care.logs.0.data.bp', '120/80');
        $n->getJson('/api/ward/staff')->assertOk();
        $n->getJson('/api/ward/items')->assertOk();
        $boss = $this->at($this->owner);
        $boss->postJson("/api/ward/admissions/$id/charge", ['uuid' => $this->id(), 'name' => 'OT', 'amount' => 500000])->assertOk();
        $boss->postJson("/api/ward/admissions/$id/discount", ['amount' => 100000, 'why' => 'গরিব রোগী'])->assertOk();
        $paper = ['way' => 'home', 'diagnosis' => 'Demo', 'treatment' => 'Demo', 'pin' => self::PIN];
        $this->at($a)->postJson("/api/ward/admissions/$id/discharge", $paper)->assertOk()->assertJson(['signed' => true]);
        $this->postJson("/api/ward/admissions/$id/keep")->assertOk()->assertJson(['signed' => false]);
        $this->postJson("/api/ward/admissions/$id/discharge", $paper)->assertOk();
        $boss = $this->at($this->owner);
        $boss->postJson("/api/ward/admissions/$id/settle", ['method' => 'cash'])->assertStatus(422)->assertJson(['reason' => 'DUE']);
        // The operation less the discount, and one night although it is the same day.
        $due = $boss->getJson("/api/ward/admissions/$id")->assertJsonPath('money.sums.due', 500000)->json('money.sums.due');
        $boss->postJson("/api/ward/admissions/$id/pay", ['uuid' => $this->id(), 'amount' => $due, 'method' => 'cash'])->assertOk();
        $boss->postJson("/api/ward/admissions/$id/settle", ['method' => 'cash'])->assertOk()->assertJson(['state' => 'settled']);
        $boss->postJson("/api/ward/admissions/$id/leave", ['pairs' => []])->assertOk();
        $this->assertStringStartsWith('%PDF', $this->get("/api/ward/admissions/$id/paper/discharge")->assertOk()->getContent());
        $this->assertSame([0, 0], [Ledger::balance('2300'), Ledger::balance('1100')]);
    }

    public function test_the_centre_is_set_up_by_its_owner(): void
    {
        $at = $this->at($this->owner);
        foreach (['settings', 'setup/tests', 'imports', 'prices', 'support', 'machine-maps'] as $page) {
            $at->getJson("/api/$page")->assertOk();
        }
        $at->post('/api/logo', ['file' => UploadedFile::fake()->image('logo.png', 120, 60)])->assertOk()->assertJsonPath('org.logo', fn ($v) => str_starts_with($v, 'data:image/png'));
        $at->post('/api/logo', ['remove' => 1])->assertOk()->assertJsonPath('org.logo', null);
        $this->assertStringStartsWith('%PDF', $this->get('/api/test-print')->assertOk()->getContent());
        $price = ['prices' => [['type' => 'test', 'id' => $this->oneTest('cbc')->id, 'amount' => 45000]]];
        $at->postJson('/api/prices', $price + ['from' => now()->addDays(3)->format('Y-m-d')])->assertOk()->assertJsonCount(1, 'next');
        $this->assertSame(40000, $this->bill(['cbc'])->net);
        $this->travel(3)->days();
        $this->assertSame(45000, $this->bill(['cbc'])->net);
        $test = $this->oneTest('cre')->id;
        $at = $this->at($this->owner);
        $fields = $at->postJson("/api/tests/$test/fields", ['code' => 'half', 'name' => 'Half', 'unit' => 'mg/dL', 'kind' => 'number', 'decimals' => 2, 'formula' => '[CREA] / ২'])->assertOk()->json('fields');
        $this->assertContains('[CREA] / 2', array_column($fields, 'formula'));
        foreach (['system(1)', '[CREA] /', '[NOPE] * 2', 'fn:nothing'] as $bad) {
            $at->postJson("/api/tests/$test/fields", ['code' => 'bad', 'name' => 'Bad', 'kind' => 'number', 'formula' => $bad])->assertStatus(422)->assertJson(['reason' => 'FORMULA']);
        }
        // What a form lacks is said in the language of the desk, and so is a wrong address.
        $at->postJson('/api/counters', ['branch_id' => $branch ?? 1])->assertJsonPath('errors.name.0', 'নাম দিন।');
        $this->assertStringNotContainsString('Models', (string) $at->getJson('/api/things/nothing')->assertNotFound()->getContent());
        $at->postJson('/api/tests/99999/fields', [])->assertNotFound()->assertJson(['reason' => 'HTTP_404']);
        $branch = $this->thing('branches', ['name' => 'শাখা ২', 'licence_address' => 'রোড ২', 'active' => true]);
        $at->postJson('/api/counters', ['name' => 'কাউন্টার খ', 'branch_id' => $branch])->assertOk();
        $new = Counter::latest('id')->first();
        $this->assertNotSame('A', $new->letter);
        $at->postJson('/api/pair', ['counter' => $new->id])->assertOk()->assertCookie('counter');
        $at->postJson('/api/locale', ['locale' => 'en'])->assertOk();
        // Someone else takes over with a PIN, on the paired computer.
        $r = $this->member(['reception']);
        $at = $this->at($this->owner);
        $this->assertContains($r->id, array_column($at->getJson('/api/people')->json(), 'id'));
        $at->postJson('/api/lock')->assertJson(['locked' => true]);
        $at->postJson('/api/enter', ['member' => $r->id, 'pin' => self::PIN])->assertOk()->assertJson(['desk' => 'reception']);
        $at->getJson('/api/settings')->assertForbidden();
        foreach (['/setup', '/settings', '/learn'] as $page) {
            $this->at($this->owner)->get($page)->assertOk();
        }
    }

    public function test_companies_and_the_papers_of_licences(): void
    {
        $company = Corporate::create(['name' => 'Demo Garments', 'credit_limit' => 0, 'active' => true]);
        $this->bill(['cbc'], ['corporate_id' => $company->id, 'price_list' => 'corporate']);
        $this->at($this->owner)->getJson('/api/companies')->assertOk()->assertJsonPath('0.due', 40000);
        // Once the company gave a list of its people, only they come on its account.
        $company->update(['check_on' => now()->format('Y-m-d')]);
        $this->thing('corporate_people', ['corporate_id' => $company->id, 'staff_no' => 'G-7', 'name' => 'করিম']);
        $this->refused('STAFF_NO', fn () => $this->bill(['cbc'], ['corporate_id' => $company->id, 'price_list' => 'corporate', 'staff_no' => 'G-8']));
        $this->assertSame('G-7', $this->bill(['cbc'], ['corporate_id' => $company->id, 'price_list' => 'corporate', 'staff_no' => 'G-7'])->staff_no);
        $this->at($this->owner)->getJson("/api/catalogue?corporate=$company->id")->assertOk()->assertJsonPath('people.0.staff_no', 'G-7')->assertJsonPath('corporates.0.today', true);
        $this->assertStringStartsWith('%PDF', $this->get("/api/companies/$company->id/statement?month=".now()->format('Y-m'))->assertOk()->getContent());
        $id = $this->thing('licences', ['kind' => 'trade', 'number' => 'T-1', 'ends_on' => now()->addDays(20)->format('Y-m-d')]);
        $at = $this->at($this->owner);
        $at->post("/api/law/licences/$id/paper", ['file' => UploadedFile::fake()->image('trade.jpg', 300, 400)])->assertOk();
        $this->get("/api/law/licences/$id/paper")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $at->getJson('/api/law')->assertOk()->assertJsonPath('ending.0.days', 20);
    }
}
