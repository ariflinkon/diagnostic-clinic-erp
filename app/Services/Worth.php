<?php

namespace App\Services;

use App\Domain\Money;
use App\Domain\Profit;
use App\Models\Order;
use App\Models\Test;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        // A year can hold hundreds of thousands of orders, so the database adds up; only the shares of a panel are worked out here.
        $orders = fn () => Order::query()->join('bills as b', 'b.id', 'orders.bill_id')->where('b.org_id', Tenant::id())->where('b.practice', false)->whereBetween('b.day', [$from, $to])->when($branch, fn ($q) => $q->where('b.branch_id', $branch));
        $sums = [];
        $counts = $orders()->where('orders.state', '!=', 'cancelled')->groupBy('orders.test_id')->selectRaw("orders.test_id, count(*) as n, sum(orders.state != 'billed') as done")->toBase()->get();
        $tests = Test::whereIn('id', $counts->pluck('test_id'))->get()->keyBy('id');
        foreach ($counts as $c) {
            $test = $tests[$c->test_id];
            $sums[$test->id] = ['id' => $test->id, 'code' => $test->code, 'name' => $test->name, 'dept' => $test->dept, 'count' => (int) $c->n, 'price' => 0, 'profit' => 0, 'discount' => 0, 'reagent' => 0, 'consumables' => (int) $c->done * (int) $test->consumables, 'reader' => 0, 'outsource' => 0, 'referral' => 0];
        }
        $lines = $orders()->join('bill_lines as l', 'l.id', 'orders.bill_line_id')->groupBy('l.id', 'l.price', 'l.discount')
            ->selectRaw("l.price, l.discount, group_concat(orders.test_id, if(orders.state = 'cancelled', 'x', '') order by orders.id) as made_of")->toBase();
        foreach (DB::query()->fromSub($lines, 'x')->groupBy('made_of', 'price', 'discount')->selectRaw('made_of, price, discount, count(*) as n')->get() as $line) {
            $parts = explode(',', $line->made_of);
            $weights = array_map(fn ($p) => count($parts) === 1 ? 1 : max(1, PriceList::of('test', (int) $p) ?? 1), $parts);
            [$price, $off] = [Money::split((int) $line->price, $weights), Money::split((int) $line->discount, $weights)];
            foreach ($parts as $i => $part) {
                if (! str_ends_with($part, 'x')) {
                    $sums[(int) $part]['price'] += $price[$i] * $line->n;
                    $sums[(int) $part]['discount'] += $off[$i] * $line->n;
                }
            }
        }
        $costs = [
            'reagent' => $orders()->join('stock_moves as c', fn ($j) => $j->on('c.ref_id', 'orders.id')->where('c.ref_type', 'orders'))->selectRaw('sum(c.cost) as c'),
            'reader' => $orders()->join('earnings as c', fn ($j) => $j->on('c.ref_id', 'orders.id')->where('c.ref_type', 'orders')->where('c.kind', 'reading'))->selectRaw('sum(c.gross - c.centre) as c'),
            'outsource' => $orders()->join('outside_jobs as c', 'c.order_id', 'orders.id')->selectRaw('sum(c.cost) as c'),
            'referral' => $orders()->join('referral_fees as c', 'c.order_id', 'orders.id')->selectRaw('sum(c.amount) as c'),
        ];
        foreach ($costs as $name => $query) {
            foreach ($query->addSelect('orders.test_id')->where('orders.state', '!=', 'cancelled')->groupBy('orders.test_id')->toBase()->pluck('c', 'test_id') as $id => $sum) {
                $sums[$id][$name] = (int) $sum;
            }
        }
        foreach ($sums as &$row) {
            $row['profit'] = Profit::ofTest($row['price'], array_intersect_key($row, ['discount' => 0, 'reagent' => 0, 'consumables' => 0, 'reader' => 0, 'outsource' => 0, 'referral' => 0]));
        }

        return collect($sums)->sortByDesc('profit')->values();
    }
}
