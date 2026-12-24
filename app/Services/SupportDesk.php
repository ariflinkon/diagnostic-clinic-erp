<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Counter;
use App\Models\Machine;
use App\Models\Member;
use App\Models\Order;
use App\Models\Org;
use App\Models\Report;
use App\Models\Sample;
use App\Models\Support;
use App\Models\Test;
use App\Support\Platform;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Support\Facades\DB;

/** Help for an organisation. Somebody of the support may look for 24 hours, only when the owner allowed it, and never sees a patient, a result or a report. */
final class SupportDesk
{
    public static function open(Org $org): ?Support
    {
        return Support::withoutGlobalScope('org')->where('org_id', $org->id)->whereNull('ended_at')->where('until', '>', now())->orderByDesc('id')->first();
    }

    public static function allow(): Support
    {
        in_array('owner', Tenant::member()->roles, true) || throw new Refused('সাপোর্টকে দেখার অনুমতি শুধু মালিক দিতে পারেন।', 'OWNER', status: 403);
        $now = self::open(Tenant::org()) ?? Support::create(['member_id' => Tenant::member()->id, 'until' => now()->addDay()]);
        $now->wasRecentlyCreated && Trail::note($now, 'support_allowed');

        return $now;
    }

    public static function stop(): void
    {
        if ($now = self::open(Tenant::org())) {
            $now->update(['ended_at' => now()]);
            Trail::note($now, 'support_ended');
        }
    }

    /** The number an administrator set, as WhatsApp wants it. Null when none is set, and then no page speaks of it. */
    public static function phone(): ?string
    {
        $phone = preg_replace('/\D/', '', (string) (Platform::get('settings')['support_phone'] ?? ''));

        return $phone === '' ? null : (str_starts_with($phone, '0') ? '88'.$phone : $phone);
    }

    /** @return array<string, mixed> for the owner */
    public static function show(): array
    {
        $now = self::open(Tenant::org());

        return ['until' => $now?->until->toIso8601String(), 'phone' => Platform::get('settings')['support_phone'] ?? null,
            'past' => Support::with('member')->orderByDesc('id')->limit(20)->get()->map(fn (Support $s) => ['at' => $s->created_at->toIso8601String(), 'until' => ($s->ended_at ?? $s->until)->toIso8601String(), 'by' => $s->member->name, 'looked' => $s->looked])->all()];
    }

    /** What the support sees: how the place is set up and where work is stuck, by numbers of bills and tubes. @return array{name: string, until: string, parts: list<array{title: string, columns: list<string>, rows: list<list<string>>}>} */
    public static function look(Org $org): array
    {
        $open = self::open($org) ?? throw new Refused('The owner has not allowed anybody to look, or the 24 hours are over.', 'NOT_ALLOWED', status: 403);
        $open->newQueryWithoutScopes()->whereKey($open->id)->increment('looked');

        return Tenant::run($org, function () use ($org, $open) {
            Trail::note($open, 'support_looked');
            $at = fn ($t) => $t?->format('Y-m-d H:i') ?? '-';
            $settings = collect($org->settings ?? [])->only(['steps', 'keep_days', 'paper', 'whatsapp_share', 'link', 'home_collection', 'referral', 'westgard', 'critical_minutes', 'refund_after_sample', 'lock_minutes']);

            return ['name' => $org->name, 'until' => $open->until->toIso8601String(), 'parts' => [
                ['title' => 'Set-up', 'columns' => ['What', 'Value'], 'rows' => [['Kind', $org->kind], ['Tests', (string) Test::count()], ['Active tests without a price', (string) self::unready()], ['Finished the set-up', $at($org->setup_done_at)],
                    ...$settings->map(fn ($v, $k) => [$k, is_scalar($v) || $v === null ? var_export($v, true) : (string) json_encode($v)])->values()->all()]],
                ['title' => 'Counters', 'columns' => ['Counter', 'Paired', 'Next bill'], 'rows' => Counter::orderBy('id')->get()->map(fn ($c) => [$c->letter, $c->device_hash !== null ? 'yes' : 'no', (string) $c->next_bill])->all()],
                ['title' => 'Staff by role', 'columns' => ['Role', 'People'], 'rows' => Member::where('active', true)->get()->flatMap->roles->countBy()->map(fn ($n, $r) => [$r, (string) $n])->values()->all()],
                ['title' => 'Machines', 'columns' => ['Machine', 'Connector', 'Last seen', 'Codes mapped'], 'rows' => Machine::orderBy('id')->get()->map(fn ($m) => [trim("$m->name $m->model"), $m->connector_hash !== null ? 'paired' : 'no', $at($m->last_seen_at), (string) count($m->map ?? [])])->all()],
                ['title' => 'Work of the last 7 days', 'columns' => ['State of a test', 'Count'], 'rows' => Order::where('created_at', '>', now()->subDays(7))->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state')->map(fn ($n, $s) => [$s, (string) $n])->values()->all()],
                ['title' => 'Last bills', 'columns' => ['Bill', 'At', 'State', 'Tests', 'Tubes', 'Reports'], 'rows' => Bill::withCount('orders')->orderByDesc('id')->limit(30)->get()->map(fn (Bill $b) => [$b->no, $at($b->billed_at ?? $b->created_at), $b->state, (string) $b->orders_count, (string) Sample::where('bill_id', $b->id)->count(), (string) Report::where('bill_id', $b->id)->count()])->all()],
            ]];
        });
    }

    private static function unready(): int
    {
        return Test::where('active', true)->whereNotIn('id', DB::table('prices')->where('org_id', Tenant::id())->where('item_type', 'test')->select('item_id'))->count();
    }
}
