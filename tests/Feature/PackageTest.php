<?php

namespace Tests\Feature;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Machine;
use App\Services\Access;
use App\Services\BillDesk;
use App\Services\Channels;
use App\Support\Desks;
use App\Support\Platform;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Section 11: what a package has, what it does not have, and what never stops. */
class PackageTest extends TestCase
{
    use RefreshDatabase;

    private function package(array $change): void
    {
        $org = Tenant::org();
        $org->update(['access' => ['entitlements' => $change + self::ALL_ON] + $org->access]);
    }

    public function test_a_chamber_has_no_laboratory_but_old_reports_stay(): void
    {
        $org = $this->org();
        $this->package(['lab' => false, 'clinic' => false]);
        $names = fn () => array_column(Desks::of(Tenant::member(), $org->refresh()), 'key');
        $this->assertNotContains('delivery', $names());
        $this->assertContains('reception', $names());
        try {
            $this->bill(['cbc']);
            $this->fail('A bill for a test was made.');
        } catch (Refused $e) {
            $this->assertSame('PACKAGE', $e->reason);
        }
        $this->assertSame(0, Bill::count());

        $this->package([]);
        $this->bill(['cbc']);
        $this->package(['lab' => false]);
        $this->assertContains('delivery', $names());
    }

    public function test_branches_are_counted_but_places_that_only_collect_are_not(): void
    {
        $this->org();
        $this->actingAs(Tenant::member()->user);
        $this->package(['max_branches' => 1]);
        $new = ['name' => 'দ্বিতীয়', 'licence_address' => 'বানানো সড়ক', 'active' => true];
        $this->postJson('api/things/branches', $new)->assertStatus(402)->assertJsonPath('reason', 'PACKAGE');
        $id = $this->postJson('api/things/branches', $new + ['is_collection' => true])->assertCreated()->json('id');
        $this->postJson("api/things/branches/$id", $new + ['is_collection' => false])->assertStatus(402);
        $this->assertTrue(Branch::findOrFail($id)->is_collection);
        $this->package(['max_branches' => 2]);
        $this->postJson('api/things/branches', $new)->assertCreated();
        // A smaller package closes nothing, and the first branch can still be corrected.
        $this->package(['max_branches' => 1]);
        $this->postJson('api/things/branches/'.Branch::value('id'), ['name' => 'প্রধান', 'licence_address' => 'নতুন সড়ক', 'active' => true])->assertOk();
    }

    public function test_a_machine_is_connected_and_messages_go_by_themselves_only_with_that_part(): void
    {
        $org = $this->org();
        $this->actingAs(Tenant::member()->user);
        $machine = Machine::create(['name' => 'Demo', 'dept' => 'hematology']);
        Platform::put('channels', ['sms' => ['mode' => 'on', 'plans' => ['both' => ['on' => true]]]]);
        $this->assertTrue(Channels::open($org->refresh(), 'sms'));
        $this->package(['machines' => false, 'auto_messages' => false]);
        $this->postJson("api/machines/$machine->id/pair")->assertStatus(402);
        $this->assertFalse(Channels::open($org->refresh(), 'sms'));
        $this->assertTrue(Channels::open($org, 'share'));
        $this->package([]);
        $this->postJson("api/machines/$machine->id/pair")->assertOk();
    }

    public function test_too_many_bills_only_tell_the_owner(): void
    {
        $org = $this->org();
        $this->actingAs(Tenant::member()->user);
        $this->package(['bills_month' => 1]);
        $this->bill(['cbc']);
        $this->bill(['cbc']);
        $this->assertSame(['used' => 2, 'limit' => 1], Access::size($org->refresh()));
        $this->get('desk/reception')->assertInertia(fn ($p) => $p->where('work.access.over.used', 2));
        $this->actingAs($this->member(['reception'])->user);
        $this->get('desk/reception')->assertInertia(fn ($p) => $p->where('work.access.over', null));
    }
}
