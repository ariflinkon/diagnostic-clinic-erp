<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Counter;
use App\Models\Entry;
use App\Models\Panel;
use App\Models\Rule;
use App\Services\BillDesk;
use App\Services\Ledger;
use App\Services\PriceList;
use App\Support\Series;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_01_02_a_bill_from_the_desk_to_the_books_and_back(): void
    {
        $this->org();
        $bill = $this->bill(['cbc', 'lip', 'cre', 'usg-wa'], ['discounts' => [['kind' => 'percent', 'value' => '10', 'dept' => 'pathology']], 'discount_reason' => 'পুরোনো রোগী', 'payments' => [['method' => 'cash', 'amount' => 150000], ['method' => 'bkash', 'amount' => 50000]]]);
        $this->assertSame([295000, 277500, 77500, 'part_paid', 'A-000001'], [$bill->gross, $bill->net, $bill->due(), $bill->state, $bill->no]);
        $this->assertSame([150000, 50000, 77500], [Ledger::balance('1000'), Ledger::balance('1010'), Ledger::balance('1100')]);

        $usg = $bill->lines()->where('name', 'like', 'USG%')->sole();
        $ask = app(BillDesk::class)->askCancel($bill, [$usg->id], 'রোগী করাবেন না');
        app(BillDesk::class)->decide($ask, true);
        $bill->refresh();
        $this->assertSame([157500, 17500, 'part_cancelled'], [$bill->net, $bill->discount, $bill->state]);
        $this->assertSame(-42500, app(BillDesk::class)->refund($bill, 'cash')->amount);
        $this->assertSame([0, 107500], [Ledger::balance('1100'), Ledger::balance('1000')]);
        $this->refused('NOTHING_BACK', fn () => app(BillDesk::class)->refund($bill, 'cash'));
        $this->assertNull(Ledger::broken());
        $this->assertSame(0, (int) DB::table('entry_lines')->sum(DB::raw('debit - credit')));
    }

    public function test_the_same_uuid_makes_one_bill_and_one_payment(): void
    {
        $this->org();
        $uuid = (string) Str::uuid();
        $pay = [['uuid' => (string) Str::uuid(), 'method' => 'cash', 'amount' => 40000]];
        $this->assertSame($this->bill(['cbc'], ['uuid' => $uuid, 'payments' => $pay])->id, $this->bill(['cbc'], ['uuid' => $uuid, 'payments' => $pay])->id);
        $this->assertSame([1, 40000, 2], [Bill::count(), Ledger::balance('1000'), Counter::first()->next_bill]);
    }

    public function test_a_discount_stays_inside_the_limit_of_the_person(): void
    {
        $this->org();
        $this->as($this->member(['reception'], ['discount_limit' => '10']));
        $this->refused('DISCOUNT_LIMIT', fn () => $this->bill(['cbc'], ['discounts' => [['kind' => 'percent', 'value' => '11']], 'discount_reason' => 'x']));
        $this->refused('DISCOUNT_REASON', fn () => $this->bill(['cbc'], ['discounts' => [['kind' => 'percent', 'value' => '10']]]));
        $this->assertSame(36000, $this->bill(['cbc'], ['discounts' => [['kind' => 'percent', 'value' => '10']], 'discount_reason' => 'x'])->net);
        // A refused bill leaves no gap in the series.
        $this->assertSame('A-000001', Bill::sole()->no);
    }

    public function test_a_test_inside_a_panel_is_charged_and_done_once(): void
    {
        $this->org();
        $panel = Panel::create(['code' => 'mini', 'name' => 'Mini', 'test_ids' => [$this->oneTest('cbc')->id, $this->oneTest('cre')->id]]);
        PriceList::set('panel', $panel->id, 60000);
        $bill = $this->bill([], ['items' => [['type' => 'test', 'id' => $this->oneTest('cbc')->id], ['type' => 'panel', 'id' => $panel->id], ['type' => 'test', 'id' => $this->oneTest('esr')->id]]]);
        $this->assertSame([80000, 3], [$bill->net, $bill->orders()->count()]);
        // CBC and ESR share a tube, creatinine has its own.
        $this->assertSame(2, $bill->samples()->count());
        $this->assertSame(['lavender', 'yellow'], $bill->samples()->orderBy('tube')->pluck('tube')->all());
    }

    public function test_the_promised_time_knows_the_days_and_the_hour_of_a_batch(): void
    {
        $this->org();
        $test = fn (?string $at, string $days) => tap($this->oneTest('tp'), fn ($t) => $t->update(['minutes' => 60, 'run_at' => $at, 'run_days' => $days]));
        $ready = fn ($t, string $from) => app(BillDesk::class)->promise([$t], CarbonImmutable::parse($from))->format('m-d H:i');
        // 2026-12-24 is a Thursday, day 4.
        $this->assertSame(['12-24 11:00', '12-24 16:00', '12-25 16:00'], [$ready($test(null, '1234567'), '2026-12-24 10:00'), $ready($test('15:00', '1234567'), '2026-12-24 10:00'), $ready($test('15:00', '1234567'), '2026-12-24 15:30')]);
        $this->assertSame(['12-26 10:00', '12-26 16:00', '12-31 16:00'], [$ready($test(null, '6'), '2026-12-24 10:00'), $ready($test('15:00', '6'), '2026-12-24 10:00'), $ready($test('15:00', '4'), '2026-12-24 15:30')]);
    }

    public function test_the_price_of_the_day_and_the_limit_of_the_government(): void
    {
        $this->org();
        $cbc = $this->oneTest('cbc')->id;
        PriceList::set('test', $cbc, 50000, from: now()->addDay()->format('Y-m-d'));
        $this->assertSame([40000, 50000], [PriceList::of('test', $cbc), PriceList::of('test', $cbc, day: now()->addDay()->format('Y-m-d'))]);
        Rule::create(['key' => 'price_cap', 'value' => ['cbc' => 30000], 'starts_on' => now()->format('Y-m-d'), 'source' => 'Test']);
        $this->assertSame(30000, $this->bill(['cbc'])->net);
        $this->refused('PRICE_CHANGED', fn () => $this->bill(['cbc'], ['expected_net' => 40000]));
    }

    public function test_the_books_are_only_added_to(): void
    {
        $this->org();
        $this->bill(['cbc']);
        $this->expectException(LogicException::class);
        Entry::first()->update(['memo' => 'x']);
    }

    public function test_a_changed_row_in_the_database_is_found(): void
    {
        $this->org();
        $this->bill(['cbc']);
        $this->bill(['cre']);
        $this->assertNull(Ledger::broken());
        DB::table('entry_lines')->where('entry_id', Entry::where('no', 1)->value('id'))->where('debit', '>', 0)->update(['debit' => 1]);
        $this->assertSame(1, Ledger::broken());
    }

    public function test_the_sums_by_day_say_the_same_as_the_entries(): void
    {
        $this->org();
        $this->bill(['cbc']);
        $this->travel(1)->days();
        $this->bill(['cre']);
        $this->assertTrue(Ledger::sumsFit());
        $this->assertNull(Ledger::broken(1));
        $this->assertSame([75000, 40000, 35000], [Ledger::balance('1100'), Ledger::balance('1100', until: now()->subDay()->format('Y-m-d')), Ledger::balance('1100', from: now()->format('Y-m-d'))]);
        DB::table('account_days')->limit(1)->update(['debit' => 7]);
        $this->assertSame(0, Ledger::broken());
    }

    public function test_barcodes_have_a_check_digit(): void
    {
        $this->assertSame('01', substr(Series::barcode('A', 1, 1), 0, 2));
        $this->assertSame(11, strlen(Series::barcode('AB', 999999, 12)));
        $this->assertSame([1, 26, 27, 28, 53], array_map(Series::letterNo(...), ['A', 'Z', 'AA', 'AB', 'BA']));
        $this->assertSame(['A', 'Z', 'AA', 'BA'], array_map(Series::letter(...), [1, 26, 27, 53]));
    }
}
