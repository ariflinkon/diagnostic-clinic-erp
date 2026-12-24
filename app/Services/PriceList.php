<?php

namespace App\Services;

use App\Models\Panel;
use App\Models\Price;
use App\Models\Rule;
use App\Models\Test;
use App\Support\Catalogue;

final class PriceList
{
    /**
     * The price on a day: of the company, else of the night or the branch, else the general one. A limit set by the government is never passed.
     *
     * @return ?int null when no price is set
     */
    public static function of(string $type, int $id, string $list = 'general', ?int $listId = null, ?int $branch = null, ?string $day = null): ?int
    {
        $day ??= now()->format('Y-m-d');
        $prices = Price::where('item_type', $type)->where('item_id', $id)->where('starts_on', '<=', $day)->orderByDesc('starts_on')->orderByDesc('id')->get();
        $find = fn (string $l, ?int $i) => $prices->first(fn (Price $p) => $p->list === $l && $p->list_id === $i)?->amount;
        $amount = ($list !== 'general' ? $find($list, $listId) : null) ?? ($branch !== null ? $find('branch', $branch) : null) ?? $find('general', null);

        return $amount === null ? null : min($amount, self::cap($type, $id, $day) ?? $amount);
    }

    public static function cap(string $type, int $id, ?string $day = null): ?int
    {
        $caps = Rule::at('price_cap', $day);
        $code = count($caps) > 1 ? ($type === 'panel' ? Panel::find($id) : Test::find($id))?->code : null;

        return $code !== null && is_int($caps[$code] ?? null) ? $caps[$code] : null;
    }

    public static function set(string $type, int $id, int $amount, string $list = 'general', ?int $listId = null, ?string $from = null): Price
    {
        return Price::create(['item_type' => $type, 'item_id' => $id, 'amount' => $amount, 'list' => $list, 'list_id' => $listId, 'starts_on' => $from ?? now()->format('Y-m-d')]);
    }

    /** Everything a counter can put on a bill, with today's price. Small enough to keep in the browser. */
    public static function catalogue(?int $branch = null, string $list = 'general', ?int $listId = null): array
    {
        $day = now()->format('Y-m-d');
        $caps = Rule::at('price_cap', $day);
        $prices = Price::where('starts_on', '<=', $day)->orderBy('starts_on')->orderBy('id')->get()->groupBy(fn (Price $p) => "$p->item_type:$p->item_id:$p->list:$p->list_id")->map(fn ($g) => $g->last()->amount);
        $price = function (string $type, int $id, string $code) use ($prices, $branch, $list, $listId, $caps): ?int {
            $amount = ($list !== 'general' ? $prices["$type:$id:$list:$listId"] ?? null : null) ?? ($branch ? $prices["$type:$id:branch:$branch"] ?? null : null) ?? $prices["$type:$id:general:"] ?? null;

            return $amount !== null && is_int($caps[$code] ?? null) ? min($amount, $caps[$code]) : $amount;
        };
        $tests = Test::where('active', true)->orderBy('sort')->orderBy('code')->get();

        return $tests->map(fn (Test $t) => ['type' => 'test', 'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'dept' => $t->dept, 'kind' => $t->kind, 'specimen' => $t->specimen, 'tube' => $t->tube, 'minutes' => $t->minutes,
            'run_days' => $t->run_days, 'run_at' => $t->run_at, 'prep' => $t->prep, 'price' => $price('test', $t->id, $t->code), 'secret' => $t->secret])
            ->concat(Panel::where('active', true)->orderBy('code')->get()->map(fn (Panel $p) => ['type' => 'panel', 'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'dept' => $tests->firstWhere('id', $p->test_ids[0] ?? 0)?->dept ?? 'pathology',
                'price' => $price('panel', $p->id, $p->code), 'tests' => $p->test_ids]))->values()->all();
    }

    /** The list that hangs on the wall: names and today's prices by department. Special tests are left to the desk. @return array<string, list<array{name: string, price: int}>> */
    public static function board(?int $branch = null): array
    {
        return collect(self::catalogue($branch))->filter(fn ($i) => $i['price'] !== null && ! ($i['secret'] ?? false))->groupBy(fn ($i) => $i['type'] === 'panel' ? 'প্যানেল ও প্যাকেজ' : (Catalogue::DEPTS[$i['dept']] ?? $i['dept']))->map(fn ($g) => $g->map(fn ($i) => ['name' => $i['name'], 'price' => $i['price']])->values()->all())->all();
    }
}
