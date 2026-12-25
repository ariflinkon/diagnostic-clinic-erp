<?php

namespace Tests\Feature;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Machine;
use App\Models\Message;
use App\Models\Org;
use App\Models\Rule;
use App\Models\Test as LabTest;
use App\Models\User;
use App\Services\Access;
use App\Services\Backup;
use App\Services\Channels;
use App\Services\Hub;
use App\Services\Messenger;
use App\Services\ReportDesk;
use App\Support\Brand;
use App\Support\Catalogue;
use App\Support\StoreFonts;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The website asks and changes; every call is signed. */
class SiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clinic.hub.secret' => 'test-secret']);
        Http::preventStrayRequests();
        Mail::fake();
        cache()->flush();
    }

    /** @param array<string, mixed> $data */
    private function site(string $name, array $data = [], ?string $secret = null, int $age = 0): TestResponse
    {
        $body = json_encode($data === [] ? (object) [] : $data);
        $time = (string) (time() - $age);
        $sign = $secret === null ? Hub::signature('site-to-tool', "/site/$name", $time, $body) : hash_hmac('sha256', 'x', $secret);

        return $this->call('POST', "/site/$name", [], [], [], ['HTTP_X-GX-Timestamp' => $time, 'HTTP_X-GX-Signature' => $sign, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    /** @param array<string, mixed> $data */
    private function change(string $name, array $data): TestResponse
    {
        return $this->site("admin/$name", $data + ['admin' => 7, 'reason' => 'A test of it', 'request' => (string) Str::uuid()]);
    }

    /** @param array<string, string> $modes */
    private function channels(array $modes): array
    {
        return collect(Channels::ALL)->mapWithKeys(fn ($c) => [$c => ['mode' => $modes[$c] ?? ($c === 'share' ? 'on' : 'off'), 'cost' => 35, 'plans' => collect(Channels::PLANS)->mapWithKeys(fn ($p) => [$p => ['on' => isset($modes[$c]) || $c === 'share', 'quota' => 2]])->all()]])->all();
    }

    #[Test]
    public function only_a_fresh_signature_of_the_website_is_answered(): void
    {
        $this->site('face')->assertOk()->assertJsonPath('name', 'ডায়াগনস্টিক ও ক্লিনিক');
        $this->site('face', [], 'other')->assertStatus(401);
        $this->site('face', [], null, 90)->assertStatus(401);
        $this->postJson('/site/admin/customers')->assertStatus(401);
        config(['clinic.hub.secret' => null]);
        $this->postJson('/site/face')->assertStatus(401);
    }

    #[Test]
    public function a_new_customer_answers_two_questions_and_gets_one_centre(): void
    {
        $who = ['user' => ['id' => 501, 'name' => 'Karim', 'email' => 'k@example.com', 'locale' => 'bn'], 'access' => null, 'locale' => 'bn'];
        foreach (['bn', 'en'] as $locale) {
            $asked = $this->site('setup', ['locale' => $locale] + $who)->assertJsonPath('ready', false)->json('fields');
            // The website asks for the company itself, and draws each option from its value and label.
            $this->assertSame(['kind'], array_column($asked, 'name'));
            $this->assertTrue(array_is_list($asked[0]['options']));
            $this->assertEqualsCanonicalizing(Org::KINDS, array_column($asked[0]['options'], 'value'));
            $this->assertCount(count(Org::KINDS), array_filter(array_column($asked[0]['options'], 'label')));
        }
        $this->site('setup/save', $who + ['answers' => ['company' => '', 'kind' => 'lab']])->assertStatus(422)->assertJsonValidationErrors('answers.company');
        foreach ([1, 2] as $_) {
            $this->site('setup/save', $who + ['answers' => ['company' => 'করিম ল্যাব', 'kind' => 'lab']])->assertOk();
        }
        $this->assertSame(1, Org::count());
        $this->assertSame('lab', Org::first()->kind);
        $this->site('setup', $who)->assertExactJson(['ready' => true]);
    }

    #[Test]
    public function signing_out_there_ends_the_sessions_here(): void
    {
        $u = User::create(['hub_id' => 77, 'name' => 'A']);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        $this->site('sign-out', ['user' => 77])->assertOk();
        $this->assertSame(0, DB::table('sessions')->count());
    }

    #[Test]
    public function the_name_and_pictures_come_from_the_administrator_and_a_script_does_not(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><script>alert(1)</script><a href="https://evil.example/x"><path d="M0 0h9v9z" onclick="x()"/></a></svg>';
        $r = $this->change('branding/save', ['name' => 'ল্যাব খাতা', 'name_en' => 'Lab Khata', 'pictures' => ['light' => base64_encode($svg)]])->assertOk()->assertJsonPath('before', null);
        $file = $this->get($r->json('pictures.light'))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringNotContainsStringIgnoringCase('script', $file->getContent());
        $this->assertStringNotContainsString('onclick', $file->getContent());
        $this->change('branding/save', ['name' => 'X', 'name_en' => 'X', 'pictures' => ['dark' => base64_encode('<?php echo 1;')]])->assertStatus(422);
        $this->assertSame('ল্যাব খাতা', Brand::now()['name']);
        $this->change('branding/save', ['name' => 'দ্বিতীয়', 'name_en' => 'Second'])->assertOk()->assertJsonPath('before.name_en', 'Lab Khata');
        $this->change('branding/back', [])->assertOk()->assertJsonPath('name_en', 'Lab Khata');
        $this->assertSame(['branding/save', 'branding/save', 'branding/back'], DB::table('platform_log')->orderBy('id')->pluck('action')->all());
        foreach (Brand::COLOURS as $c) {
            $this->assertDoesNotMatchRegularExpression('/^#(0+|f+)$/i', $c);
        }
    }

    #[Test]
    public function the_whole_look_is_chosen_and_unreadable_colours_are_refused(): void
    {
        $names = ['name' => 'ল্যাব খাতা', 'name_en' => 'Lab Khata'];
        $page = $this->site('admin/branding')->assertOk()->assertJsonPath('title', null)->assertJsonPath('font_en', 'own')->assertJsonCount(8, 'themes');
        $this->assertSame('', Brand::css());
        foreach ($page->json('themes') as $theme) {
            $this->change('branding/save', $names + ['main' => $theme['main'], 'accent' => $theme['accent']])->assertOk()->assertJsonPath('main', $theme['main']);
            preg_match_all('/--(wine|eosin):(#[0-9A-F]{6})/i', Brand::css(), $found, PREG_SET_ORDER);
            // The dark theme is reckoned from the same pair and can be read as well.
            if ($found !== []) {
                $this->assertGreaterThanOrEqual(6, Brand::contrast($found[2][2], '#16171A'));
                $this->assertGreaterThanOrEqual(4.5, Brand::contrast($found[3][2], '#ECE9EA'));
            }
        }
        foreach ([...$page->json('font_files.bn'), ...$page->json('font_files.en')] as $file) {
            $this->assertFileExists(public_path('brand-fonts/'.basename($file)));
        }
        $r = $this->change('branding/save', $names + ['title' => 'ল্যাব খাতা: রিপোর্ট', 'title_en' => null, 'main' => '#0f5c63', 'accent' => '#C9E6E8', 'font' => 'noto', 'font_en' => 'inter', 'pictures' => ['app' => base64_encode($this->png())]])->assertOk();
        $this->assertStringContainsString("--own-font:'Noto Sans Bengali','Inter'", Brand::css());
        $this->site('face')->assertJsonPath('title', 'ল্যাব খাতা: রিপোর্ট')->assertJsonPath('title_en', 'Lab Khata')->assertJsonPath('colours.main', '#0F5C63');
        $this->get('/app.webmanifest')->assertOk()->assertJsonPath('name', 'ল্যাব খাতা: রিপোর্ট')->assertJsonPath('icons.0.src', $r->json('pictures.app'));
        $this->get('/mark/0f5c63-c9e6e8.svg')->assertOk()->assertSee('#0f5c63', false)->assertDontSee('#6B1737', false);
        $this->change('branding/save', $names + ['main' => '#F7C9D3'])->assertStatus(422)->assertJsonPath('message', 'White letters cannot be read on this main colour. Choose a darker one.');
        $this->change('branding/save', $names + ['accent' => '#6B1737'])->assertStatus(422);
        $this->change('branding/save', $names + ['main' => '#1F3A5F'])->assertOk()->assertJsonPath('pictures.app', null)->assertJsonPath('font', 'noto');
        $this->change('branding/back', [])->assertOk()->assertJsonPath('main', '#0F5C63')->assertJsonPath('title', 'ল্যাব খাতা: রিপোর্ট');
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(16, 16));

        return (string) ob_get_clean();
    }

    #[Test]
    public function a_change_needs_a_reason_and_happens_once(): void
    {
        $this->site('admin/branding/save', ['admin' => 1, 'request' => (string) Str::uuid(), 'name' => 'A', 'name_en' => 'A'])->assertStatus(422);
        $once = ['request' => (string) Str::uuid(), 'name' => 'A', 'name_en' => 'A'];
        $this->change('branding/save', $once)->assertOk();
        $this->change('branding/save', $once)->assertStatus(409);
    }

    #[Test]
    public function fonts_that_could_carry_something_else_are_left_out(): void
    {
        $face = ['family' => 'Hind Siliguri', 'weight' => '400', 'range' => 'U+0980-09FF', 'file' => '/fonts/hind-400.woff2'];
        $this->site('fonts', ['text' => ['Hind Siliguri', "x'}body{display:none"], 'heads' => [], 'faces' => [$face, ['file' => 'https://evil.example/a.woff2'] + $face, ['weight' => '400;}*{color:red'] + $face]])->assertOk();
        $css = StoreFonts::css();
        $this->assertSame(1, substr_count($css, '@font-face'));
        $this->assertStringNotContainsString('evil', $css);
        $this->assertStringNotContainsString('display:none', $css);
        $this->assertNull(Brand::now()['fonts_css']);
        $this->change('branding/save', ['name' => 'A', 'name_en' => 'A', 'font' => 'store'])->assertOk();
        $this->get(Brand::now()['fonts_css'])->assertOk()->assertSee('Hind Siliguri', false);
    }

    #[Test]
    public function a_closed_channel_leaves_no_trace_and_refuses(): void
    {
        $org = $this->org();
        $me = Tenant::member();
        $this->actingAs($me->user);
        $all = $this->getJson('/api/settings')->assertOk()->json();
        $this->assertSame([], $all['channels']);
        $this->assertArrayNotHasKey('auto', $all['settings']);
        $this->postJson('/api/settings', ['settings' => ['auto' => ['channel' => 'sms', 'kinds' => ['receipt']]]])->assertStatus(403);
        try {
            Messenger::send('sms', 'receipt', '8801712345678', 'x', 'a:1');
            $this->fail('It was sent.');
        } catch (Refused $e) {
            $this->assertSame('CHANNEL_OFF', $e->reason);
        }
        // Even an old setting sends nothing once the channel is closed.
        $org->put('auto', ['channel' => 'sms', 'kinds' => ['receipt', 'ready']]);
        $this->bill(['cbc']);
        $this->assertSame(0, Message::count());
        $this->change('channels/save', ['channels' => $this->channels(['share' => 'off'])])->assertOk();
        $this->assertNull($this->getJson('/api/bills/'.Bill::first()->id)->assertOk()->json('share'));
        $this->assertFalse($this->getJson('/api/settings')->json('share'));
    }

    #[Test]
    public function messages_go_out_by_package_and_quota_and_say_nothing_about_health(): void
    {
        $this->change('channels/save', ['channels' => $this->channels(['sms' => 'on'])])->assertStatus(422);
        $carrier = ['url' => 'https://sms.example/send', 'method' => 'POST', 'fields' => 'to={to}&msg={text}&key={key}', 'ok' => 'OK', 'key' => 'very-secret'];
        $r = $this->change('channels/save', ['channels' => $this->channels(['sms' => 'on']), 'carriers' => ['sms' => $carrier]])->assertOk();
        $this->assertStringNotContainsString('very-secret', $r->getContent().DB::table('platform_log')->pluck('details')->implode('').DB::table('platform_settings')->pluck('value')->implode(''));
        $org = $this->org();
        $org->put('auto', ['channel' => 'sms', 'kinds' => ['receipt']]);
        Http::fake(['sms.example/*' => Http::response('OK 1')]);
        foreach ([1, 2, 3] as $_) {
            $this->bill(['hiv', 'cbc']);
        }
        $this->assertSame(['waiting', 'waiting', 'refused'], Message::orderBy('id')->pluck('state')->all());
        $this->assertSame(2, Messenger::flush());
        Http::assertSentCount(2);
        Http::assertSent(function ($q) {
            foreach (LabTest::pluck('name')->merge(['HIV', 'CBC', 'রহিমা']) as $word) {
                $this->assertStringNotContainsStringIgnoringCase($word, preg_replace('~/r/\S+~', '', $q['msg']));
            }

            return $q['key'] === 'very-secret' && $q['to'] === '8801712345678';
        });
        $this->assertSame(0, Messenger::flush());
        $row = $this->site('admin/report', ['month' => now()->format('Y-m')])->json('rows.0');
        $this->assertSame([2, 'sms', 0], [$row['messages'], $row['channel'], $row['failed']]);
        $this->assertGreaterThan(0, $row['cost']);
        $this->assertStringNotContainsString('1712345678', json_encode($row));
    }

    #[Test]
    public function a_channel_on_trial_reaches_nobody(): void
    {
        $this->change('channels/save', ['channels' => $this->channels(['whatsapp' => 'test'])])->assertOk();
        $org = $this->org();
        $org->put('auto', ['channel' => 'whatsapp', 'kinds' => ['receipt']]);
        $this->bill(['cbc']);
        Http::fake();
        Messenger::flush();
        Http::assertNothingSent();
        $this->assertSame(1, $this->site('admin/report', [])->json('rows.0.test'));
    }

    #[Test]
    public function an_administrator_sees_centres_but_no_patient(): void
    {
        $org = $this->org();
        $this->receive($bill = $this->bill(['cbc']));
        $text = $this->site('admin/overview')->assertOk()->getContent().$this->site('admin/customers', ['search' => 'নমুনা'])->assertJsonPath('total', 1)->assertJsonPath('items.0.usage.bills.used', 1)->getContent();
        $this->change('customer/logs', ['company' => $org->id])->assertStatus(403);
        $this->actingAs(Tenant::member()->user)->postJson('/api/support', ['on' => true])->assertOk();
        $look = $this->change('customer/logs', ['company' => $org->id])->assertOk();
        $this->assertStringContainsString($bill->no, $look->getContent());
        foreach (['রহিমা', '1712345678', 'CBC', 'Hemoglobin'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $text.$look->getContent());
        }
        $this->getJson('/api/support')->assertJsonPath('past.0.looked', 1);
        $this->travel(25)->hours();
        $this->change('customer/logs', ['company' => $org->id])->assertStatus(403);
    }

    #[Test]
    public function a_suspended_centre_makes_no_new_bill(): void
    {
        $org = $this->org();
        $this->change('customer/suspend', ['company' => $org->id, 'suspend' => true])->assertOk()->assertJsonPath('state', 'suspended');
        $this->assertSame('ended', Access::of($org->refresh())['state']);
        $this->change('customer/suspend', ['company' => $org->id, 'suspend' => false])->assertJsonPath('state', 'active');
    }

    #[Test]
    public function a_dated_rule_is_announced_first_and_then_holds(): void
    {
        $this->org();
        $save = fn (array $rule) => $this->change('settings/save', ['settings' => ['rule' => $rule + ['source' => 'Gazette of a test', 'note' => 'CBC-এর সর্বোচ্চ দাম']]]);
        $save(['key' => 'price_cap', 'value' => ['cbc' => 30000], 'starts_on' => now()->subDay()->format('Y-m-d')])->assertStatus(422);
        $save(['key' => 'price_cap', 'value' => ['nothing' => 30000], 'starts_on' => now()->addDays(20)->format('Y-m-d')])->assertStatus(422);
        $save(['key' => 'price_cap', 'value' => ['cbc' => 30000], 'starts_on' => now()->addDays(20)->format('Y-m-d')])->assertOk();
        $this->assertSame('rule', $this->actingAs(Tenant::member()->user)->getJson('/api/law')->json('ending.0.kind'));
        $this->assertSame(40000, $this->bill(['cbc'])->net);
        $this->travel(20)->days();
        $this->assertSame(30000, $this->bill(['cbc'])->net);
        $this->assertSame(1, Rule::count());
    }

    #[Test]
    public function a_test_added_for_everybody_can_be_installed(): void
    {
        $this->org();
        $test = ['code' => 'zz-new', 'name' => 'New Test', 'dept' => 'biochemistry', 'specimen' => 'Serum', 'tube' => array_key_first(Catalogue::TUBES), 'minutes' => 60, 'fields' => [['code' => 'ZZ', 'name' => 'ZZ', 'unit' => 'mg/dL', 'kind' => 'number', 'decimals' => 1]]];
        isset(Catalogue::DEPTS[$test['dept']]) || $test['dept'] = array_key_first(Catalogue::DEPTS);
        $this->change('settings/save', ['settings' => ['tests' => [['code' => 'cbc'] + $test]]])->assertStatus(422);
        $this->change('settings/save', ['settings' => ['tests' => [$test], 'machines' => [['name' => 'Demo 3-part', 'source' => 'Manual p. 9', 'map' => ['WBC' => 'WBC']]]]])->assertOk();
        Catalogue::install(['zz-new']);
        $this->assertSame('ZZ', $this->oneTest('zz-new')->fields()->first()->code);
        $m = Machine::create(['name' => 'M', 'dept' => 'haematology', 'test_ids' => []]);
        $this->actingAs(Tenant::member()->user)->postJson("/api/machines/$m->id/map", ['key' => 'demo-3-part'])->assertJsonPath('codes', 1);
        $this->assertSame(['WBC' => ['field' => 'WBC']], $m->refresh()->map);
    }

    /** 35 */
    #[Test]
    public function a_backup_comes_back_exactly_and_a_damaged_one_changes_nothing(): void
    {
        Storage::fake('local');
        Storage::fake('second');
        config(['clinic.backup.key' => base64_encode(random_bytes(32)), 'clinic.backup.disk' => 'local', 'clinic.copy.disk' => 'second']);
        $org = $this->org();
        $signer = $this->signer();
        $this->receive($bill = $this->bill(['cre']));
        $this->range('CREA', 'cre', ['low' => '0.5', 'high' => '1.2']);
        $order = $this->verified($bill, 'cre', ['CREA' => '1.0']);
        $this->as($signer);
        app(ReportDesk::class)->approve($order, self::PIN);
        $all = fn () => collect(['entries', 'entry_lines', 'reports', 'patients', 'bills', 'events'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()])->all();
        $before = $all();
        $name = Backup::run();
        $raw = Storage::disk('local')->get($name);
        $this->assertStringNotContainsString('orgs', $raw);
        Storage::disk('second')->assertExists($name);

        // Damaged, cut short or with another key: nothing is touched.
        foreach ([substr($raw, 0, -40), substr_replace($raw, 'XXXX', intdiv(strlen($raw), 2), 4)] as $i => $bad) {
            Storage::disk('local')->put("backups/bad$i.bak", $bad);
            try {
                Backup::restore("backups/bad$i.bak", true);
                $this->fail('A damaged backup was taken.');
            } catch (\RuntimeException) {
                $this->assertSame($before, $all());
            }
        }
        try {
            Backup::restore($name);
            $this->fail('It went into a database that is not empty.');
        } catch (\RuntimeException) {
        }

        DB::statement('set foreign_key_checks=0');
        foreach (['entries', 'entry_lines', 'reports', 'patients', 'bills', 'orders', 'orgs'] as $t) {
            DB::table($t)->delete();
        }
        DB::statement('set foreign_key_checks=1');
        Tenant::leave();
        $this->assertGreaterThan(100, Backup::restore($name, false, 'second'));
        $this->assertSame($before, $all());
        $this->assertSame([], Backup::prove());
        DB::table('entries')->limit(1)->update(['hash' => str_repeat('0', 64)]);
        $this->assertNotSame([], Backup::prove());
    }
}
