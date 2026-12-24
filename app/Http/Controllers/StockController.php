<?php

namespace App\Http\Controllers;

use App\Domain\Reagents;
use App\Exceptions\Refused;
use App\Models\Contract;
use App\Models\Entry;
use App\Models\Item;
use App\Models\Lot;
use App\Models\MachineResult;
use App\Models\Purchase;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\Waste;
use App\Services\Ledger;
use App\Services\StockDesk;
use App\Services\Worth;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function __construct(private readonly StockDesk $desk) {}

    public function index(): JsonResponse
    {
        return response()->json(['items' => $this->desk->shelf(), 'suppliers' => Supplier::where('active', true)->orderBy('name')->get(['id', 'name', 'phone'])]);
    }

    /** Something was used or lost outside a test. */
    public function take(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate(['qty' => 'required|integer|min:1|max:1000000', 'kind' => 'required|in:'.implode(',', array_keys(StockDesk::LOST)), 'note' => 'nullable|string|max:300']);
        $item->controlled && blank($data['note'] ?? null) && throw new Refused('নিয়ন্ত্রিত ওষুধ। কার জন্য, কেন, লিখতে হবে।', 'NOTE');
        $this->desk->use($item, $data['qty'], $data['kind'], null, $data['note'] ?? null, $item->controlled);

        return $this->index();
    }

    public function open(int $id): JsonResponse
    {
        Lot::whereNull('opened_on')->findOrFail($id)->update(['opened_on' => now()->format('Y-m-d')]);

        return $this->index();
    }

    public function match(Item $item): JsonResponse
    {
        return response()->json($this->desk->sums($item) + ['before' => StockCount::with('member')->where('item_id', $item->id)->latest('id')->limit(6)->get()->map(fn ($c) => ['day' => $c->day->format('Y-m-d'), 'counted' => $c->counted, 'expected' => $c->sums['expected'] ?? null, 'difference' => $c->sums['difference'] ?? null, 'note' => $c->note, 'by' => $c->member->name])]);
    }

    public function count(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate(['counted' => 'required|integer|min:0|max:100000000', 'note' => 'nullable|string|max:500']);
        $this->desk->count($item, $data['counted'], $data['note'] ?? null);

        return $this->match($item);
    }

    // ------------------------------------------------------------------ buying

    public function purchases(): JsonResponse
    {
        $prices = [];
        foreach (Lot::with(['item', 'supplier'])->whereNotNull('supplier_id')->latest('id')->limit(400)->get() as $l) {
            // The newest price of each supplier for each thing, for one unit.
            $prices[$l->item_id]['name'] ??= $l->item->name;
            $prices[$l->item_id]['unit'] ??= $l->item->unit;
            $prices[$l->item_id]['from'][$l->supplier_id] ??= ['supplier' => $l->supplier->name, 'each' => intdiv($l->cost, max(1, $l->bought)), 'day' => $l->created_at->format('Y-m-d')];
        }

        return response()->json(['rows' => Purchase::with('supplier')->latest('id')->limit(100)->get()->map(fn ($p) => ['id' => $p->id, 'day' => $p->day->format('Y-m-d'), 'supplier' => $p->supplier->name, 'invoice' => $p->invoice, 'total' => $p->total]),
            'owed' => Supplier::orderBy('name')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'due' => -Ledger::balance('2000', party: ['suppliers', $s->id])])->filter(fn ($s) => $s['due'] !== 0)->values(),
            'prices' => collect($prices)->map(fn ($p) => ['name' => $p['name'], 'unit' => $p['unit'], 'from' => collect($p['from'])->sortBy('each')->values()])->filter(fn ($p) => $p['from']->count() > 1)->values()]);
    }

    public function buy(Request $request): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'supplier_id' => 'required|integer', 'invoice' => 'nullable|string|max:60', 'day' => 'required|date|before_or_equal:today', 'paid' => 'nullable|integer|min:0', 'method' => 'nullable|in:cash,bkash,nagad,card,bank',
            'lines' => 'required|array|min:1|max:60', 'lines.*.item_id' => 'required|integer', 'lines.*.lot' => 'required|string|max:40', 'lines.*.expires_on' => 'nullable|date', 'lines.*.qty' => 'required|integer|min:1|max:10000000', 'lines.*.cost' => 'required|integer|min:0|max:4000000000']);
        $this->desk->buy($data);

        return $this->index();
    }

    public function pay(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $request->validate(['amount' => 'required|integer|min:1', 'method' => 'required|in:cash,bkash,nagad,card,bank', 'uuid' => 'required|uuid']);
        $data['amount'] <= -Ledger::balance('2000', party: ['suppliers', $supplier->id]) || Entry::where('uuid', $data['uuid'])->exists() || throw new Refused('বাকির চেয়ে বেশি টাকা লেখা হয়েছে।', 'TOO_MUCH');
        $this->desk->paySupplier($supplier, $data['amount'], $data['method'], uuid: $data['uuid']);

        return $this->purchases();
    }

    // ------------------------------------------------------------------ machines on contract, waste

    public function contracts(): JsonResponse
    {
        $from = now()->subDays(30);
        $profit = Worth::tests($from->format('Y-m-d'), now()->format('Y-m-d'))->keyBy('id');

        return response()->json(Contract::with('machine')->get()->map(function (Contract $c) use ($from, $profit) {
            $own = $profit->only($c->machine->test_ids ?? []);
            $each = $c->profit_per_test ?: ($own->sum('count') > 0 ? intdiv($own->sum('profit'), $own->sum('count')) : 0);

            return ['id' => $c->id, 'machine' => $c->machine->name, 'kind' => $c->kind, 'monthly' => $c->monthly, 'min_tests' => $c->min_tests, 'ends_on' => $c->ends_on?->format('Y-m-d'), 'each' => $each, 'from_work' => $c->profit_per_test === 0, 'done' => max((int) $own->sum('count'), MachineResult::where('machine_id', $c->machine_id)->where('created_at', '>=', $from)->count()), 'even' => Reagents::breakEven($c->monthly, $each)];
        }));
    }

    public function waste(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        $sums = Waste::whereBetween('day', ["$month-01", date('Y-m-t', strtotime("$month-01"))])->groupBy('kind')->select('kind', DB::raw('sum(grams) as g'))->pluck('g', 'kind');

        return response()->json(['month' => $month, 'sums' => $sums, 'rows' => Waste::with('member')->whereBetween('day', ["$month-01", date('Y-m-t', strtotime("$month-01"))])->orderByDesc('day')->orderByDesc('id')->get()->map(fn ($w) => ['id' => $w->id, 'day' => $w->day->format('Y-m-d'), 'kind' => $w->kind, 'grams' => $w->grams, 'taken_by' => $w->taken_by, 'manifest' => $w->manifest, 'by' => $w->member->name]), 'may' => Tenant::member()->may('stock.use') || Tenant::member()->may('stock')]);
    }
}
