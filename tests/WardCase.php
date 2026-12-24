<?php

namespace Tests;

use App\Models\Admission;
use App\Models\Bed;
use App\Models\Branch;
use App\Models\Item;
use App\Models\Member;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockDesk;
use App\Services\WardDesk;
use Illuminate\Support\Str;

/** A clinic with two beds, a nurse and a doctor. */
abstract class WardCase extends TestCase
{
    /** What a doctor writes when somebody goes home. Words of a demo. */
    protected const PAPER = ['way' => 'home', 'diagnosis' => 'Demo', 'treatment' => 'Demo care', 'medicines' => ['Demo tablet'], 'advice' => 'Demo'];

    protected Member $doctor;

    protected Member $nurse;

    protected function ward(): Member
    {
        $this->org();
        $owner = Member::firstOrFail();
        Bed::create(['ward' => 'সাধারণ', 'label' => 'W1', 'kind' => 'bed', 'rate' => 100000, 'col' => 1, 'row' => 1, 'state' => 'free', 'active' => true, 'branch_id' => Branch::firstOrFail()->id]);
        Bed::create(['ward' => 'সাধারণ', 'label' => 'C1', 'kind' => 'cabin', 'rate' => 300000, 'col' => 2, 'row' => 1, 'state' => 'free', 'active' => true, 'branch_id' => Branch::firstOrFail()->id]);
        $this->doctor = $this->registered('a');
        $this->nurse = $this->member(['nurse']);

        return $owner;
    }

    protected function registered(string $name): Member
    {
        return $this->member(['doctor'], ['name' => "Dr $name", 'bmdc_no' => "TEST-$name", 'bmdc_until' => now()->addYear()->format('Y-m-d')]);
    }

    protected function admitted(array $more = []): Admission
    {
        return app(WardDesk::class)->admit($more + ['uuid' => (string) Str::uuid(), 'patient' => ['name' => 'নমুনা রোগী', 'age' => '30', 'sex' => 'female', 'phone' => '01712345678', 'new_for_sure' => true], 'doctor_id' => $this->doctor->id, 'bed_id' => Bed::firstOrFail()->id, 'guardian' => 'নমুনা স্বজন', 'reason' => 'Demo reason', 'consents' => ['admission']], null);
    }

    protected function drug(string $name, bool $controlled, int $sell, ?string $ends = '2030-01-01', string $kind = 'drug'): Item
    {
        $item = Item::create(['name' => $name, 'kind' => $kind, 'unit' => 'pcs', 'sell' => $sell, 'controlled' => $controlled]);
        app(StockDesk::class)->buy(['uuid' => (string) Str::uuid(), 'supplier_id' => Supplier::firstOrCreate(['name' => 'Demo'])->id, 'day' => now()->format('Y-m-d'), 'lines' => [['item_id' => $item->id, 'lot' => 'L1', 'expires_on' => $ends, 'qty' => 10, 'cost' => 1000]]]);

        return $item;
    }

    protected function web(Member $member): static
    {
        return $this->actingAs(User::findOrFail($member->user_id))->withSession(['org_id' => $member->org_id]);
    }
}
