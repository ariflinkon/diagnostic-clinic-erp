<?php

namespace App\Services;

use App\Domain\Reagents;
use App\Exceptions\Refused;
use App\Models\ControlRun;
use App\Models\Item;
use App\Models\Lot;
use App\Models\Machine;
use App\Models\MachineResult;
use App\Models\Order;
use App\Models\Purchase;
use App\Models\StockCount;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Models\TestField;
use App\Models\TestItem;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Reagents, tubes and medicines. Stock goes down when a test is done, not when it is billed, and the lot that ends first goes first. */
final class StockDesk
{
    /** What a loss may be called. */
    public const LOST = ['waste' => 'নষ্ট হয়েছে', 'expired' => 'মেয়াদ শেষ', 'use' => 'অন্য কাজে লেগেছে'];

    /** @param array{uuid: string, supplier_id: int, invoice?: ?string, day: string, paid?: int, method?: ?string, lines: list<array{item_id: int, lot: string, expires_on?: ?string, qty: int, cost: int}>} $data */
    public function buy(array $data): Purchase
    {
        return DB::transaction(function () use ($data) {
            if ($done = Purchase::where('uuid', $data['uuid'])->first()) {
                return $done;
            }
            $supplier = Supplier::findOrFail($data['supplier_id']);
            $total = array_sum(array_column($data['lines'], 'cost'));
            $total > 0 || throw new Refused('কমপক্ষে একটি জিনিস ও দাম লিখুন।', 'EMPTY');
            $paid = (int) ($data['paid'] ?? 0);
            $paid <= $total || throw new Refused('চালানের চেয়ে বেশি টাকা দেওয়া লেখা হয়েছে।', 'TOO_MUCH');
            $entry = Ledger::post('purchase', [['1200', $total], ['2000', -$total, ['party' => ['suppliers', $supplier->id]]]], $supplier->name.' '.($data['invoice'] ?? ''), $supplier, $data['day'], uuid: $data['uuid']);
            $bought = Purchase::create(['uuid' => $data['uuid'], 'supplier_id' => $supplier->id, 'invoice' => $data['invoice'] ?? null, 'day' => $data['day'], 'total' => $total, 'entry_id' => $entry->id]);
            foreach ($data['lines'] as $line) {
                $item = Item::findOrFail($line['item_id']);
                $line['qty'] > 0 || throw new Refused("$item->name: পরিমাণ লিখুন।", 'QTY');
                isset($line['expires_on']) && $line['expires_on'] < $data['day'] && throw new Refused("$item->name: এই লটের মেয়াদ শেষ।", 'EXPIRED');
                $lot = Lot::create(['item_id' => $item->id, 'supplier_id' => $supplier->id, 'lot' => $line['lot'], 'expires_on' => $line['expires_on'] ?? null, 'bought' => $line['qty'], 'cost' => $line['cost']]);
                $this->move($lot, 'in', $line['qty'], $line['cost'], $bought, day: $data['day']);
            }
            $paid > 0 && $this->paySupplier($supplier, $paid, $data['method'] ?? 'cash', $data['day']);
            Trail::note($bought, 'bought');

            return $bought;
        });
    }

    public function paySupplier(Supplier $supplier, int $amount, string $method, ?string $day = null, ?string $uuid = null): void
    {
        DB::transaction(fn () => Ledger::post('supplier_paid', [['2000', $amount, ['party' => ['suppliers', $supplier->id]]], [Ledger::METHODS[$method], -$amount]], $supplier->name, $supplier, $day, uuid: $uuid));
    }

    private function move(Lot $lot, string $kind, int $qty, int $cost = 0, ?object $ref = null, ?string $note = null, ?string $day = null, ?string $uuid = null): StockMove
    {
        return StockMove::create(['uuid' => $uuid ?? (string) Str::uuid(), 'item_id' => $lot->item_id, 'lot_id' => $lot->id, 'kind' => $kind, 'qty' => $qty, 'cost' => $cost, 'ref_type' => $ref === null ? null : substr($ref->getTable(), 0, 16), 'ref_id' => $ref?->id,
            'day' => $day ?? now()->format('Y-m-d'), 'note' => $note, 'member_id' => Tenant::member()?->id]);
    }

    /** The day after which a lot must not be used: its date, or so many days after it was opened. */
    public static function ends(Lot $lot, Item $item): ?string
    {
        $open = $lot->opened_on !== null && $item->open_days !== null ? $lot->opened_on->addDays($item->open_days)->format('Y-m-d') : null;

        return collect([$lot->expires_on?->format('Y-m-d'), $open])->filter()->min();
    }

    /** Lots that still have something, the one that ends first at the top. @return Collection<int, Lot> */
    public function lots(Item $item): Collection
    {
        $left = StockMove::where('item_id', $item->id)->groupBy('lot_id')->select('lot_id', DB::raw('sum(qty) as qty'))->pluck('qty', 'lot_id');

        return Lot::where('item_id', $item->id)->orderBy('id')->get()->each(function (Lot $l) use ($left, $item) {
            $l->setAttribute('left', (int) ($left[$l->id] ?? 0));
            $l->setAttribute('ends', self::ends($l, $item));
        })->filter(fn ($l) => $l->left !== 0)->sortBy(fn ($l) => [$l->ends ?? '9999-12-31', $l->id])->values();
    }

    /**
     * Takes from stock. Good lots first. What is missing is taken from the last lot all the same, so it goes below zero:
     * that shows a purchase nobody wrote down, and never keeps a result from being entered.
     */
    public function use(Item $item, int $qty, string $kind, ?object $ref = null, ?string $note = null, bool $strict = false): int
    {
        return DB::transaction(function () use ($item, $qty, $kind, $ref, $note, $strict) {
            Item::whereKey($item->id)->lockForUpdate()->first();
            $all = $this->lots($item)->where('left', '>', 0)->values();
            $today = now()->format('Y-m-d');
            $good = $all->filter(fn ($l) => $l->ends === null || $l->ends >= $today);
            $rows = ($kind === 'expired' ? $all->reject(fn ($l) => $good->contains('id', $l->id)) : ($strict ? $good : $good->concat($all->reject(fn ($l) => $good->contains('id', $l->id)))))->values();
            if ($strict && $rows->sum('left') < $qty) {
                throw new Refused("$item->name: ব্যবহারের মতো আছে ".$rows->sum('left').' '.$item->unit.'।', 'STOCK');
            }
            $cost = 0;
            $left = $qty;
            foreach ($rows as $lot) {
                if ($left === 0) {
                    break;
                }
                $part = min($left, $lot->left);
                $cost += $this->take($lot, $part, $kind, $ref, $note);
                $left -= $part;
            }
            if ($left > 0 && ($last = Lot::where('item_id', $item->id)->orderByDesc('id')->first())) {
                $cost += $this->take($last, $left, $kind, $ref, $note);
            }
            $cost > 0 && Ledger::post('stock', [[in_array($kind, ['waste', 'expired', 'count'], true) ? '5040' : '5000', $cost, ['dept' => $ref instanceof Order ? 'pathology' : null]], ['1200', -$cost]], $item->name, $ref ?? $item);

            return $cost;
        });
    }

    private function take(Lot $lot, int $qty, string $kind, ?object $ref, ?string $note): int
    {
        $lot->opened_on === null && $kind !== 'expired' && Lot::whereKey($lot->id)->update(['opened_on' => now()->format('Y-m-d')]);
        $cost = intdiv($lot->cost * $qty + intdiv($lot->bought, 2), max(1, $lot->bought));
        $this->move($lot, $kind, -$qty, $cost, $ref, $note);

        return $cost;
    }

    /** One run of a test: a result, a repeat. Called with the first result of each run. */
    public function test(Order $order): void
    {
        $order->loadMissing('bill');
        if ($order->bill->practice || $order->outside_id !== null || StockMove::where('ref_type', 'orders')->where('ref_id', $order->id)->whereIn('kind', ['test', 'repeat'])->get()->contains(fn ($m) => $m->note === (string) $order->run)) {
            return;
        }
        foreach (TestItem::where('test_id', $order->test_id)->get() as $row) {
            $this->use(Item::findOrFail($row->item_id), $row->qty, $order->run > 1 ? 'repeat' : 'test', $order, (string) $order->run);
        }
    }

    public function control(ControlRun $run): void
    {
        $test = TestField::findOrFail($run->field_id)->test_id;
        // A panel such as a blood count runs once for all its fields.
        $same = ControlRun::where('machine_id', $run->machine_id)->whereKeyNot($run->id)->where('run_at', '>', $run->run_at->subMinutes(30))->whereIn('field_id', TestField::where('test_id', $test)->pluck('id'))->exists();
        foreach ($same ? [] : TestItem::where('test_id', $test)->get() as $row) {
            $this->use(Item::findOrFail($row->item_id), $row->qty * max(1, count($run->values)), 'qc', $run);
        }
    }

    /** Everything on the shelf, how long it lasts and what to order. @return list<array<string, mixed>> */
    public function shelf(): array
    {
        $since = now()->subDays(30)->format('Y-m-d');
        $used = StockMove::where('day', '>', $since)->whereIn('kind', ['test', 'repeat', 'qc', 'use', 'ward', 'waste'])->groupBy('item_id')->select('item_id', DB::raw('-sum(qty) as qty'))->pluck('qty', 'item_id');
        $first = StockMove::groupBy('item_id')->select('item_id', DB::raw('min(day) as day'))->pluck('day', 'item_id');

        return Item::where('active', true)->orderBy('name')->get()->map(function (Item $item) use ($used, $first) {
            $lots = $this->lots($item);
            $today = now()->format('Y-m-d');
            $good = (int) $lots->filter(fn ($l) => $l->ends === null || $l->ends >= $today)->sum('left');
            $days = isset($first[$item->id]) ? max(1, min(30, (int) CarbonImmutable::parse($first[$item->id])->diffInDays(now()) + 1)) : 30;

            return $item->only(['id', 'name', 'kind', 'unit', 'temperature', 'controlled', 'lead_days', 'open_days']) + ['left' => (int) $lots->sum('left'), 'good' => $good, 'used' => (int) ($used[$item->id] ?? 0), 'used_days' => $days]
                + ['plan' => Reagents::forecast($good, (int) ($used[$item->id] ?? 0), $days, $item->lead_days)]
                + ['lots' => $lots->map(fn ($l) => ['id' => $l->id, 'lot' => $l->lot, 'left' => $l->left, 'ends' => $l->ends, 'expires_on' => $l->expires_on?->format('Y-m-d'), 'opened_on' => $l->opened_on?->format('Y-m-d'), 'bad' => $l->ends !== null && $l->ends < $today, 'soon' => $l->ends !== null && $l->ends >= $today && $l->ends <= now()->addDays(30)->format('Y-m-d')])->values()->all()];
        })->all();
    }

    /** What should be left since the last count, and where the rest went. @return array<string, mixed> */
    public function sums(Item $item): array
    {
        $last = StockCount::where('item_id', $item->id)->latest('id')->first();
        $since = $last?->created_at ?? CarbonImmutable::parse(StockMove::where('item_id', $item->id)->min('created_at') ?? now());
        $moves = StockMove::where('item_id', $item->id)->where('id', '>', $last?->sums['upto'] ?? 0);
        $of = fn (array $kinds) => abs((int) (clone $moves)->whereIn('kind', $kinds)->sum('qty'));
        $tests = TestItem::where('item_id', $item->id)->get();
        $billed = $done = $machine = $waiting = 0;
        $lastOrder = $last?->sums['order'] ?? 0;
        foreach ($tests as $row) {
            // Billed since the last count, with what waited then and without what still waits now: only those can have used anything.
            $orders = Order::where('test_id', $row->test_id)->where('state', '!=', 'cancelled')->whereNull('outside_id')->whereHas('bill', fn ($q) => $q->where('practice', false));
            $billed += (clone $orders)->where('id', '>', $lastOrder)->count() * $row->qty;
            $waiting += (clone $orders)->whereIn('state', ['billed', 'received'])->count() * $row->qty;
            $done += StockMove::where('ref_type', 'orders')->where('kind', 'test')->where('item_id', $item->id)->where('id', '>', $last?->sums['upto'] ?? 0)->whereIn('ref_id', Order::where('test_id', $row->test_id)->select('id'))->distinct()->count('ref_id');
            $ids = Machine::whereJsonContains('test_ids', $row->test_id)->pluck('id');
            $machine += MachineResult::whereIn('machine_id', $ids)->where('created_at', '>=', $since)->count();
        }
        $billed += ($last?->sums['waiting'] ?? 0) - $waiting;
        $start = $last?->counted ?? 0;
        $in = $of(['in']);
        $lost = $of(['waste', 'expired', 'use', 'ward']);
        [$qc, $repeat] = [$of(['qc']), $of(['repeat'])];

        return ['since' => $since->toIso8601String(), 'start' => $start, 'in' => $in, 'billed' => $billed, 'qc' => $qc, 'repeat' => $repeat, 'lost' => $lost, 'expected' => Reagents::match($start + $in, $billed, $qc, $repeat, $lost, null)['expected'],
            'waiting' => $waiting, 'order' => (int) Order::max('id'), 'done' => $done, 'machine' => $machine, 'per_test' => $tests->count() === 1 ? $tests[0]->qty : null, 'upto' => (int) StockMove::where('item_id', $item->id)->max('id')];
    }

    public function count(Item $item, int $counted, ?string $note): StockCount
    {
        return DB::transaction(function () use ($item, $counted, $note) {
            Item::whereKey($item->id)->lockForUpdate()->first();
            $sums = $this->sums($item);
            $difference = Reagents::match($sums['start'] + $sums['in'], $sums['billed'], $sums['qc'], $sums['repeat'], $sums['lost'], $counted)['difference'];
            $difference !== 0 && blank($note) && throw new Refused('গণনা ও হিসাবে পার্থক্য আছে। কী হতে পারে এক লাইনে লিখুন।', 'NOTE', ['sums' => $sums, 'difference' => $difference]);
            $book = (int) StockMove::where('item_id', $item->id)->sum('qty');
            if ($book > $counted) {
                $this->use($item, $book - $counted, 'count', $item, $note);
            } elseif ($book < $counted && ($lot = Lot::where('item_id', $item->id)->orderByDesc('id')->first())) {
                $cost = intdiv($lot->cost * ($counted - $book), max(1, $lot->bought));
                $this->move($lot, 'count', $counted - $book, $cost, $item, $note);
                $cost > 0 && Ledger::post('stock', [['1200', $cost], ['5040', -$cost]], $item->name, $item);
            }
            $sums['upto'] = (int) StockMove::where('item_id', $item->id)->max('id');

            return StockCount::create(['item_id' => $item->id, 'day' => now()->format('Y-m-d'), 'since' => substr($sums['since'], 0, 10), 'sums' => $sums + ['difference' => $difference], 'counted' => $counted, 'machine_count' => $sums['machine'], 'note' => $note, 'member_id' => Tenant::member()->id]);
        });
    }
}
