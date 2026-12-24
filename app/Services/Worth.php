<?php

namespace App\Services;

use App\Domain\Money;
use App\Domain\Profit;
use App\Models\Earning;
use App\Models\Order;
use App\Models\OutsideJob;
use App\Models\ReferralFee;
use App\Models\StockMove;
use Illuminate\Support\Collection;

/** What a single test brought in and what it cost. */
final class Worth
{
    /** @var array<string, array<int, array{price: int, discount: int}>> */
    private static array $known = [];

    /** @return array{price: int, discount: int} a panel is shared out by the ordinary prices of its tests */
    public static function share(Order $order): array
    {
        $line = $order->line;
        $key = $line->id.'|'.$line->discount;
        if (! isset(self::$known[$key])) {
            count(self::$known) > 500 && self::$known = [];
            $orders = Order::where('bill_line_id', $line->id)->orderBy('id')->get(['id', 'test_id']);
            $weights = $orders->map(fn ($o) => max(1, $orders->count() === 1 ? 1 : (PriceList::of('test', $o->test_id) ?? 1)))->all();
            $price = Money::split($line->price, $weights);
            $off = Money::split($line->discount, $weights);
            foreach ($orders->values() as $i => $o) {
                self::$known[$key][$o->id] = ['price' => $price[$i], 'discount' => $off[$i]];
            }
        }

        return self::$known[$key][$order->id];
    }

    public static function net(Order $order): int
    {
        ['price' => $p, 'discount' => $d] = self::share($order);

        return $p - $d;
    }

    /** Profit of each test over some days. @return Collection<int, array<string, mixed>> */
    public static function tests(string $from, string $to, ?int $branch = null): Collection
    {
        $sums = [];
        Order::with(['line', 'test'])->where('state', '!=', 'cancelled')->whereHas('bill', fn ($q) => $q->where('practice', false)->whereBetween('day', [$from, $to])->when($branch, fn ($q) => $q->where('branch_id', $branch)))
            ->chunkById(500, function ($orders) use (&$sums) {
                $ids = $orders->pluck('id');
                $stock = StockMove::where('ref_type', 'orders')->whereIn('ref_id', $ids)->groupBy('ref_id')->selectRaw('ref_id, sum(cost) as c')->pluck('c', 'ref_id');
                $reader = Earning::where('kind', 'reading')->where('ref_type', 'orders')->whereIn('ref_id', $ids)->selectRaw('ref_id, gross - centre as c')->pluck('c', 'ref_id');
                $outside = OutsideJob::whereIn('order_id', $ids)->pluck('cost', 'order_id');
                $referral = ReferralFee::whereIn('order_id', $ids)->pluck('amount', 'order_id');
                foreach ($orders as $o) {
                    $share = self::share($o);
                    $done = ! in_array($o->state, ['billed'], true);
                    $costs = ['discount' => $share['discount'], 'reagent' => (int) ($stock[$o->id] ?? 0), 'consumables' => $done ? (int) $o->test->consumables : 0, 'reader' => (int) ($reader[$o->id] ?? 0), 'outsource' => (int) ($outside[$o->id] ?? 0), 'referral' => (int) ($referral[$o->id] ?? 0)];
                    $row = &$sums[$o->test_id];
                    $row ??= ['id' => $o->test_id, 'code' => $o->test->code, 'name' => $o->test->name, 'dept' => $o->test->dept, 'count' => 0, 'price' => 0, 'profit' => 0] + array_fill_keys(array_keys($costs), 0);
                    $row['count']++;
                    $row['price'] += $share['price'];
                    $row['profit'] += Profit::ofTest($share['price'], $costs);
                    foreach ($costs as $k => $c) {
                        $row[$k] += $c;
                    }
                    unset($row);
                }
            });

        return collect($sums)->sortByDesc('profit')->values();
    }
}
