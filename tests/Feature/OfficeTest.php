<?php

namespace Tests\Feature;

use App\Domain\Money;
use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Counter;
use App\Models\Item;
use App\Models\Licence;
use App\Models\Lot;
use App\Models\Member;
use App\Models\Order;
use App\Models\Partner;
use App\Models\Patient;
use App\Models\ReferralFee;
use App\Models\ReferralRule;
use App\Models\Referrer;
use App\Models\Rule;
use App\Models\StaffJob;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Models\Test;
use App\Models\TestItem;
use App\Models\User;
use App\Models\Wish;
use App\Services\BillDesk;
use App\Services\Books;
use App\Services\LabDesk;
use App\Services\Ledger;
use App\Services\PriceList;
use App\Services\SampleDesk;
use App\Services\StockDesk;
use App\Services\Worth;
use App\Support\Sheet;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Step 5: stock, senders, books and law. */
class OfficeTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsMember(Member $member): static
    {
        Tenant::leave();
        $this->withCredentials()->actingAs(User::findOrFail($member->user_id));
        $this->as($member);

        return $this;
    }

    private function take(Bill $bill): void
    {
        foreach ($bill->samples()->where('state', 'waiting')->get() as $sample) {
            app(SampleDesk::class)->take($sample, true);
        }
    }

    private function results(Order $order, array $values = ['HGB' => '12.5']): void
    {
        $this->receive($order->bill);
        app(LabDesk::class)->enter($this->order($order->bill, $order->test->code), $values);
    }

    private function reagent(int $perTest = 1): Item
    {
        $item = Item::create(['name' => 'CBC reagent', 'unit' => 'test', 'open_days' => 60, 'lead_days' => 5]);
        TestItem::create(['test_id' => $this->oneTest('cbc')->id, 'item_id' => $item->id, 'qty' => $perTest]);

        return $item;
    }

    private function buy(Item $item, string $lot, int $qty, int $cost, ?string $ends, int $paid = 0): void
    {
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier']);
        app(StockDesk::class)->buy(['uuid' => (string) Str::uuid(), 'supplier_id' => $supplier->id, 'day' => now()->format('Y-m-d'), 'paid' => $paid, 'lines' => [['item_id' => $item->id, 'lot' => $lot, 'expires_on' => $ends, 'qty' => $qty, 'cost' => $cost]]]);
    }

    public function test_the_lot_that_ends_first_is_used_first_and_only_when_the_test_is_done(): void
    {
        $this->org();
        $item = $this->reagent();
        $this->buy($item, 'LATE', 10, 100000, now()->addYear()->format('Y-m-d'));
        $this->buy($item, 'SOON', 10, 200000, now()->addMonth()->format('Y-m-d'), 50000);
        $bill = $this->bill(['cbc']);
        $this->assertSame(20, (int) StockMove::sum('qty'), 'a bill uses nothing');
        $this->results($this->order($bill, 'cbc'));
        $lots = app(StockDesk::class)->lots($item);
        $this->assertSame(['SOON' => 9, 'LATE' => 10], $lots->pluck('left', 'lot')->all());
        $this->assertSame(20000, Ledger::balance('5000'));
        $this->assertSame(280000, Ledger::balance('1200'));
        $this->assertSame(-250000, Ledger::balance('2000'));
        // Writing the same results again is not another test.
        $this->results($this->order($bill, 'cbc'));
        $this->assertSame(19, (int) StockMove::sum('qty'));
        $this->assertSame(now()->format('Y-m-d'), Lot::where('lot', 'SOON')->first()->opened_on->format('Y-m-d'));
        $this->assertNull(Lot::where('lot', 'LATE')->first()->opened_on);
    }

    public function test_the_count_is_compared_with_what_should_be_left(): void
    {
        $this->org();
        $item = $this->reagent();
        $this->buy($item, 'A', 50, 500000, null);
        $this->results($this->order($this->bill(['cbc']), 'cbc'));
        app(StockDesk::class)->use($item, 3, 'waste');
        $sums = app(StockDesk::class)->sums($item);
        $this->assertSame([50, 1, 3, 46], [$sums['in'], $sums['billed'], $sums['lost'], $sums['expected']]);
        try {
            app(StockDesk::class)->count($item, 40, null);
            $this->fail('A difference needs a word.');
        } catch (Refused $e) {
            $this->assertSame('NOTE', $e->reason);
        }
        app(StockDesk::class)->count($item, 40, 'টিউব পড়ে গেছে');
        $this->assertSame(40, (int) StockMove::sum('qty'));
        $this->assertSame(40 * 10000, Ledger::balance('1200'));
        $this->travel(1)->minutes();
        $this->assertSame(40, app(StockDesk::class)->sums($item)['expected'], 'the next count starts from here');
    }

    public function test_a_result_is_never_kept_back_by_an_empty_shelf(): void
    {
        $this->org();
        $item = $this->reagent(5);
        $this->buy($item, 'A', 3, 30000, null);
        $order = $this->order($this->bill(['cbc']), 'cbc');
        $this->results($order);
        $this->assertSame('entered', $order->refresh()->state);
        $this->assertSame(-2, (int) StockMove::sum('qty'));
    }

    public function test_test_29_the_referral_fee_starts_after_the_sample_on_the_net_and_stops_on_the_day_of_the_super_admin(): void
    {
        $org = $this->org();
        $who = Referrer::create(['name' => 'Dr Sender', 'kind' => 'doctor']);
        ReferralRule::create(['percent' => '20', 'active' => true]);
        $bill = fn () => app(BillDesk::class)->create(Counter::first(), ['uuid' => (string) Str::uuid(), 'patient' => ['name' => 'রহিমা বেগম', 'age' => '34', 'sex' => 'female', 'new_for_sure' => true], 'items' => [['type' => 'test', 'id' => $this->oneTest('cre')->id]], 'discounts' => [['kind' => 'amount', 'value' => 5000]], 'discount_reason' => 'test', 'referrer_id' => $who->id]);

        // Off is the default: nothing is owed.
        $this->take($bill());
        $this->assertSame(0, ReferralFee::count());

        $org->put('referral', true);
        $one = $bill();
        $this->assertSame(0, ReferralFee::count(), 'nothing before the sample');
        $this->take($one);
        $this->assertSame(6000, ReferralFee::sole()->amount, '20% of 350 less 50');
        $this->assertSame(6000, Ledger::balance('5030'), 'an expense under its own name');

        $this->travelTo(now()->addDays(3));
        Rule::create(['key' => 'referral', 'value' => ['allowed' => false], 'starts_on' => now()->format('Y-m-d'), 'source' => 'test']);
        $this->take($bill());
        $this->assertSame(1, ReferralFee::count(), 'nothing from that day on');
        $this->assertSame(6000, -Ledger::balance('2200'), 'what was owed before stays owed');
        $this->actingAsMember(Member::first())->postJson('/api/settings', ['settings' => ['referral' => false]])->assertOk();
        $this->postJson('/api/settings', ['settings' => ['referral' => true], 'warning_read' => true])->assertStatus(422)->assertJsonPath('reason', 'RULE');
    }

    public function test_the_fee_can_go_to_the_patient_and_a_cancelled_test_owes_nothing(): void
    {
        $org = $this->org();
        $org->put('referral', true);
        $who = Referrer::create(['name' => 'Dr Sender', 'kind' => 'doctor']);
        ReferralRule::create(['percent' => '20', 'active' => true]);
        ReferralRule::create(['test_id' => $this->oneTest('cre')->id, 'amount' => 10000, 'active' => true]);
        $data = ['patient' => ['name' => 'রহিমা বেগম', 'age' => '34', 'sex' => 'female', 'new_for_sure' => true], 'items' => [['type' => 'test', 'id' => $this->oneTest('cre')->id], ['type' => 'test', 'id' => $this->oneTest('cbc')->id]], 'referrer_id' => $who->id];
        $gift = app(BillDesk::class)->create(Counter::first(), $data + ['uuid' => (string) Str::uuid(), 'fee_to_patient' => true]);
        $this->assertSame(18000, $gift->discount, '100 for creatinine by its own rule, 20% of 400 for the blood count');
        $this->take($gift);
        $this->assertSame(0, ReferralFee::count());

        $bill = app(BillDesk::class)->create(Counter::first(), $data + ['uuid' => (string) Str::uuid()]);
        $this->take($bill);
        $this->assertSame(18000, -Ledger::balance('2200'));
        app(BillDesk::class)->cancel($bill, $bill->lines()->pluck('id')->all(), 'রোগী চাননি');
        $this->assertSame(0, Ledger::balance('2200'));
        $this->assertSame(0, Ledger::balance('5030'));
    }

    public function test_the_books_balance_whatever_happens(): void
    {
        $this->org();
        $item = $this->reagent();
        $this->buy($item, 'A', 50, 500000, null, 100000);
        $books = app(Books::class);
        $bill = $this->bill(['cbc', 'cre']);
        app(BillDesk::class)->pay($bill, ['uuid' => (string) Str::uuid(), 'method' => 'cash', 'amount' => 50000]);
        $this->results($this->order($bill, 'cbc'));
        $rent = $books->expense(['uuid' => (string) Str::uuid(), 'account' => '5100', 'day' => now()->format('Y-m-d'), 'amount' => 20000, 'method' => 'cash', 'note' => 'ভাড়া']);
        $again = $books->expense(['uuid' => $rent->uuid, 'account' => '5100', 'day' => now()->format('Y-m-d'), 'amount' => 20000, 'method' => 'cash']);
        $this->assertTrue($rent->is($again));
        $partner = Partner::create(['name' => 'এক', 'share' => '40']);
        $books->partner($partner, 'capital', 1000000, 'bank', (string) Str::uuid());
        $books->partner($partner, 'drawing', 30000, 'cash', (string) Str::uuid());
        $worker = $this->member(['reception']);
        StaffJob::create(['member_id' => $worker->id, 'salary' => 1500000]);
        $books->advance($worker, 200000, 'bank', (string) Str::uuid());
        $slip = $books->pay($worker, now()->format('Y-m'), 100000, 200000, 'bank');
        $this->assertSame(1200000, $slip->net);
        $this->assertSame(0, Ledger::balance('1300'));
        $today = now()->format('Y-m-d');
        $sheet = $books->sheet($today);
        $this->assertTrue($sheet['balanced']);
        $trial = $books->trial($today);
        $this->assertSame($trial->sum('debit'), $trial->sum('credit'));
        $profit = $books->profit($today, $today)['profit'];
        $this->assertSame(75000 - 10000 - 20000 - 1400000, $profit);
        $this->assertSame(-Money::percent(-$profit, '40'), $books->partners($today, $today)[0]['profit']);
        $books->undo($rent, 'ভুল লেখা হয়েছিল');
        $this->assertSame(0, Ledger::balance('5100'));
        $this->assertNull(Ledger::broken());
        try {
            $books->undo($rent, 'আবার');
            $this->fail();
        } catch (Refused $e) {
            $this->assertSame('UNDONE', $e->reason);
        }
    }

    public function test_a_locked_month_takes_no_entry(): void
    {
        $this->org();
        $last = now()->subMonthNoOverflow();
        app(Books::class)->lock($last->format('Y-m'));
        $this->expectException(Refused::class);
        app(Books::class)->expense(['uuid' => (string) Str::uuid(), 'account' => '5100', 'day' => $last->format('Y-m-d'), 'amount' => 100, 'method' => 'cash']);
    }

    public function test_the_profit_of_a_test_leaves_out_nothing(): void
    {
        $org = $this->org();
        $org->put('referral', true);
        ReferralRule::create(['percent' => '10', 'active' => true]);
        $this->oneTest('cbc')->update(['consumables' => 1500]);
        $item = $this->reagent();
        $this->buy($item, 'A', 10, 60000, null);
        $bill = $this->bill(['cbc'], ['referrer_id' => Referrer::create(['name' => 'X', 'kind' => 'doctor'])->id, 'discounts' => [['kind' => 'percent', 'value' => '10']], 'discount_reason' => 'x']);
        $this->results($this->order($bill, 'cbc'));
        $row = Worth::tests(now()->format('Y-m-d'), now()->format('Y-m-d'))->sole();
        // 400 − 40 discount − 60 reagent − 15 tube − 36 referral
        $this->assertSame([40000, 4000, 6000, 1500, 3600, 24900], [$row['price'], $row['discount'], $row['reagent'], $row['consumables'], $row['referral'], $row['profit']]);
    }

    public function test_the_papers_of_the_law(): void
    {
        $org = $this->org();
        $ns1 = Test::where('code', 'ns1')->firstOrFail();
        PriceList::set('test', $ns1->id, 30000);
        $org->put('notifiable', [['disease' => 'ডেঙ্গু', 'test_ids' => [$ns1->id]]]);
        Licence::create(['kind' => 'dghs', 'no' => 'T-1', 'address' => 'x', 'ends_on' => now()->addDays(45)->format('Y-m-d')]);
        $this->actingAsMember(Member::first());
        $this->getJson('/api/law')->assertOk()->assertJsonPath('ending.0.step', 60)->assertJsonPath('ending.0.days', 45);
        $this->assertStringStartsWith('%PDF', $this->get('/api/law/inspection')->assertOk()->getContent());
        $this->assertStringStartsWith('%PDF', $this->get('/api/law/fees')->assertOk()->getContent());

        $order = $this->order($this->bill(['ns1']), 'ns1');
        $this->results($order, [$ns1->fields->first()->code => 'Positive']);
        $order->refresh()->update(['state' => 'approved', 'approved_at' => now()]);
        $this->getJson('/api/law/found')->assertOk()->assertJsonCount(1, 'rows.0.cases')->assertJsonPath('rows.0.sent', null);
        $this->postJson('/api/law/found', ['day' => now()->format('Y-m-d'), 'disease' => 'ডেঙ্গু', 'cases' => 1])->assertOk()->assertJsonPath('rows.0.sent.cases', 1);
        $this->actingAsMember($this->member(['reception']))->getJson('/api/law/found')->assertForbidden();
    }

    public function test_a_patient_may_ask_for_a_copy_and_to_be_forgotten(): void
    {
        $this->org();
        $bill = $this->bill(['cbc']);
        $patient = Patient::findOrFail($bill->patient_id);
        $this->actingAsMember(Member::first());
        $this->postJson('/api/law/wishes', ['patient_id' => $patient->id, 'kind' => 'erase', 'what' => 'আমার ফোন মুছে দিন'])->assertOk();
        $wish = Wish::sole();
        $this->postJson("/api/law/wishes/$wish->id", ['state' => 'done', 'erase' => true])->assertStatus(409)->assertJsonPath('reason', 'OPEN');
        $bill->orders()->update(['state' => 'delivered']);
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $this->get("/api/law/patients/$patient->id/file")->assertOk()->getContent());
        $this->assertContains($patient->phone, array_column(Sheet::read($path, 'x.xlsx'), 1));
        $this->postJson("/api/law/wishes/$wish->id", ['state' => 'done', 'erase' => true])->assertOk();
        $this->assertNull($patient->refresh()->phone);
        $this->assertNotNull($bill->refresh()->link_revoked_at);
        $this->assertStringContainsString('হিসাবের বই', $wish->refresh()->answer);
        $this->assertNotNull(Bill::find($bill->id), 'the books stay');
    }

    public function test_opening_the_report_of_an_acquaintance_is_on_the_owners_list(): void
    {
        $this->org();
        $order = $this->order($this->bill(['cbc']), 'cbc');
        $owner = Member::first();
        $this->actingAsMember($owner)->postJson("/api/law/patients/$order->patient_id/known", ['known' => true])->assertOk();
        $worker = $this->member(['technologist']);
        $this->actingAsMember($worker)->getJson("/api/orders/$order->id")->assertOk();
        $this->getJson('/api/law/views?known=1')->assertForbidden();
        $this->actingAsMember($owner)->getJson('/api/law/views?known=1')->assertOk()->assertJsonPath('rows.0.by', $worker->name)->assertJsonPath('rows.0.known', true);
    }

    public function test_everything_can_be_taken_away_also_after_the_end_and_only_ones_own(): void
    {
        $other = $this->org('both', 'অন্য প্রতিষ্ঠান');
        $this->bill(['cbc'], ['patient' => ['name' => 'অন্যজন', 'age' => '20', 'sex' => 'male', 'new_for_sure' => true]]);
        Tenant::leave();
        $org = $this->org();
        $this->results($this->order($this->bill(['cbc']), 'cbc'));
        $org->update(['access' => ['status' => 'expired', 'active' => false, 'ends_at' => now()->subYear()->timestamp], 'access_at' => now()]);
        $this->actingAsMember(Member::first());
        foreach (['patients', 'bills', 'results', 'visits', 'books', 'stock', 'wards'] as $kind) {
            $bytes = $this->get("/api/export/$kind")->assertOk()->getContent();
            $this->assertStringStartsWith('PK', $bytes, $kind);
            if ($kind === 'patients') {
                file_put_contents($path = tempnam(sys_get_temp_dir(), 'x'), $bytes);
                $names = array_column(Sheet::read($path, 'x.xlsx'), 1);
                $this->assertCount(2, $names);
                $this->assertNotContains('অন্যজন', $names);
            }
        }
        $this->actingAsMember($this->member(['reception']))->get('/api/export/patients')->assertForbidden();
    }

    public function test_the_office_is_closed_to_those_who_have_no_business_there(): void
    {
        $this->org();
        $this->actingAsMember($this->member(['manager']));
        foreach (['money/books', 'money/expenses', 'money/tests', 'money/sources', 'law', 'export/bills'] as $path) {
            $this->getJson('/api/'.$path)->assertForbidden();
        }
        $this->getJson('/api/stock')->assertOk();
        $this->actingAsMember($this->member(['store']))->getJson('/api/stock/purchases')->assertOk();
        $this->getJson('/api/money/today')->assertForbidden();
        $this->actingAsMember($this->member(['accountant']))->getJson('/api/money/books?check=1')->assertOk()->assertJsonPath('broken', null)->assertJsonPath('sheet.balanced', true);
        $this->postJson('/api/money/here')->assertOk();
        $this->postJson('/api/money/here')->assertOk();
    }
}
