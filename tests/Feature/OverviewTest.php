<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Order;
use App\Models\User;
use App\Services\BillDesk;
use App\Services\Overview;
use App\Services\SampleDesk;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The page of the owner: F107 to F110. */
class OverviewTest extends TestCase
{
    use RefreshDatabase;

    private function web(Member $m): static
    {
        return $this->flushSession()->actingAs(User::findOrFail($m->user_id));
    }

    public function test_the_day_of_the_owner_counts_the_work_itself(): void
    {
        $this->org();
        $owner = Member::firstOrFail();
        $a = $this->bill(['cbc', 'cre']);
        app(BillDesk::class)->pay($a, ['uuid' => (string) Str::uuid(), 'method' => 'cash', 'amount' => 50000]);
        $this->receive($a);
        $this->bill(['lip'], ['practice' => true]);
        Order::where('bill_id', $a->id)->update(['promised_at' => now()->subHour()]);

        $x = $this->web($owner)->getJson('/api/overview/today')->assertOk()->json();
        $this->assertSame([1, 1], [$x['patients'], $x['bills']]);
        $this->assertSame(['count' => 2, 'late' => 2], $x['stuck']['received']);
        $this->assertSame([50000, 75000, 25000], [$x['money']['sum'], $x['money']['billed'], $x['money']['due']]);
        $this->assertContains('late', array_column($x['look'], 'kind'));
        $this->assertLessThanOrEqual(5, count($x['look']));

        // The day in words has sums and counts, and nobody's name or test.
        $text = $this->web($owner)->getJson('/api/overview/words')->assertOk()->json('text');
        $this->assertStringContainsString('৳৫০০', $text);
        foreach (['রহিমা', 'CBC', 'Creatinine', $a->no] as $no) {
            $this->assertStringNotContainsString($no, $text);
        }
        Tenant::org()->update(['settings' => ['whatsapp_share' => false] + (Tenant::org()->settings ?? [])]);
        $this->web($owner)->getJson('/api/overview/words')->assertForbidden();
    }

    public function test_who_may_read_what(): void
    {
        $this->org();
        $manager = $this->member(['manager']);
        $front = $this->member(['reception']);
        $this->assertArrayNotHasKey('money', $this->web($manager)->getJson('/api/overview/today')->assertOk()->json());
        $this->web($manager)->getJson('/api/overview/income?from=2026-01-01&to=2026-01-31&by=test')->assertForbidden();
        $this->web($front)->getJson('/api/overview/today')->assertForbidden();
        $this->web($this->signer())->getJson('/api/overview/quality')->assertOk();
    }

    public function test_time_quality_and_income(): void
    {
        $this->travelTo(now()->subYear()->setTime(10, 0));
        $org = $this->org();
        $this->bill(['cbc']);
        $this->travelBack();
        $org->update(['access' => ['ends_at' => now()->addYear()->timestamp] + $org->access, 'access_at' => now()]);
        $this->travelTo(now()->setTime(10, 0));
        $a = $this->bill(['cbc', 'cre']);
        $b = $this->bill(['cbc']);
        $s = $b->samples()->first();
        app(SampleDesk::class)->reject(app(SampleDesk::class)->take($s, true), 'clotted');
        // Forty minutes from bill to signature for one, promised in thirty.
        Order::where('bill_id', $a->id)->orderBy('id')->limit(1)->update(['state' => 'approved', 'entered_at' => now()->addMinutes(20), 'verified_at' => now()->addMinutes(25), 'approved_at' => now()->addMinutes(40), 'promised_at' => now()->addMinutes(30)]);
        Order::where('bill_id', $a->id)->orderByDesc('id')->limit(1)->update(['state' => 'approved', 'verified_at' => now()->addMinutes(10), 'approved_at' => now()->addMinutes(15), 'promised_at' => now()->addMinutes(30)]);
        $o = app(Overview::class);
        $day = now()->format('Y-m-d');
        $t = $o->times($day, $day);
        $this->assertSame([2, 1], [$t['count'], $t['kept']]);
        $this->assertSame(5, $t['stages']['sign']['minutes']);
        $this->assertSame(2, $t['hours'][10]);
        $q = $o->quality();
        $this->assertSame(1, end($q['months'])['samples']['x']);
        $this->assertSame(1, $q['why'][0]['count']);
        $i = $o->income($day, $day, 'test');
        $this->assertSame([115000, 40000], [$i['now']['sum'], $i['before']['sum']]);
        $this->assertSame([80000, 40000], [$i['rows'][0]['sum'], $i['rows'][0]['before']]);
        foreach (['dept', 'doctor', 'branch', 'hour'] as $by) {
            $this->assertSame(115000, array_sum(array_column($o->income($day, $day, $by)['rows'], 'sum')), $by);
        }

        // Another centre has none of it.
        Tenant::leave();
        $this->org('both', 'অন্য');
        $this->assertSame(0, $o->income($day, $day, 'test')['now']['sum']);
        $this->assertSame(0, $o->times($day, $day)['count']);
    }
}
