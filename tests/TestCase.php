<?php

namespace Tests;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Counter;
use App\Models\Member;
use App\Models\Order;
use App\Models\Org;
use App\Models\Range;
use App\Models\Test;
use App\Models\TestField;
use App\Models\User;
use App\Services\BillDesk;
use App\Services\LabDesk;
use App\Services\OrgSetup;
use App\Services\Pins;
use App\Services\PriceList;
use App\Services\SampleDesk;
use App\Support\Catalogue;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected const PIN = '274951';

    private static int $hub = 0;

    protected function tearDown(): void
    {
        Tenant::leave();
        parent::tearDown();
    }

    /** A request finds its organisation by itself, as it must on a server; the test goes on in its own afterwards. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $before = Tenant::known() ? [Tenant::org(), Tenant::member()] : null;
        Tenant::leave();
        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            $before === null ? Tenant::leave() : Tenant::enter(...$before);
        }
    }

    /** A person at the paired computer of the first counter, as the browser sees it. */
    protected function at(Member $member, bool $paired = true): static
    {
        $this->flushSession();
        $this->withCredentials()->actingAs(User::findOrFail($member->user_id));
        if ($paired) {
            Tenant::run(Org::findOrFail($member->org_id), fn () => Counter::firstOrFail()->update(['device_hash' => hash('sha256', 'key'.$member->org_id)]));
            $this->withCookie('counter', 'key'.$member->org_id);
        }

        return $this;
    }

    /** What the licence of the largest package says. */
    protected const ALL_ON = ['chamber' => true, 'lab' => true, 'clinic' => true, 'bills_month' => 20000, 'max_branches' => 5, 'machines' => true, 'auto_messages' => true, 'reading_ai' => false];

    /** An organisation with the prices of section 14, and its owner at work. */
    protected function org(string $kind = 'both', string $name = 'নমুনা ডায়াগনস্টিক'): Org
    {
        $user = User::create(['hub_id' => ++self::$hub + 1000, 'name' => 'Owner '.self::$hub, 'email' => 'owner'.self::$hub.'@example.com']);
        $org = app(OrgSetup::class)->create($user, $name, $kind);
        $org->update(['access' => ['status' => 'active', 'active' => true, 'plan' => 'both-l', 'ends_at' => now()->addYear()->timestamp, 'entitlements' => self::ALL_ON], 'access_at' => now(), 'setup_done_at' => now()]);
        Tenant::enter($org);
        Tenant::enter($org, Member::firstOrFail());
        Catalogue::install();
        foreach (['cbc' => 40000, 'lip' => 100000, 'cre' => 35000, 'usg-wa' => 120000, 'usg-preg' => 120000, 'hiv' => 60000, 'bg' => 20000, 'tp' => 50000, 'ca' => 40000, 'esr' => 20000] as $code => $amount) {
            PriceList::set('test', $this->oneTest($code)->id, $amount);
        }

        return $org;
    }

    /** @param array<string, mixed> $more */
    protected function member(array $roles, array $more = []): Member
    {
        $user = User::create(['hub_id' => ++self::$hub + 1000, 'name' => implode('-', $roles).self::$hub]);
        $member = Member::create($more + ['user_id' => $user->id, 'name' => $user->name, 'roles' => $roles, 'discount_limit' => '10']);
        Pins::set($member, self::PIN);

        return $member;
    }

    protected function signer(array $more = []): Member
    {
        return $this->member(['signer'], $more + ['qualified' => true, 'bmdc_no' => 'TEST-1', 'bmdc_until' => now()->addYear()->format('Y-m-d'), 'title' => 'Consultant Pathologist', 'degrees' => 'MBBS (demo)', 'sees_secret' => true]);
    }

    protected function as(Member $member): void
    {
        Tenant::enter(Org::findOrFail($member->org_id), $member);
    }

    protected function oneTest(string $code): Test
    {
        return Test::where('code', $code)->firstOrFail();
    }

    protected function field(string $code, string $test): TestField
    {
        return TestField::where('test_id', $this->oneTest($test)->id)->where('code', $code)->firstOrFail();
    }

    /** @param list<string> $codes @param array<string, mixed> $more */
    protected function bill(array $codes, array $more = []): Bill
    {
        $data = $more + ['uuid' => (string) Str::uuid(), 'items' => array_map(fn ($c) => ['type' => 'test', 'id' => $this->oneTest($c)->id], $codes)];
        isset($data['patient_id']) || $data += ['patient' => ['name' => 'রহিমা বেগম', 'phone' => '01712345678', 'age' => '34', 'sex' => 'female', 'new_for_sure' => true]];

        return app(BillDesk::class)->create(Counter::firstOrFail(), $data);
    }

    /** Takes and receives every sample of a bill. */
    protected function receive(Bill $bill): void
    {
        foreach ($bill->samples()->where('state', 'waiting')->get() as $sample) {
            app(SampleDesk::class)->receive(app(SampleDesk::class)->take($sample, true));
        }
    }

    protected function order(Bill $bill, string $code): Order
    {
        return Order::where('bill_id', $bill->id)->where('test_id', $this->oneTest($code)->id)->with(['test', 'sample', 'bill', 'patient'])->firstOrFail();
    }

    /** Only for tests, never for patients. */
    protected function range(string $field, string $test, array $limits): Range
    {
        $owner = Tenant::member();

        return Range::create($limits + ['field_id' => $this->field($field, $test)->id, 'source' => 'Test', 'starts_on' => '2020-01-01', 'proposed_by' => $owner->id, 'approved_by' => $owner->id, 'approved_at' => now()]);
    }

    protected function verified(Bill $bill, string $code, array $values): Order
    {
        $lab = app(LabDesk::class);

        return $lab->verify($lab->enter($this->order($bill, $code), $values))->load(['test', 'sample', 'bill', 'patient']);
    }

    protected function refused(string $reason, callable $work): Refused
    {
        try {
            $work();
        } catch (Refused $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());

            return $e;
        }
        $this->fail("Not refused, but $reason was expected.");
    }
}
