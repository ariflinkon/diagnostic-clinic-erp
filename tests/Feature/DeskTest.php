<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenController;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Counter;
use App\Models\Critical;
use App\Models\Member;
use App\Models\Order;
use App\Models\Org;
use App\Models\Patient;
use App\Models\Range;
use App\Models\Report;
use App\Models\Rule;
use App\Models\User;
use App\Services\BillDesk;
use App\Services\ReportDesk;
use App\Support\Files;
use App\Support\Sheet;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The desks as the browser sees them: over HTTP, with the session and the paired computer. */
class DeskTest extends TestCase
{
    use RefreshDatabase;

    private Org $org;

    private Member $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->org = $this->org();
        $this->owner = Tenant::member();
    }

    private function at(Member $member, bool $paired = true): static
    {
        $this->flushSession();
        $this->withCredentials()->actingAs(User::findOrFail($member->user_id));
        if ($paired) {
            Tenant::run(Org::findOrFail($member->org_id), fn () => Counter::firstOrFail()->update(['device_hash' => hash('sha256', 'key'.$member->org_id)]));
            $this->withCookie('counter', 'key'.$member->org_id);
        }

        return $this;
    }

    private function order_(array $codes, array $more = []): array
    {
        return $more + ['uuid' => (string) Str::uuid(), 'patient' => ['name' => 'রহিমা বেগম', 'phone' => '০১৭১২৩৪৫৬৭৮', 'age' => '৩৪', 'sex' => 'female', 'new_for_sure' => true], 'items' => array_map(fn ($c) => ['type' => 'test', 'id' => $this->oneTest($c)->id], $codes)];
    }

    public function test_test_01_over_http(): void
    {
        $reception = $this->member(['reception']);
        $this->at($reception)->postJson('/api/bills', $this->order_(['cbc', 'lip', 'cre', 'usg-wa'], ['discounts' => [['kind' => 'percent', 'value' => '10', 'dept' => 'pathology']], 'discount_reason' => 'গরিব রোগী', 'payments' => [['uuid' => (string) Str::uuid(), 'method' => 'cash', 'amount' => 200000]]]))
            ->assertCreated()->assertJson(['no' => 'A-000001', 'gross' => 295000, 'net' => 277500, 'paid' => 200000, 'due' => 77500, 'state' => 'part_paid']);
        $id = Bill::first()->id;
        $receipt = $this->get("/api/bills/$id/receipt")->assertOk();
        $this->assertStringStartsWith('%PDF', $receipt->getContent());
        $this->assertStringStartsWith('%PDF', $this->get("/api/bills/$id/labels")->assertOk()->getContent());
        // Another computer that was never made a counter cannot write a bill.
        $this->withCookie('counter', 'wrong')->postJson('/api/bills', $this->order_(['cbc']))->assertStatus(422)->assertJson(['reason' => 'NO_COUNTER']);
    }

    public function test_26_reception_never_gets_a_result_and_another_organisation_gets_nothing(): void
    {
        [$reception, $tech, $signer] = [$this->member(['reception']), $this->member(['technologist'], ['sees_secret' => true]), $this->signer()];
        $bill = $this->bill(['cbc', 'hiv']);
        $this->as($signer);
        $this->receive($bill);
        $this->verified($bill, 'cbc', ['HGB' => '7.7']);
        $this->verified($bill, 'hiv', ['HIV' => 'Reactive']);
        foreach (['cbc', 'hiv'] as $code) {
            app(ReportDesk::class)->approve($this->order($bill, $code), self::PIN);
        }
        $report = Report::first();
        $hiv = $this->order($bill, 'hiv');
        $this->at($reception);
        foreach (["/api/bills/$bill->id", '/api/bills', "/api/find?q=$bill->no", "/api/delivery/$bill->id", '/api/samples', '/api/catalogue'] as $url) {
            $body = $this->getJson($url)->assertOk()->json();
            $text = json_encode($body, JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('7.7', $text, $url);
            $this->assertStringNotContainsString('Reactive', $text, $url);
            $url === '/api/catalogue' || $this->assertStringNotContainsString('HIV', $text, $url);
        }
        foreach (["/api/orders/$hiv->id", '/api/rack', '/api/sign', "/api/sign/$hiv->id", "/api/sign/$hiv->id/paper"] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->postJson("/api/orders/$hiv->id/results", ['values' => ['HIV' => 'Non-reactive']])->assertForbidden();
        // A technologist without the duty does not open a special test either.
        $plain = $this->member(['technologist']);
        $this->at($plain)->getJson("/api/orders/$hiv->id")->assertForbidden()->assertJson(['reason' => 'SECRET']);
        $this->assertStringNotContainsString('HIV', json_encode($this->getJson('/api/rack')->json()));
        $this->at($tech)->getJson("/api/orders/$hiv->id")->assertOk();

        $other = $this->org('diagnostic', 'আরেকটি');
        $stranger = Tenant::member();
        $this->at($stranger);
        foreach (["/api/bills/$bill->id", "/api/delivery/$bill->id", "/api/sign/$hiv->id", "/api/bills/$bill->id/receipt", "/api/reports/print?ids=$report->id", "/api/reports/$report->id/scan"] as $url) {
            $this->assertContains($this->getJson($url)->status(), [403, 404], $url);
        }
        $this->assertSame([], $this->getJson("/api/find?q=$bill->no")->json());
        $this->postJson('/api/bills', $this->order_([], ['items' => [['type' => 'test', 'id' => $hiv->test_id]]]))->assertNotFound();
        $this->assertNotSame($other->id, $this->org->id);
    }

    public function test_27_the_link_of_a_patient(): void
    {
        $signer = $this->signer();
        $bill = $this->bill(['cbc', 'hiv']);
        $bill2 = $this->bill(['cre'], ['patient' => ['name' => 'অন্য কেউ', 'phone' => '01812345678', 'age' => '50', 'sex' => 'male', 'new_for_sure' => true]]);
        $this->as($signer);
        $this->receive($bill);
        $this->receive($bill2);
        $this->verified($bill, 'cbc', ['HGB' => '7.7']);
        $this->verified($bill2, 'cre', ['CREA' => '1.1']);
        $report = app(ReportDesk::class)->approve($this->order($bill, 'cbc'), self::PIN);
        $other = app(ReportDesk::class)->approve($this->order($bill2, 'cre'), self::PIN);
        app(ReportDesk::class)->scanned($report, Files::write('%PDF-1.4 signed', 'scans', 'pdf'));
        app(ReportDesk::class)->scanned($other, Files::write('%PDF-1.4 other', 'scans', 'pdf'));
        [$token, $code] = [$bill->link_token, $bill->receipt_code];
        $this->assertGreaterThanOrEqual(22, strlen($token));
        $this->assertStringNotContainsString($token, json_encode(\DB::table('bills')->get()));
        Tenant::leave();

        $url = "/r/$token";
        $this->get($url)->assertOk()->assertDontSee('7.7')->assertDontSee('রহিমা');
        $this->get("$url/$report->id")->assertForbidden();
        $this->post($url, ['last4' => '5678', 'code' => $code])->assertRedirect();
        $page = $this->get($url)->assertOk()->assertSee('7.7')->assertSee('রহিমা')->assertSee('ডাক্তারকে দেখান')->assertDontSee('HIV')->assertSee('বিশেষ পরীক্ষা');
        $this->assertSame('noindex, nofollow, noarchive', $page->headers->get('X-Robots-Tag'));
        $this->assertSame('%PDF-1.4 signed', $this->get("$url/$report->id")->assertOk()->getContent());
        // Somebody else's report, by counting numbers.
        $this->get("$url/$other->id")->assertNotFound();

        // Five wrong answers close it, also for who knows the right one.
        $url = "/r/{$bill2->link_token}";
        for ($i = 0; $i < 5; $i++) {
            $this->post($url, ['last4' => '5678', 'code' => $bill2->receipt_code === '000000' ? '111111' : '000000']);
        }
        $this->get($url)->assertNotFound();
        $this->post($url, ['last4' => '5678', 'code' => $bill2->receipt_code])->assertNotFound();
        // A new link works, the old one does not.
        $this->as($signer);
        $old = $bill2->link_token;
        app(BillDesk::class)->newLink($bill2->refresh());
        Tenant::leave();
        $this->get("/r/$old")->assertNotFound();
        $this->get("/r/{$bill2->link_token}")->assertOk();
        // After its time there is nothing.
        $this->travel(31)->days();
        $this->get("/r/$token")->assertNotFound()->assertDontSee('রহিমা');
    }

    public function test_a_report_that_is_only_approved_is_not_online_while_signatures_are_by_hand(): void
    {
        $signer = $this->signer();
        $bill = $this->bill(['cbc']);
        $this->as($signer);
        $this->receive($bill);
        $this->verified($bill, 'cbc', ['HGB' => '7.7']);
        $report = app(ReportDesk::class)->approve($this->order($bill, 'cbc'), self::PIN);
        $this->post("/r/$bill->link_token", ['last4' => '5678', 'code' => $bill->receipt_code]);
        $this->get("/r/$bill->link_token")->assertDontSee('7.7')->assertSee('সই করা কপি');
        $this->get("/r/$bill->link_token/$report->id")->assertNotFound();
        $this->get("/v/$report->check_code")->assertOk()->assertSee('রিপোর্টটি আসল')->assertDontSee('7.7')->assertDontSee('রহিমা')->assertSee('র. ব.');
        $this->as($signer);
        app(ReportDesk::class)->correct($report, ['HGB' => '8.7'], 'লেখার ভুল ছিল', self::PIN);
        $this->get("/v/$report->check_code")->assertSee('সংশোধিত');
        $this->get('/v/'.str_repeat('a', 24))->assertNotFound();
    }

    public function test_28_messages_and_the_television_say_nothing_about_tests(): void
    {
        $bill = $this->bill(['cbc', 'hiv', 'usg-wa']);
        $share = $this->at($this->member(['reception']))->getJson("/api/bills/$bill->id")->json('share');
        $names = $bill->orders()->with('test')->get()->flatMap(fn ($o) => [$o->test->name, strtoupper($o->test->code)]);
        foreach (['receipt', 'ready', 'due'] as $key) {
            foreach ($names as $name) {
                $this->assertStringNotContainsString($name, $share[$key]);
            }
            $this->assertStringNotContainsString('রহিমা', $share[$key]);
        }
        $this->as($this->owner);
        $key = OpenController::tvKey(Branch::first());
        Tenant::leave();
        $this->get("/tv/$key")->assertOk()->assertDontSee('রহিমা')->assertDontSee('HIV')->assertDontSee('CBC');
        $this->getJson("/tv/$key/now")->assertOk()->assertJsonPath('0.key', 'sample')->assertDontSee('রহিমা');
        $this->get("/tv/{$key}x")->assertNotFound();
    }

    public function test_a_bill_made_without_internet_keeps_the_day_and_hour_of_dhaka(): void
    {
        $this->org();
        $this->travelTo('2026-12-24 03:00');
        $counter = Counter::firstOrFail();
        // The browser writes the time of the world; at 01:30 in Dhaka the day there is still the day before.
        $bill = $this->bill(['cbc'], ['offline' => ['seq' => $counter->next_bill, 'at' => '2026-12-23T19:30:00.000Z']]);
        $this->assertSame('2026-12-24', $bill->day->format('Y-m-d'));
        $this->assertTrue($bill->promised_at->between('2026-12-24 01:30', '2026-12-25 01:30'));
    }

    public function test_32_an_ended_package_stops_new_bills_only(): void
    {
        $signer = $this->signer();
        $bill = $this->bill(['cbc']);
        $this->org->update(['access' => ['status' => 'expired', 'active' => false, 'plan' => 'both', 'ends_at' => now()->subDays(8)->timestamp], 'access_at' => now()]);
        $this->at($this->owner)->postJson('/api/bills', $this->order_(['cbc']))->assertStatus(402)->assertJson(['reason' => 'ACCESS_ENDED']);
        $barcode = $bill->samples()->first()->barcode;
        $this->at($signer)->postJson("/api/samples/$barcode/take", ['identity' => true])->assertForbidden();
        $this->at($this->member(['technologist']))->postJson("/api/samples/$barcode/take", ['identity' => true])->assertOk();
        $this->postJson("/api/samples/$barcode/receive")->assertOk();
        $order = $this->order($bill, 'cbc');
        $this->postJson("/api/orders/$order->id/results", ['values' => ['HGB' => '12.5']])->assertOk();
        $this->postJson("/api/orders/$order->id/verify")->assertOk();
        $this->at($signer)->postJson("/api/sign/$order->id", ['pin' => self::PIN])->assertCreated();
        $this->get("/r/$bill->link_token")->assertOk();
        // Seven days of grace.
        $this->org->update(['access' => ['status' => 'expired', 'active' => false, 'plan' => 'both', 'ends_at' => now()->subDays(6)->timestamp]]);
        $this->at($this->owner)->postJson('/api/bills', $this->order_(['cbc']))->assertCreated();
    }

    public function test_the_signed_paper_finds_its_report_by_the_qr(): void
    {
        [$signer, $reception] = [$this->signer(), $this->member(['reception'])];
        $bill = $this->bill(['cbc', 'hiv']);
        $this->as($signer);
        $this->receive($bill);
        $this->verified($bill, 'cbc', ['HGB' => '12.7']);
        $this->verified($bill, 'hiv', ['HIV' => 'Non-reactive']);
        $report = app(ReportDesk::class)->approve($this->order($bill, 'cbc'), self::PIN);
        $secret = app(ReportDesk::class)->approve($this->order($bill, 'hiv'), self::PIN);
        $file = fn () => UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n");
        $this->at($reception)->postJson('/api/deliver', ['reports' => [$report->id], 'taken_by' => 'নিজে'])->assertStatus(422)->assertJson(['reason' => 'NOT_SIGNED']);
        $this->post('/api/scans', ['code' => 'https://x/v/'.$report->check_code, 'file' => $file()], ['Accept' => 'application/json'])->assertOk()->assertJson(['no' => $report->no, 'state' => 'scanned']);
        $this->post('/api/scans', ['code' => str_repeat('b', 24), 'file' => $file()], ['Accept' => 'application/json'])->assertNotFound();
        $this->post('/api/scans', ['code' => $report->check_code, 'file' => UploadedFile::fake()->createWithContent('scan.pdf', '<?php echo 1;')], ['Accept' => 'application/json'])->assertStatus(422)->assertJson(['reason' => 'FILE_TYPE']);
        $path = Report::find($report->id)->scan_path;
        $this->assertStringNotContainsString('%PDF', Storage::disk('local')->get($path));
        $this->postJson('/api/deliver', ['reports' => [$report->id], 'taken_by' => 'ছেলে'])->assertOk();
        $this->postJson("/api/reports/$secret->id/signed")->assertOk();
        $this->postJson('/api/deliver', ['reports' => [$secret->id], 'taken_by' => 'নিজে'])->assertStatus(422)->assertJson(['reason' => 'IDENTITY']);
        $this->assertSame('delivered', Order::find($report->order_id)->state);
    }

    public function test_money_owed_does_not_hold_back_a_dangerous_result(): void
    {
        $signer = $this->signer();
        $this->range('HGB', 'cbc', ['low' => '12', 'high' => '16', 'crit_low' => '7']);
        $this->org->put('hold_for_due', true);
        $bill = $this->bill(['cbc']);
        $calm = $this->bill(['cbc']);
        $this->as($signer);
        $this->receive($bill);
        $this->verified($bill, 'cbc', ['HGB' => '6.1']);
        $this->assertSame(1, Critical::count());
        $this->at($this->member(['reception']))->getJson("/api/delivery/$bill->id")->assertJson(['hold' => false]);
        $this->getJson("/api/delivery/$calm->id")->assertJson(['hold' => true]);
    }

    public function test_ranges_are_proposed_and_approved_by_different_rights(): void
    {
        [$tech, $signer] = [$this->member(['technologist']), $this->signer()];
        $field = $this->field('HGB', 'cbc');
        $this->at($tech)->postJson("/api/fields/$field->id/ranges", ['from_days' => 0, 'low' => '১২', 'high' => '16', 'source' => 'Kit leaflet'])->assertOk();
        $id = Range::first()->id;
        $this->postJson("/api/ranges/$id/approve")->assertForbidden();
        $this->at($this->owner)->postJson("/api/ranges/$id/approve")->assertForbidden();
        $this->at($signer)->postJson("/api/ranges/$id/approve")->assertOk()->assertJsonPath('fields.0.problems', []);
        $this->postJson("/api/fields/$field->id/ranges", ['from_days' => 0, 'low' => '16', 'high' => '12', 'source' => 'Kit leaflet'])->assertStatus(422)->assertJson(['reason' => 'ORDER']);
        $this->postJson("/api/fields/$field->id/ranges", ['from_days' => 100, 'low' => '11', 'source' => 'Kit leaflet'])->assertOk();
        $this->postJson('/api/ranges/'.Range::latest('id')->first()->id.'/approve')->assertStatus(422)->assertJson(['reason' => 'OVERLAP']);
        $this->at($this->owner)->postJson('/api/settings', ['settings' => ['delta_percent' => '20']])->assertForbidden();
    }

    public function test_things_keep_their_limits(): void
    {
        $this->at($this->owner)->postJson('/api/things/members', ['name' => 'ডা. নতুন', 'roles' => ['signer'], 'qualified' => true])->assertStatus(422)->assertJson(['reason' => 'DEGREES']);
        $id = $this->postJson('/api/things/members', ['name' => 'ডা. নতুন', 'roles' => ['signer'], 'qualified' => true, 'degrees' => 'MBBS', 'discount_limit' => '১০'])->assertCreated()->json('id');
        $this->assertSame('10', Member::find($id)->discount_limit);
        $this->postJson("/api/things/members/{$this->owner->id}", ['name' => 'x', 'roles' => ['reception']])->assertStatus(422)->assertJson(['reason' => 'LAST_OWNER']);
        $link = $this->postJson("/api/members/$id/invite")->assertOk()->json('link');
        $user = User::create(['hub_id' => 99999, 'name' => 'নতুন']);
        $this->flushSession()->actingAs($user)->get($link)->assertRedirect();
        $this->assertSame($user->id, Member::find($id)->user_id);
        $second = User::create(['hub_id' => 99998, 'name' => 'আরেকজন']);
        $this->actingAs($second)->get($link);
        $this->assertSame($user->id, Member::find($id)->user_id);
        $this->at($this->member(['reception']))->getJson('/api/things/members')->assertForbidden();
        // A price above the government's limit.
        Rule::create(['key' => 'price_cap', 'value' => ['cbc' => 30000], 'starts_on' => '2020-01-01']);
        $this->at($this->owner)->postJson('/api/prices', ['prices' => [['type' => 'test', 'id' => $this->oneTest('cbc')->id, 'amount' => 40000]]])->assertStatus(422)->assertJson(['reason' => 'PRICE_CAP']);
        // A test outside the licence.
        $this->postJson('/api/things/licences', ['kind' => 'dghs', 'ends_on' => now()->addYear()->format('Y-m-d'), 'categories' => ['pathology']])->assertCreated();
        $this->postJson('/api/things/tests', ['code' => 'ct-x', 'name' => 'CT', 'dept' => 'ct', 'kind' => 'imaging', 'minutes' => 10, 'run_days' => '1234567', 'licence_category' => 'ct', 'active' => true])->assertStatus(422)->assertJson(['reason' => 'LICENCE']);
    }

    public function test_the_counter_is_shared_with_pins(): void
    {
        [$a, $b] = [$this->member(['reception']), $this->member(['technologist'])];
        $this->at($a)->postJson('/api/lock')->assertOk();
        $this->getJson('/api/bills')->assertStatus(423);
        $this->postJson('/api/enter', ['member' => $b->id, 'pin' => '000000'])->assertStatus(422);
        $this->postJson('/api/enter', ['member' => $b->id, 'pin' => self::PIN])->assertOk()->assertJson(['desk' => 'samples']);
        $this->getJson('/api/rack')->assertOk();
        $this->postJson('/api/bills', $this->order_(['cbc']))->assertForbidden();
        // Not on a computer that is not a counter.
        $this->at($a, false)->withCookie('counter', 'none')->postJson('/api/enter', ['member' => $b->id, 'pin' => self::PIN])->assertForbidden();
    }

    public function test_old_patients_come_from_excel_and_go_back(): void
    {
        $sheet = Sheet::write(['রোগী' => [['নাম', 'মোবাইল', 'বয়স', 'লিঙ্গ'], ['করিম', '01711111111', '৪০', 'পুরুষ'], ['iwngv †eMg', '1722222222', '30', 'F'], ['ভুল', '123', '20', ''], ['', '01733333333', '', '']]]);
        $this->at($this->owner);
        $read = $this->post('/api/imports', ['kind' => 'patients', 'file' => UploadedFile::fake()->createWithContent('old.xlsx', $sheet)], ['Accept' => 'application/json'])->assertCreated()->assertJson(['guess' => ['name' => 0, 'phone' => 1, 'age' => 2, 'sex' => 3], 'count' => 4, 'bijoy' => true])->json();
        $this->postJson("/api/imports/{$read['id']}/run", ['map' => $read['guess'], 'bijoy' => true])->assertOk()->assertJson(['made' => 2, 'bad' => 2]);
        $this->assertSame(['রহিমা বেগম', '01722222222'], [Patient::latest('id')->first()->name, Patient::latest('id')->first()->phone]);
        $this->postJson("/api/imports/{$read['id']}/undo")->assertOk()->assertJson(['kept' => 0]);
        $this->assertSame(0, Patient::count());
    }

    public function test_the_connector_of_a_machine_can_only_hand_in(): void
    {
        $this->at($this->owner);
        $id = $this->postJson('/api/things/machines', ['name' => 'Analyser', 'dept' => 'hematology'])->assertCreated()->json('id');
        $code = $this->postJson("/api/machines/$id/pair")->assertOk()->json('code');
        Tenant::leave();
        $this->postJson('/machine/results', ['raw' => base64_encode('x')])->assertUnauthorized();
        $key = $this->postJson('/machine/pair', ['code' => $code])->assertOk()->json('key');
        $this->postJson('/machine/pair', ['code' => $code])->assertNotFound();
        $raw = "H|\\^&|||X\rP|1\rO|1|99999999999||^^^HGB\rR|1|^^^HGB|12.5|g/dL\rL|1\r";
        $this->withToken($key)->postJson('/machine/results', ['raw' => base64_encode($raw)])->assertOk()->assertJson(['new' => true]);
        $this->withToken($key)->postJson('/machine/results', ['raw' => base64_encode($raw)])->assertOk()->assertJson(['new' => false]);
        $this->withToken($key)->getJson('/machine/results')->assertStatus(405);
        $this->assertDatabaseHas('machine_results', ['machine_id' => $id, 'state' => 'unknown']);
    }
}
