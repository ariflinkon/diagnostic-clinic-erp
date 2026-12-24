<?php

namespace App\Services;

use App\Domain\Digits;
use App\Domain\Money;
use App\Models\Admission;
use App\Models\Ask;
use App\Models\Bill;
use App\Models\ControlRun;
use App\Models\Critical;
use App\Models\Item;
use App\Models\Order;
use App\Models\Patient;
use App\Models\Sample;
use App\Models\Shift;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** What an owner asks in the evening: where does work stand still, how much came in, what needs a look. Everything is counted from the work itself. */
final class Overview
{
    /** From the paying to the handing over. key => [from, to] */
    private const STAGES = ['take' => ['bills.created_at', 'samples.taken_at'], 'carry' => ['samples.taken_at', 'samples.received_at'], 'work' => ['samples.received_at', 'orders.entered_at'], 'check' => ['orders.entered_at', 'orders.verified_at'], 'sign' => ['orders.verified_at', 'orders.approved_at'], 'hand' => ['orders.approved_at', 'orders.delivered_at']];

    /** @return array<string, mixed> */
    public function today(): array
    {
        $me = Tenant::member();
        $now = CarbonImmutable::now();
        $day = $now->format('Y-m-d');
        $bills = fn (string $d) => Bill::where('day', $d)->where('practice', false)->where('state', '!=', 'cancelled');
        $out = ['patients' => $bills($day)->distinct()->count('patient_id'), 'bills' => $bills($day)->count(), 'stuck' => $this->stuck(), 'look' => $this->look(), 'beds' => Tenant::org()->hasClinic() ? ['in' => Admission::where('state', '!=', 'discharged')->count(), 'new' => Admission::where('admitted_at', '>=', $now->startOfDay())->count()] : null];
        if ($me->may('books.view')) {
            $money = app(Books::class)->today($day);
            $week = $now->subWeek();
            $out['money'] = ['in' => $money['in'], 'sum' => $money['sum'], 'billed' => $money['billed'], 'due' => $money['due'], 'before' => Books::taken($week->startOfDay(), $week)->sum(), 'drawers' => Shift::whereNull('closed_at')->count()];
        }

        return $out;
    }

    /** Tests on their way, and how many of them are past the promised time. @return array<string, array{count: int, late: int}> */
    private function stuck(): array
    {
        if (! Tenant::org()->hasLab()) {
            return [];
        }
        $now = now()->toDateTimeString();
        $rows = DB::table('orders')->join('bills', 'bills.id', '=', 'orders.bill_id')->leftJoin('samples', 'samples.id', '=', 'orders.sample_id')->where('orders.org_id', Tenant::id())->where('bills.practice', false)
            ->whereIn('orders.state', ['billed', 'received', 'entered', 'verified', 'approved'])->where('orders.created_at', '>=', now()->subDays(30))->where(fn ($q) => $q->where('orders.state', '!=', 'approved')->orWhereNull('orders.delivered_at'))
            ->selectRaw("case when orders.state = 'billed' and samples.state in ('taken', 'sent') then 'taken' else orders.state end as at, count(*) as n, sum(case when orders.state != 'approved' and orders.promised_at < ? then 1 else 0 end) as late", [$now])->groupBy('at')->get()->keyBy('at');

        return collect(['billed', 'taken', 'received', 'entered', 'verified', 'approved'])->mapWithKeys(fn ($s) => [$s => ['count' => (int) ($rows[$s]->n ?? 0), 'late' => (int) ($rows[$s]->late ?? 0)]])->all();
    }

    /**
     * At most five things, the gravest first. Each leads to the desk where it is dealt with.
     *
     * @return list<array{kind: string, count: int, name: ?string, desk: string, level: int}>
     */
    private function look(): array
    {
        $org = Tenant::org();
        $me = Tenant::member();
        $rows = [];
        $add = function (string $kind, int $count, int $level, string $desk, ?string $name = null) use (&$rows) {
            $count > 0 && $rows[] = ['kind' => $kind, 'count' => $count, 'name' => $name, 'desk' => $desk, 'level' => $level];
        };
        if ($org->hasLab()) {
            $open = Critical::where('state', '!=', 'told');
            $add('critical', (clone $open)->where('found_at', '<', now()->subMinutes((int) ($org->setting('critical_minutes') ?? 30)))->count(), 1, 'lab');
            $late = Order::whereIn('state', ['billed', 'received', 'entered', 'verified'])->where('promised_at', '<', now())->where('created_at', '>=', now()->subDays(30));
            $add('late', $late->count(), 3, 'delivery');
            $last = ControlRun::whereIn('id', ControlRun::where('run_at', '>=', now()->subDays(30))->groupBy('machine_id', 'field_id')->selectRaw('max(id)'))->where('verdict', 'rejected')->whereNull('fixed_at')->count();
            $add('qc', $last, 2, 'lab');
        }
        foreach (LawDesk::ending() as $e) {
            if ($e['days'] <= 30 && $e['kind'] !== 'rule') {
                $add($e['days'] < 0 ? 'over' : 'ending', max(1, abs($e['days'])), $e['days'] < 0 ? 2 : 4, 'law', $e['name']);
                break;
            }
        }
        $me->may('bill.approve') && $add('requests', Ask::whereNull('decided_at')->count(), 3, 'reception');
        $add('drawer', Shift::whereNull('closed_at')->where('day', '<', now()->format('Y-m-d'))->count(), 4, $me->may('books.view') ? 'money' : 'reception');
        $me->may('stock') && Item::exists() && $add('stock', count(array_filter(app(StockDesk::class)->shelf(), fn ($i) => $i['plan']['order'] ?? false)), 4, 'stock');
        if ($me->may('audit')) {
            $odd = app(Books::class)->odd(now()->subDays(6)->format('Y-m-d'), now()->format('Y-m-d'));
            $add('odd', count($odd), 5, 'money');
        }
        $end = Access::of($org)['ends_at'] ?? null;
        $me->isA('owner') && $end !== null && $end < now()->addDays(10)->timestamp && $add('access', max(1, (int) ceil(($end - time()) / 86400)), 3, 'settings');
        usort($rows, fn ($a, $b) => $a['level'] <=> $b['level']);

        return array_slice($rows, 0, 5);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function span(string $from, string $to): array
    {
        return [CarbonImmutable::parse($from)->startOfDay(), CarbonImmutable::parse($to)->endOfDay()];
    }

    private function orders(string $from, string $to): Builder
    {
        return DB::table('orders')->join('bills', 'bills.id', '=', 'orders.bill_id')->where('orders.org_id', Tenant::id())->where('bills.practice', false)->where('orders.state', '!=', 'cancelled')->whereBetween('orders.approved_at', self::span($from, $to));
    }

    /**
     * The minutes in the middle of a list, and what nine of ten stay under: one night in the fridge does not move it.
     * Every order is read once, a month at a time, and only how many took how long is kept.
     *
     * @param  array<string, array{string, string}>  $spans
     * @return array<string, ?array{minutes: int, slow: int, count: int}>
     */
    private function middles(string $from, string $to, array $spans): array
    {
        $counts = array_fill_keys(array_keys($spans), []);
        $minutes = implode(', ', array_map(fn ($k, $s) => "timestampdiff(minute, $s[0], $s[1]) as `$k`", array_keys($spans), $spans));
        for ($day = CarbonImmutable::parse($from); $day->format('Y-m-d') <= $to; $day = $day->addMonth()) {
            $rows = $this->orders($day->format('Y-m-d'), min($to, $day->addMonth()->subDay()->format('Y-m-d')))->leftJoin('samples', 'samples.id', '=', 'orders.sample_id')->selectRaw($minutes)->get();
            foreach ($rows as $row) {
                foreach ($counts as $key => $_) {
                    $m = $row->$key;
                    if ($m !== null && $m >= 0) {
                        $counts[$key][$m] = ($counts[$key][$m] ?? 0) + 1;
                    }
                }
            }
        }

        return array_map(function (array $counts) {
            ksort($counts);
            $n = array_sum($counts);
            $at = function (float $share) use ($counts, $n): int {
                $left = (int) floor(($n - 1) * $share);
                foreach ($counts as $minutes => $c) {
                    if (($left -= $c) < 0) {
                        return $minutes;
                    }
                }

                return 0;
            };

            return $n === 0 ? null : ['minutes' => $at(0.5), 'slow' => $at(0.9), 'count' => $n];
        }, $counts);
    }

    /** Where reports wait, when the counter is full, and how often the promise was kept. @return array<string, mixed> */
    public function times(string $from, string $to): array
    {
        $kept = $this->orders($from, $to)->whereNotNull('orders.promised_at')->selectRaw('count(*) as n, sum(case when orders.approved_at <= orders.promised_at then 1 else 0 end) as ok')->first();
        $tests = $this->orders($from, $to)->whereNotNull('orders.promised_at')->join('tests', 'tests.id', '=', 'orders.test_id')->groupBy('tests.id', 'tests.name')
            ->selectRaw('tests.name, count(*) as n, sum(case when orders.approved_at > orders.promised_at then 1 else 0 end) as late, avg(timestampdiff(minute, bills.created_at, orders.approved_at)) as m')->havingRaw('late > 0')->orderByDesc('late')->limit(8)->get();
        $hours = DB::table('bills')->where('org_id', Tenant::id())->where('practice', false)->where('state', '!=', 'cancelled')->whereBetween('day', [$from, $to])->groupBy('h')->selectRaw('hour(created_at) as h, count(*) as n')->pluck('n', 'h');
        $days = max(1, (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1);

        $middles = $this->middles($from, $to, ['whole' => ['bills.created_at', 'orders.approved_at']] + self::STAGES);

        return ['count' => (int) $kept->n, 'kept' => (int) $kept->ok, 'whole' => $middles['whole'], 'stages' => array_diff_key($middles, ['whole' => 0]), 'days' => $days,
            'hours' => collect(range(0, 23))->map(fn ($h) => (int) ($hours[$h] ?? 0))->all(), 'tests' => $tests->map(fn ($t) => ['name' => $t->name, 'count' => (int) $t->n, 'late' => (int) $t->late, 'minutes' => (int) round((float) $t->m)])->all()];
    }

    /** Four signs of quality, month by month, and why samples were refused. @return array<string, mixed> */
    public function quality(): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        $per = fn (string $table, string $column, string $sum) => DB::table($table)->where('org_id', Tenant::id())->when(in_array($table, ['samples', 'reports'], true), fn ($q) => $q->whereNotIn('bill_id', Bill::where('practice', true)->select('id')))->where($column, '>=', $start)->groupBy('m')->selectRaw("date_format($column, '%Y-%m') as m, $sum")->get()->keyBy('m');
        $samples = $per('samples', 'taken_at', 'count(*) as n, sum(case when rejected_at is not null then 1 else 0 end) as x');
        $reports = $per('reports', 'approved_at', "count(*) as n, sum(case when state = 'corrected' then 1 else 0 end) as x");
        $runs = $per('control_runs', 'run_at', "count(*) as n, sum(case when verdict = 'rejected' then 1 else 0 end) as x");
        $told = $per('criticals', 'found_at', 'count(told_at) as n, sum(case when told_at is null then 0 else timestampdiff(minute, found_at, told_at) end) as x');
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $start->addMonths($i)->format('Y-m');
            $rows[] = ['month' => $m] + collect(['samples' => $samples, 'reports' => $reports, 'qc' => $runs, 'told' => $told])->map(fn ($t) => ['n' => (int) ($t[$m]->n ?? 0), 'x' => (int) ($t[$m]->x ?? 0)])->all();
        }
        $why = Sample::whereNotNull('rejected_at')->where('rejected_at', '>=', now()->subDays(90))->groupBy('reject_reason')->selectRaw('reject_reason, count(*) as n')->orderByDesc('n')->pluck('n', 'reject_reason');

        return ['months' => $rows, 'why' => collect($why)->map(fn ($n, $k) => ['name' => SampleDesk::REASONS[$k] ?? $k, 'count' => (int) $n])->values()->all()];
    }

    /** What was billed, by one of five views, beside the same days a year ago. @return array<string, mixed> */
    public function income(string $from, string $to, string $by): array
    {
        $year = fn (string $d) => CarbonImmutable::parse($d)->subYearNoOverflow()->format('Y-m-d');
        $now = $this->slice($from, $to, $by);
        $old = $this->slice($year($from), $year($to), $by);
        $rows = $now->map(fn ($r, $k) => ['key' => (string) $k, 'name' => $r->name, 'count' => (int) $r->n, 'sum' => (int) $r->s, 'before' => (int) ($old[$k]->s ?? 0)])->sortByDesc('sum')->values();
        // Every way of cutting holds every line, so the whole is the sum of its parts; only "dept" has the ward in it already.
        $total = fn (Collection $parts, string $a, string $b) => ['sum' => (int) $parts->sum('s') + ($by === 'dept' ? 0 : $this->ward($a, $b))] + $this->people($a, $b);
        $start = CarbonImmutable::parse($to)->startOfMonth()->subMonths(23);
        $sums = fn (string $a, string $b) => $this->lines($a, $b)->groupBy('m')->selectRaw("date_format(bills.day, '%Y-%m') as m, sum(bill_lines.price - bill_lines.discount) as s")->pluck('s', 'm')->all();
        // The months that are over hardly change: they are added up again every few hours, the last one every time.
        $last = CarbonImmutable::parse($to)->startOfMonth();
        $months = Cache::remember('income:'.Tenant::id().':'.$last->format('Y-m'), now()->addHours(6), fn () => $sums($start->format('Y-m-d'), $last->subDay()->format('Y-m-d'))) + $sums($last->format('Y-m-d'), $to);
        $ward = DB::table('charges')->where('org_id', Tenant::id())->whereBetween('day', [$start->format('Y-m-d'), $to])->groupBy('m')->selectRaw("date_format(day, '%Y-%m') as m, sum(amount) as s")->pluck('s', 'm');

        return ['rows' => $rows->take(60)->all(), 'now' => $total($now, $from, $to), 'before' => $total($old, $year($from), $year($to)),
            'months' => collect(range(12, 23))->map(fn ($i) => $start->addMonths($i))->map(fn ($m) => ['month' => $m->format('Y-m'), 'now' => (int) ($months[$m->format('Y-m')] ?? 0) + (int) ($ward[$m->format('Y-m')] ?? 0), 'before' => (int) ($months[$m->subYear()->format('Y-m')] ?? 0) + (int) ($ward[$m->subYear()->format('Y-m')] ?? 0)])->all()];
    }

    /**
     * Everybody who had a bill or a bed in these days, and how many of them came for the first time.
     *
     * @return array{patients: int, fresh: int}
     */
    private function people(string $a, string $b): array
    {
        $came = Bill::where('practice', false)->where('state', '!=', 'cancelled')->whereBetween('day', [$a, $b])->select('patient_id')->union(Admission::whereBetween('admitted_at', self::span($a, $b))->select('patient_id'));

        return ['patients' => DB::query()->fromSub($came, 'came')->count(),
            'fresh' => DB::query()->fromSub($came, 'came')->join('patients', 'patients.id', '=', 'came.patient_id')->where('patients.org_id', Tenant::id())->whereBetween('patients.created_at', self::span($a, $b))->count()];
    }

    private function lines(string $from, string $to): Builder
    {
        return DB::table('bill_lines')->join('bills', 'bills.id', '=', 'bill_lines.bill_id')->where('bills.org_id', Tenant::id())->where('bills.practice', false)->where('bills.state', '!=', 'cancelled')->whereNull('bill_lines.cancelled_at')->whereBetween('bills.day', [$from, $to]);
    }

    private function ward(string $from, string $to): int
    {
        return (int) DB::table('charges')->where('org_id', Tenant::id())->whereBetween('day', [$from, $to])->sum('amount');
    }

    private function slice(string $from, string $to, string $by): Collection
    {
        $sum = 'count(*) as n, sum(bill_lines.price - bill_lines.discount) as s';
        $rows = match ($by) {
            'test' => $this->lines($from, $to)->groupBy('bill_lines.item_type', 'bill_lines.item_id')->selectRaw("concat(bill_lines.item_type, '-', bill_lines.item_id) as k, max(bill_lines.name) as name, $sum"),
            'dept' => $this->lines($from, $to)->groupBy('bill_lines.dept')->selectRaw("bill_lines.dept as k, bill_lines.dept as name, $sum"),
            'doctor' => $this->lines($from, $to)->leftJoin('referrers', 'referrers.id', '=', 'bills.referrer_id')->groupBy('referrers.id', 'referrers.name')->selectRaw("coalesce(referrers.id, 0) as k, referrers.name as name, $sum"),
            'branch' => $this->lines($from, $to)->join('branches', 'branches.id', '=', 'bills.branch_id')->groupBy('branches.id', 'branches.name')->selectRaw("branches.id as k, branches.name as name, $sum"),
            'hour' => $this->lines($from, $to)->groupBy('k')->selectRaw("hour(bills.created_at) as k, null as name, $sum"),
        };
        $rows = $rows->get()->keyBy('k');
        // The ward is a department too; it has no test and nobody who sends.
        if ($by === 'dept' && ($s = $this->ward($from, $to)) !== 0) {
            $rows['ward'] = (object) ['k' => 'ward', 'name' => 'ward', 'n' => DB::table('charges')->where('org_id', Tenant::id())->whereBetween('day', [$from, $to])->count(), 's' => $s];
        }

        return $rows;
    }

    /** The day in a few lines, for the owner's own phone. No patient in it. */
    public function words(): string
    {
        $t = $this->today();
        $m = $t['money'] ?? null;
        $taka = fn (int $p) => Money::show($p);
        $bn = fn (int $n) => Digits::bn((string) $n);
        $wait = array_sum(array_map(fn ($s) => $s['late'], $t['stuck']));
        $lines = [Tenant::org()->name.', '.Digits::bn(now()->format('d/m/Y H:i')), "রোগী {$bn($t['patients'])}, বিল {$bn($t['bills'])}"];
        $m === null || array_push($lines, "হাতে এল {$taka($m['sum'])}", "মোট বিল {$taka($m['billed'])}", "সব মিলিয়ে বাকি {$taka($m['due'])}");
        $t['beds'] === null || $lines[] = "ভর্তি আছেন {$bn($t['beds']['in'])} জন";
        $t['stuck'] === [] || $lines[] = "সময় পেরোনো রিপোর্ট {$bn($wait)}";

        return implode("\n", $lines);
    }
}
