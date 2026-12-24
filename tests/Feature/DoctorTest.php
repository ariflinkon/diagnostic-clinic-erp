<?php

namespace Tests\Feature;

use App\Http\Controllers\SerialController;
use App\Models\Card;
use App\Models\Counter;
use App\Models\Culture;
use App\Models\Doctor;
use App\Models\Earning;
use App\Models\Member;
use App\Models\Order;
use App\Models\Patient;
use App\Models\ReportTemplate;
use App\Models\Serial;
use App\Models\Study;
use App\Models\Visit;
use App\Services\BillDesk;
use App\Services\DoctorDesk;
use App\Services\ImagingDesk;
use App\Services\Ledger;
use App\Services\PatientDesk;
use App\Services\ReportDesk;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoctorTest extends TestCase
{
    use RefreshDatabase;

    private function doctor(array $more = []): Doctor
    {
        $member = $this->member(['doctor'], ['qualified' => true, 'bmdc_no' => 'TEST-9', 'bmdc_until' => now()->addYear()->format('Y-m-d')]);

        return Doctor::create($more + ['member_id' => $member->id, 'fee_new' => 80000, 'fee_old' => 50000, 'fee_report' => 20000, 'old_days' => 30, 'centre_percent' => '25', 'tax_percent' => '10', 'daily_limit' => 3, 'hours' => array_fill_keys([1, 2, 3, 4, 5, 6, 7], ['17:00', '21:00'])]);
    }

    private function patient(string $name = 'রহিমা বেগম', string $phone = '01712345678'): Patient
    {
        return app(PatientDesk::class)->create(['name' => $name, 'phone' => $phone, 'age' => '34', 'sex' => 'female', 'new_for_sure' => true]);
    }

    private function serial(Doctor $d, Patient $p, array $more = []): Serial
    {
        return app(DoctorDesk::class)->book($d, $p, $more + ['uuid' => (string) Str::uuid(), 'day' => now()->format('Y-m-d')]);
    }

    private function written(string $code, array $sections, array $more = [], array $bill = []): Order
    {
        $order = $this->order($this->bill([$code], $bill), $code);
        $study = Study::where('order_id', $order->id)->firstOrFail();
        app(ImagingDesk::class)->take($study, ['pregnancy_asked' => true]);
        app(ImagingDesk::class)->write($study->refresh(), $more + ['sections' => $sections]);

        return $order->refresh()->load(['test', 'bill', 'patient', 'sample']);
    }

    public function test_a_fee_follows_the_days_of_the_doctor_and_the_share_is_booked_once(): void
    {
        $this->org('both');
        [$d, $p, $desk] = [$this->doctor(), $this->patient(), app(DoctorDesk::class)];
        $s = $this->serial($d, $p);
        $this->assertSame(['new', 80000, 1], [$s->kind, $s->fee, $s->no]);
        $this->refused('AGAIN', fn () => $this->serial($d, $p));

        $bill = app(BillDesk::class)->create(Counter::firstOrFail(), ['uuid' => (string) Str::uuid(), 'patient_id' => $p->id, 'items' => [['type' => 'fee', 'id' => $s->id], ['type' => 'test', 'id' => $this->testRow('cbc')->id]]]);
        $this->assertSame(120000, $bill->net);
        $this->assertSame(-80000, Ledger::balance('4020'));
        $this->refused('FEE_TAKEN', fn () => app(BillDesk::class)->create(Counter::firstOrFail(), ['uuid' => (string) Str::uuid(), 'patient_id' => $p->id, 'items' => [['type' => 'fee', 'id' => $s->id]]]));

        $visit = $desk->visit($s->refresh());
        $desk->save($visit, ['medicines' => []], true);
        $desk->earnFee($s->refresh());
        // 25% of 800 stays, 10% of the rest is tax: 540.
        $this->assertSame([[20000, 6000, 54000]], Earning::all()->map(fn ($e) => [$e->centre, $e->tax, $e->amount])->all());
        $this->assertSame(-54000, Ledger::balance('2100', party: ['members', $d->member_id]));
        $this->refused('SEEN', fn () => app(BillDesk::class)->cancel($bill, [$bill->lines()->where('item_type', 'fee')->value('id')], 'ভুল হয়েছে'));

        $this->assertSame(54000, $desk->pay($d->member, now()->format('Y-m-d'), 'cash'));
        $this->refused('NOTHING', fn () => $desk->pay($d->member, now()->format('Y-m-d'), 'cash'));
        $this->assertSame(0, Ledger::balance('2100', party: ['members', $d->member_id]));

        $this->travel(20)->days();
        $this->assertSame('old', $desk->kind($d, $p->id, now()->format('Y-m-d')));
        $this->travel(20)->days();
        $this->assertSame('new', $desk->kind($d, $p->id, now()->format('Y-m-d')));
        $this->assertNull(Ledger::broken());
    }

    public function test_days_off_and_full_days_give_no_serial(): void
    {
        $this->org('chamber');
        $d = $this->doctor(['away' => [now()->addDay()->format('Y-m-d')]]);
        foreach (['একজন', 'দুজন', 'তিনজন'] as $i => $n) {
            $this->assertSame($i + 1, $this->serial($d, $this->patient($n, '0171234567'.$i))->no);
        }
        $late = $this->patient('চারজন', '01712345679');
        $this->refused('FULL', fn () => $this->serial($d, $late));
        $this->assertSame(4, $this->serial($d, $late, ['over' => true])->no);
        $this->refused('DAY_OFF', fn () => $this->serial($d, $late, ['day' => now()->addDay()->format('Y-m-d'), 'over' => true]));
    }

    public function test_a_doctor_sees_only_own_patients_and_is_warned(): void
    {
        $org = $this->org('both');
        [$d, $other, $p] = [$this->doctor(), $this->doctor(), $this->patient()];
        $p->update(['allergies' => 'Penicillin']);
        $s = $this->serial($d, $p);
        $this->withSession(['org_id' => $org->id])->actingAs($other->member->user)->postJson("/api/visits/open/{$s->id}")->assertForbidden()->assertJsonPath('reason', 'NOT_YOURS');
        $visit = $this->actingAs($d->member->user)->postJson("/api/visits/open/{$s->id}")->assertOk()->json('id');
        $body = ['medicines' => [['name' => 'Napa 500 mg', 'dose' => '১+০+১', 'days' => '5'], ['name' => 'Tab. Napa', 'dose' => ''], ['name' => 'Penicillin V']], 'test_ids' => [$this->testRow('cbc')->id], 'finish' => true];
        $warnings = $this->postJson("/api/visits/$visit", $body)->assertOk()->json('warnings');
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('একই ওষুধ', $warnings[0]);
        $this->assertStringContainsString('অ্যালার্জি', $warnings[1]);
        $this->assertStringStartsWith('%PDF', $this->get("/api/visits/$visit/paper")->assertOk()->getContent());
        $this->actingAs($other->member->user)->get("/api/visits/$visit/paper")->assertForbidden();

        // The tests the doctor wrote wait at the reception, until they are billed.
        $this->as(Member::where('org_id', $org->id)->firstOrFail());
        $this->assertCount(1, DoctorDesk::requests());
        $this->bill(['cbc'], ['patient_id' => $p->id, 'visit_id' => $visit]);
        $this->assertCount(0, DoctorDesk::requests());
        $this->assertStringNotContainsString('Napa', (string) \DB::table('visits')->value('medicines'));
    }

    public function test_the_page_for_serials_books_and_cancels(): void
    {
        $org = $this->org('chamber');
        $d = $this->doctor(['online' => true, 'daily_limit' => 40]);
        $key = SerialController::key($org);
        $day = now()->addDay()->format('Y-m-d');
        $name = $d->member->name;
        Tenant::leave();
        $this->get("/s/$key")->assertOk()->assertSee($name);
        $this->get('/s/'.$org->id.'-wrong')->assertNotFound();
        $to = $this->post("/s/$key", ['doctor' => $d->id, 'day' => $day, 'name' => 'করিম', 'phone' => '০১৮১২৩৪৫৬৭৮', 'uuid' => (string) Str::uuid()])->assertRedirect()->headers->get('Location');
        $this->get($to)->assertOk()->assertSee('আপনার সিরিয়াল')->assertDontSee('করিম');
        $this->post($to)->assertRedirect();
        $this->get($to)->assertSee('বাতিল হয়েছে');
        $this->assertSame('cancelled', Serial::withoutGlobalScope('org')->value('state'));
    }

    public function test_imaging_asks_about_pregnancy_and_fills_measures(): void
    {
        $this->org();
        $this->as($signer = $this->signer(['sees_secret' => false]));
        $this->as(Member::firstOrFail());
        \App\Services\PriceList::set('test', $this->testRow('xr-chest')->id, 50000);
        $xray = Study::where('order_id', $this->order($this->bill(['xr-chest']), 'xr-chest')->id)->firstOrFail();
        $this->refused('ASK_PREGNANCY', fn () => app(ImagingDesk::class)->take($xray, []));
        $this->refused('PREGNANT', fn () => app(ImagingDesk::class)->take($xray, ['pregnancy_asked' => true, 'pregnant' => true]));
        app(ImagingDesk::class)->take($xray, ['pregnancy_asked' => true, 'pregnant' => false, 'films' => [['size' => '14x17', 'count' => 1, 'spoiled' => 1]]]);
        $this->assertSame('received', $xray->order->refresh()->state);

        $this->as($signer);
        $this->testRow('usg-wa')->update(['reader_fee' => 30000]);
        $order = $this->written('usg-wa', [['title' => 'Liver', 'text' => 'Size {LIVER} cm.']]);
        $this->assertSame(['MEASURE'], array_column(app(ReportDesk::class)->problems($order), 'reason'));
        app(ImagingDesk::class)->write(Study::where('order_id', $order->id)->first(), ['sections' => [['title' => 'Liver', 'text' => 'Size {LIVER} cm.']], 'measures' => ['LIVER' => '14.2']]);
        $report = app(ReportDesk::class)->approve($order->refresh()->load(['test', 'bill', 'patient']), self::PIN);
        $this->assertSame('Size 14.2 cm.', $report->snapshot['sections'][0]['text']);
        $this->assertSame([[30000, $signer->id]], Earning::all()->map(fn ($e) => [$e->amount, $e->member_id])->all());
    }

    public function test_a_normal_template_needs_every_part_seen_and_no_word_about_the_sex_of_the_child(): void
    {
        $this->org();
        $this->as($this->signer());
        $normal = ReportTemplate::create(['dept' => 'usg', 'name' => 'Normal', 'is_normal' => true, 'sections' => [['title' => 'Liver', 'text' => 'x']]]);
        $order = $this->written('usg-preg', [['title' => 'Others', 'text' => 'Fetal scrotum seen']], ['template_id' => $normal->id, 'pregnancy' => ['basis' => 'lmp', 'lmp' => now()->subDays(140)->format('Y-m-d')]]);
        $this->assertEqualsCanonicalizing(['NOT_SEEN', 'FETAL_SEX'], array_column(app(ReportDesk::class)->problems($order), 'reason'));
        $this->refused('NOT_SEEN', fn () => app(ReportDesk::class)->approve($order, self::PIN));
        $study = Study::where('order_id', $order->id)->first();
        $this->assertSame([20, 0, now()->subDays(140)->addDays(280)->format('Y-m-d')], [$study->pregnancy['weeks_now'], $study->pregnancy['days_now'], $study->pregnancy['due']]);
        app(ImagingDesk::class)->write($study, ['template_id' => $normal->id, 'seen_all' => true, 'sections' => [['title' => 'Others', 'text' => 'Nil']], 'measures' => ['SEX' => 'male']]);
        $this->refused('FETAL_SEX', fn () => app(ReportDesk::class)->approve($order->refresh()->load(['test', 'bill', 'patient']), self::PIN));
        app(ImagingDesk::class)->write($study->refresh(), ['template_id' => $normal->id, 'seen_all' => true, 'sections' => [['title' => 'Others', 'text' => 'Nil']]]);
        $this->assertSame(1, app(ReportDesk::class)->approve($order->refresh()->load(['test', 'bill', 'patient']), self::PIN)->version);
    }

    public function test_a_reader_from_outside_sees_only_own_cases(): void
    {
        $org = $this->org();
        $far = $this->member(['radiologist'], ['qualified' => true, 'bmdc_no' => 'TEST-7', 'bmdc_until' => now()->addYear()->format('Y-m-d')]);
        $a = $this->written('usg-wa', [['title' => 'Liver', 'text' => 'Text']]);
        $b = $this->written('usg-wa', [['title' => 'Liver', 'text' => 'Text']], [], ['patient' => ['name' => 'অন্যজন', 'age' => '40', 'sex' => 'male', 'new_for_sure' => true]]);
        app(ImagingDesk::class)->schedule(Study::where('order_id', $a->id)->first(), null, $far->id);
        $http = $this->withSession(['org_id' => $org->id])->actingAs($far->user);
        $rows = $http->getJson('/api/imaging')->assertOk()->json('rows');
        $this->assertSame([$a->id], array_column($rows, 'order'));
        $this->assertNull($rows[0]['patient']['phone']);
        $http->getJson('/api/imaging/'.Study::withoutGlobalScope('org')->where('order_id', $b->id)->value('id'))->assertForbidden();
        $http->postJson("/api/sign/{$b->id}", ['pin' => self::PIN])->assertForbidden();
        $http->postJson("/api/sign/{$a->id}", ['pin' => self::PIN])->assertCreated();
        $http->getJson('/api/bills')->assertForbidden();
    }

    public function test_an_interim_culture_becomes_final_without_being_a_correction(): void
    {
        $org = $this->org();
        \App\Services\PriceList::set('test', $this->testRow('ucs')->id, 80000);
        $this->as($signer = $this->signer());
        $bill = $this->bill(['ucs']);
        $this->receive($bill);
        $order = $this->verified($bill, 'ucs', ['GROWTH' => 'Growth seen']);
        $http = $this->withSession(['org_id' => $org->id])->actingAs($signer->user);
        $organisms = [['name' => 'Organism A', 'count' => '10^5', 'drugs' => [['name' => 'Drug A', 'sir' => 'S']]]];
        $http->postJson("/api/orders/{$order->id}/culture", ['organisms' => $organisms])->assertStatus(422)->assertJsonPath('reason', 'GUIDELINE');
        $http->postJson("/api/orders/{$order->id}/culture", ['organisms' => $organisms, 'guideline' => 'Guideline 2026'])->assertOk();
        $this->as($signer);
        $first = app(ReportDesk::class)->approve($order, self::PIN);
        $http->postJson("/api/orders/{$order->id}/culture", ['organisms' => $organisms, 'guideline' => 'Guideline 2026', 'final' => true])->assertOk();
        $this->as($signer);
        $final = app(ReportDesk::class)->correct($first, [], 'চূড়ান্ত ফল এসেছে', self::PIN);
        $this->assertSame([false, true, true], [$first->snapshot['culture']['final'], $final->snapshot['culture']['final'], $final->snapshot['after_interim']]);
        $http->postJson("/api/orders/{$order->id}/culture", ['organisms' => []])->assertStatus(409);
        $this->assertStringNotContainsString('Organism A', (string) \DB::table('cultures')->value('organisms'));
    }

    public function test_tissue_numbers_cards_companies_and_homes(): void
    {
        $org = $this->org();
        \App\Services\PriceList::set('test', $this->testRow('histo')->id, 150000);
        $owner = Member::firstOrFail();
        $bill = $this->bill(['histo']);
        $order = $this->order($bill, 'histo');
        $this->as($signer = $this->signer());
        $this->withSession(['org_id' => $org->id])->actingAs($signer->user)->postJson("/api/orders/{$order->id}/tissue", ['blocks' => [['name' => 'A1', 'slides' => 2]]])->assertOk()->assertJsonPath('tissue.lab_no', 'H'.now()->format('y').'-00001');
        $this->postJson("/api/orders/{$order->id}/tissue/picture", ['file' => UploadedFile::fake()->image('a.jpg', 40, 40)])->assertOk()->assertJsonCount(1, 'tissue.pictures');

        $this->as($owner);
        Card::create(['code' => 'FAM1', 'kind' => 'family', 'name' => 'পরিবার', 'percent' => '15', 'until' => now()->addMonth()->format('Y-m-d'), 'approved_by' => $owner->id]);
        $this->as($this->member(['reception'], ['discount_limit' => '0']));
        $this->assertSame([34000, $owner->id], [($b = $this->bill(['cbc'], ['card' => 'fam1']))->net, $b->discount_by]);
        $this->refused('CARD', fn () => $this->bill(['cbc'], ['card' => 'NONE']));

        $this->as($owner);
        $firm = \App\Models\Corporate::create(['name' => 'বানানো কোম্পানি', 'credit_limit' => 0, 'active' => true]);
        $one = $this->bill(['cbc'], ['corporate_id' => $firm->id]);
        $two = $this->bill(['cre'], ['corporate_id' => $firm->id]);
        $http = $this->actingAs($owner->user);
        $pay = ['amount' => 50000, 'method' => 'bank', 'uuid' => (string) Str::uuid()];
        $http->postJson("/api/companies/{$firm->id}/receive", $pay)->assertOk()->assertJsonPath('due', 25000);
        $http->postJson("/api/companies/{$firm->id}/receive", $pay)->assertOk()->assertJsonPath('due', 25000);
        $http->postJson("/api/companies/{$firm->id}/receive", ['amount' => 99999, 'uuid' => (string) Str::uuid()] + $pay)->assertStatus(422);
        $this->assertStringStartsWith('%PDF', $http->get("/api/companies/{$firm->id}/statement?month=".now()->format('Y-m'))->assertOk()->getContent());
        $this->as($owner);
        $this->assertSame([0, 25000], [$one->refresh()->due(), $two->refresh()->due()]);
        $http->postJson("/api/bills/{$one->id}/home", ['address' => 'নমুনা', 'at' => now()->addDay()->toDateTimeString()])->assertStatus(422)->assertJsonPath('reason', 'HOME_OFF');
    }
}
