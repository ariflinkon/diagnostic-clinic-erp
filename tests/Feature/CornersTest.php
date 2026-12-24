<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Branch;
use App\Models\HomeVisit;
use App\Models\Machine;
use App\Models\MachineResult;
use App\Models\Member;
use App\Models\Message;
use App\Models\Org;
use App\Models\Patient;
use App\Models\ReferralRule;
use App\Models\Referrer;
use App\Models\Report;
use App\Models\Rule;
use App\Models\Test;
use App\Models\User;
use App\Services\Carrier;
use App\Services\Channels;
use App\Services\Hub;
use App\Services\Messenger;
use App\Services\PatientDesk;
use App\Services\PriceList;
use App\Services\ReportDesk;
use App\Support\Sheet;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** What is used less often than a desk, but must work the day it is needed. */
class CornersTest extends TestCase
{
    use RefreshDatabase;

    private Org $org;

    private Member $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->travelTo(now()->setTime(11, 0));
        $this->org = $this->org();
        $this->owner = Tenant::member();
    }

    public function test_signing_in_and_out_goes_through_the_website(): void
    {
        $to = $this->get('/login')->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/tools/'.config('clinic.code').'/open?state=', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->get('/sso?state=another&code=x')->assertForbidden();
        $this->get('/login');
        $state = session('sso_state');
        Http::fake(['*/session' => Http::response(['user' => ['id' => $this->owner->user->hub_id, 'name' => 'মালিক', 'locale' => 'bn', 'two_factor' => true], 'access' => ['status' => 'active', 'active' => true, 'plan' => 'both-s', 'ends_at' => now()->addMonth()->timestamp, 'entitlements' => self::ALL_ON]])]);
        $this->get("/sso?state=$state&code=once")->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->owner->user);
        $this->assertSame('both-s', $this->org->refresh()->access['plan']);
        $this->assertTrue($this->owner->user->refresh()->two_factor);
        $this->get('/')->assertRedirect();
        $this->assertStringContainsString('/close?', $this->post('/logout')->assertRedirect()->headers->get('Location'));
        $this->assertGuest();
    }

    public function test_somebody_without_a_centre_is_sent_to_make_one_and_an_invited_one_joins(): void
    {
        $member = Member::create(['name' => 'নতুন', 'roles' => ['reception']]);
        $join = $this->at($this->owner)->postJson("/api/members/$member->id/invite")->assertOk()->json('link');
        $this->flushSession();
        auth()->logout();
        $this->get(parse_url($join, PHP_URL_PATH))->assertRedirect(route('login'));
        $this->get('/login');
        Http::fake(['*/session' => Http::response(['user' => ['id' => 99001, 'name' => 'নতুন জন'], 'access' => null])]);
        $this->get('/sso?state='.session('sso_state').'&code=once')->assertRedirect(route('home'));
        $this->assertSame(99001, $member->refresh()->user->hub_id);
        $this->flushSession();
        $this->actingAs(User::create(['hub_id' => 99002, 'name' => 'অচেনা']))->get('/login')->assertRedirect(Hub::startUrl());
    }

    public function test_the_television_the_prices_and_their_sounds(): void
    {
        $set = $this->at($this->owner)->getJson('/api/settings')->assertOk()->json('branches.0');
        [$tv, $fees] = [parse_url($set['tv'], PHP_URL_PATH), parse_url($set['fees'], PHP_URL_PATH)];
        $this->post('/api/sound', ['name' => 'token', 'file' => UploadedFile::fake()->createWithContent('a.mp3', 'no sound at all')], ['Accept' => 'application/json'])->assertStatus(422);
        $mp3 = "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x00".str_repeat("\x00", 413), 4);
        $this->post('/api/sound', ['name' => 'token', 'file' => UploadedFile::fake()->createWithContent('a.mp3', $mp3)], ['Accept' => 'application/json'])->assertOk()->assertJson(['sounds' => ['token']]);
        $this->flushSession();
        auth()->logout();
        $this->assertSame($mp3, $this->get("$tv/sound/token")->assertOk()->assertHeader('Content-Type', 'audio/mpeg')->getContent());
        $this->get("$tv/sound/1")->assertNotFound();
        $this->get($fees)->assertOk()->assertSee('Complete Blood Count')->assertSee('৪০০');
        $this->get('/fees/not-a-key')->assertNotFound();
        $this->at($this->owner)->postJson('/api/sound', ['name' => 'token', 'remove' => true])->assertOk()->assertJson(['sounds' => []]);
    }

    public function test_a_result_of_a_machine_waits_for_a_person(): void
    {
        $this->receive($bill = $this->bill(['cbc']));
        $machine = Machine::create(['name' => 'Analyser', 'dept' => 'hematology', 'map' => ['HGB' => ['field' => 'HGB']]]);
        $tech = $this->member(['technologist']);
        $say = fn (string $id, string $value) => base64_encode("H|\\^&|||X\rP|1\rO|1|$id||^^^CBC\rR|1|^^^HGB|$value|g/dL\rL|1\r");
        $http = $this->at($tech);
        $http->postJson("/api/machines/$machine->id/message", ['raw' => '***'])->assertStatus(422);
        $http->postJson("/api/machines/$machine->id/message", ['raw' => $say($bill->samples()->value('barcode'), '12.5')])->assertOk()->assertJson(['new' => true, 'error' => null]);
        $http->postJson("/api/machines/$machine->id/message", ['raw' => $say('99999999999', '7.1')])->assertOk();
        $rows = $http->getJson('/api/machine-results')->assertOk()->assertJsonCount(2)->json();
        $this->assertSame('received', $this->order($bill, 'cbc')->state, 'nothing goes into a report by itself');
        $http->postJson('/api/machine-results/'.collect($rows)->firstWhere('state', 'waiting')['id'].'/accept')->assertOk();
        $this->assertSame('machine', $this->order($bill, 'cbc')->results()->where('current', true)->first()->source);
        $http->postJson('/api/machine-results/'.collect($rows)->firstWhere('state', 'unknown')['id'].'/dismiss')->assertOk();
        $this->assertSame(0, MachineResult::whereIn('state', ['waiting', 'unknown'])->count());
        $http->getJson('/api/machine-results')->assertJsonCount(0);
        $this->at($this->member(['reception']))->getJson('/api/machine-results')->assertForbidden();
    }

    public function test_a_new_link_closes_the_old_one_and_who_has_an_old_paper_is_told(): void
    {
        $signer = $this->signer();
        $this->range('CREA', 'cre', ['low' => '0.6', 'high' => '1.2']);
        $this->receive($bill = $this->bill(['cre']));
        $order = $this->verified($bill, 'cre', ['CREA' => '1.0']);
        $this->as($signer);
        $desk = app(ReportDesk::class);
        $desk->deliver($desk->signed($desk->approve($order, self::PIN)), 'ভাই');
        $old = '/r/'.$bill->refresh()->link_token;
        $this->get($old)->assertOk();
        $front = $this->member(['reception']);
        $code = $this->at($front)->postJson("/api/bills/$bill->id/link")->assertOk()->json('code');
        $this->get($old)->assertNotFound();
        $this->post('/r/'.$bill->refresh()->link_token, ['last4' => '5678', 'code' => $code])->assertRedirect();
        $this->at($front)->postJson("/api/bills/$bill->id/link", ['close' => true])->assertOk();
        $this->get('/r/'.$bill->link_token)->assertNotFound();
        $this->as($signer);
        $this->at($front)->getJson('/api/to-tell')->assertOk()->assertJsonCount(0);
        $desk->correct(Report::sole(), ['CREA' => '1.1'], 'আবার দেখে ঠিক করা হলো', self::PIN);
        $row = $this->at($front)->getJson('/api/to-tell')->assertOk()->assertJsonCount(1)->json(0);
        $this->assertSame('ভাই', $row['taken_by']);
        $this->postJson("/api/to-tell/{$row['id']}")->assertOk();
        $this->getJson('/api/to-tell')->assertJsonCount(0);
    }

    public function test_tests_and_prices_come_from_excel(): void
    {
        $this->at($this->owner);
        $run = function (string $kind, array $rows): array {
            $file = UploadedFile::fake()->createWithContent('x.xlsx', Sheet::write(['a' => $rows]));
            $read = $this->post('/api/imports', ['kind' => $kind, 'file' => $file], ['Accept' => 'application/json'])->assertCreated()->json();

            return [$read['id'], $this->postJson("/api/imports/{$read['id']}/run", ['map' => $read['guess'], 'bijoy' => false])->assertOk()->json()];
        };
        [$id, $r] = $run('tests', [['Code', 'Name', 'Department', 'Minutes', 'Price'], ['xyz', 'Special Test', 'Biochemistry', '60', '৫৫০'], ['cbc', 'Again', 'Biochemistry', '60', '100'], ['q1', 'Nowhere', 'No such', '60', '1']]);
        $this->assertSame([1, 2], [$r['made'], $r['bad']]);
        $this->assertSame(55000, PriceList::of('test', Test::where('code', 'xyz')->value('id')));
        [, $r] = $run('prices', [['Code', 'Price'], ['xyz', '600'], ['nothing', '5']]);
        $this->assertSame([1, 1], [$r['made'], $r['bad']]);
        $this->postJson("/api/imports/$id/undo")->assertOk();
        $this->assertNull(Test::where('code', 'xyz')->first());
        $this->getJson('/api/imports')->assertOk()->assertJsonCount(2);
    }

    public function test_a_sample_at_home_only_after_the_warning(): void
    {
        Rule::create(['key' => 'home_collection', 'value' => ['allowed' => true, 'warning' => true], 'starts_on' => now()->format('Y-m-d'), 'source' => 'test']);
        $bill = $this->bill(['cbc']);
        $this->at($this->owner)->postJson('/api/settings', ['settings' => ['home_collection' => true]])->assertStatus(409);
        $this->postJson('/api/settings', ['settings' => ['home_collection' => true], 'warning_read' => true])->assertOk();
        $tech = $this->member(['technologist']);
        $this->at($this->owner)->postJson("/api/bills/$bill->id/home", ['address' => 'নমুনা সড়ক', 'at' => now()->addDay()->toDateTimeString(), 'member_id' => $tech->id])->assertOk();
        $row = $this->at($tech)->getJson('/api/homes')->assertOk()->assertJsonPath('on', true)->json('rows.0');
        $this->assertSame('নমুনা সড়ক', $row['address']);
        $this->postJson("/api/homes/{$row['id']}", ['state' => 'done'])->assertOk();
        $this->assertSame('done', HomeVisit::sole()->state);
        $this->getJson('/api/homes')->assertJsonCount(0, 'rows');
    }

    public function test_what_a_sender_would_get_can_go_to_the_patient_and_joined_patients_part_again(): void
    {
        $this->org->put('referral', true);
        $who = Referrer::create(['name' => 'Dr Sender', 'kind' => 'doctor']);
        ReferralRule::create(['percent' => '20', 'active' => true]);
        $this->at($this->owner)->postJson('/api/gift', ['referrer_id' => $who->id, 'items' => [['type' => 'test', 'id' => $this->oneTest('cbc')->id]]])->assertOk()->assertJson(['amount' => 8000]);
        $a = $this->bill(['cbc'])->patient;
        $b = $this->bill(['cre'], ['patient' => ['name' => 'রহিমা', 'phone' => '01712345678', 'age' => '34', 'sex' => 'female', 'new_for_sure' => true]])->patient;
        app(PatientDesk::class)->merge($a, $b);
        $this->assertSame(2, Bill::where('patient_id', $a->id)->count());
        $this->postJson("/api/patients/$b->id/separate")->assertOk();
        $this->assertSame([1, null], [Bill::where('patient_id', $b->id)->count(), Patient::find($b->id)->merged_into]);
    }

    public function test_the_owner_looks_at_time_and_income_from_every_side(): void
    {
        $this->bill(['cbc', 'usg-wa']);
        $day = now()->format('Y-m-d');
        $this->at($this->owner);
        foreach (['test', 'dept', 'doctor', 'branch', 'hour'] as $by) {
            $this->getJson("/api/overview/income?from=$day&to=$day&by=$by")->assertOk()->assertJsonPath('now.sum', 160000)->assertJsonPath('now.patients', 1);
        }
        $this->getJson("/api/overview/income?from=$day&to=$day&by=name")->assertStatus(422);
        $this->getJson("/api/overview/times?from=$day&to=$day")->assertOk()->assertJsonPath('count', 0);
        $this->getJson('/api/money/here')->assertOk()->assertJson(['in' => null]);
        $this->postJson('/api/money/here')->assertOk();
        $this->assertNotNull($this->getJson('/api/money/here')->json('in'));
    }

    public function test_diseases_and_reports_leave_as_files(): void
    {
        $signer = $this->signer();
        $test = $this->oneTest('ns1');
        PriceList::set('test', $test->id, 50000);
        $this->org->put('notifiable', [['disease' => 'Dengue', 'test_ids' => [$test->id]]]);
        $this->receive($bill = $this->bill(['ns1']));
        $order = $this->verified($bill, 'ns1', [$test->fields->first()->code => 'Positive']);
        $this->as($signer);
        app(ReportDesk::class)->approve($order, self::PIN);
        $day = now()->format('Y-m-d');
        $rows = Sheet::read($this->tempFile($this->at($this->owner)->get("/api/law/found/sheet?day=$day")->assertOk()->getContent()), 'x.xlsx');
        $this->assertStringContainsString('Dengue', json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString($bill->no, json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->assertStringStartsWith('PK', $this->get("/api/export/reports?from=$day&to=$day&page=1")->assertOk()->getContent());
        $this->getJson("/api/export/reports?from=$day&to=$day&page=2")->assertNotFound();
        $this->at($this->member(['reception']))->get("/api/law/found/sheet?day=$day")->assertForbidden();
    }

    private function tempFile(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $bytes);

        return $path;
    }

    public function test_the_owner_ends_the_look_of_the_support(): void
    {
        $this->at($this->owner)->postJson('/api/support', ['on' => true])->assertOk();
        $this->assertNotNull($this->getJson('/api/support')->json('until'));
        $this->postJson('/api/support', ['on' => false])->assertOk();
        $this->assertNull($this->getJson('/api/support')->json('until'));
        $this->at($this->member(['manager']))->postJson('/api/support', ['on' => true])->assertStatus(403);
    }

    public function test_carriers_of_messages(): void
    {
        $this->assertSame(['failed', 'NOT_SET'], Carrier::send('whatsapp', '8801000000000', 'x'), 'nothing is said to be sent without an account');
        Carrier::save('whatsapp', ['phone_id' => '123', 'template' => 'notice', 'language' => 'bn', 'key' => 'secret']);
        Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['messages' => [['id' => 'wamid']]])->push(['error' => []], 400)->push('', 500)]);
        $this->assertSame([['sent', null], ['failed', 'REFUSED'], ['failed', 'SILENT']], array_map(fn () => Carrier::send('whatsapp', '8801000000000', "এক\nদুই"), range(1, 3)));
        Http::assertSent(fn ($r) => $r['to'] === '8801000000000' && $r['template']['components'][0]['parameters'][0]['text'] === 'এক · দুই');
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'a@example.com']);
        $this->assertSame(['sent', null], Carrier::send('email', 'b@example.com', 'লেখা'));
    }

    public function test_what_is_owed_is_reminded_once_after_three_days(): void
    {
        Carrier::save('sms', ['url' => 'https://sms.example/x', 'method' => 'POST', 'fields' => 'to={to}&m={text}', 'ok' => 'OK', 'key' => 'k']);
        $this->org->put('auto', ['channel' => 'sms', 'kinds' => ['due']]);
        $body = json_encode(['admin' => 7, 'reason' => 'A test of it', 'request' => (string) Str::uuid(), 'channels' => collect(Channels::ALL)->mapWithKeys(fn ($c) => [$c => ['mode' => in_array($c, ['sms', 'share'], true) ? 'on' : 'off', 'cost' => 35, 'plans' => collect(Channels::PLANS)->mapWithKeys(fn ($p) => [$p => ['on' => in_array($c, ['sms', 'share'], true), 'quota' => 9]])->all()]])->all()]);
        config(['clinic.hub.secret' => 'test-secret']);
        $time = (string) time();
        $this->call('POST', '/site/admin/channels/save', [], [], [], ['HTTP_X-GX-Timestamp' => $time, 'HTTP_X-GX-Signature' => Hub::signature('site-to-tool', '/site/admin/channels/save', $time, $body), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body)->assertOk();
        $this->bill(['cbc']);
        $this->travelTo(now()->addDays(3)->setTime(10, 5));
        Messenger::dues();
        Messenger::dues();
        $this->assertSame(1, Message::where('kind', 'due')->count());
        $this->assertStringNotContainsString('Blood', Message::sole()->text);
    }

    public function test_the_set_up_puts_tests_in_and_ends(): void
    {
        Tenant::org()->update(['setup_done_at' => null]);
        $this->at($this->owner)->get('/')->assertRedirect(route('setup'));
        $this->postJson('/api/setup/tests', ['codes' => ['cbc', 'cre']])->assertOk();
        $this->postJson('/api/setup/done')->assertOk();
        $this->assertStringContainsString('/desk/', $this->get('/')->headers->get('Location'));
        $this->assertSame(1, Branch::count());
    }

    public function test_the_connector_asks_which_version_is_new(): void
    {
        $this->getJson('/machine/version')->assertOk()->assertJsonStructure(['version']);
    }
}
