<?php

namespace App\Services;

use App\Domain\Money;
use App\Exceptions\Refused;
use App\Models\Account;
use App\Models\AccountDay;
use App\Models\AdmissionPayment;
use App\Models\Attendance;
use App\Models\Bill;
use App\Models\Entry;
use App\Models\EntryLine;
use App\Models\Event;
use App\Models\Expense;
use App\Models\MachineResult;
use App\Models\Member;
use App\Models\MonthLock;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Payslip;
use App\Models\Shift;
use App\Models\StaffJob;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The office: expenses, pay, partners, and the statements that come out of the entries. */
final class Books
{
    /** Accounts a person may write an expense to. The rest is written by the work itself. */
    public const EXPENSES = ['5100', '5110', '5120', '5130', '5190'];

    /** @param array{uuid: string, account: string, day: string, amount: int, method: string, dept?: ?string, branch_id?: ?int, note?: ?string} $data */
    public function expense(array $data): Expense
    {
        in_array($data['account'], self::EXPENSES, true) || throw new Refused('খরচের ধরন বাছুন।', 'ACCOUNT');

        return DB::transaction(function () use ($data) {
            if ($done = Expense::where('uuid', $data['uuid'])->first()) {
                return $done;
            }
            $entry = Ledger::post('expense', [[$data['account'], $data['amount'], ['dept' => $data['dept'] ?? null]], [Ledger::METHODS[$data['method']], -$data['amount']]], $data['note'] ?? null, day: $data['day'], branch: $data['branch_id'] ?? null, uuid: $data['uuid']);

            return Expense::create($data + ['entry_id' => $entry->id, 'member_id' => Tenant::member()->id]);
        });
    }

    /** An expense is not deleted: an entry the other way round takes it back. */
    public function undo(Expense $expense, string $why): void
    {
        DB::transaction(function () use ($expense, $why) {
            Entry::whereKey($expense->entry_id)->lockForUpdate()->first();
            Entry::where('reverses_id', $expense->entry_id)->exists() && throw new Refused('এই খরচ আগেই ফেরানো হয়েছে।', 'UNDONE', status: 409);
            Ledger::reverse(Entry::findOrFail($expense->entry_id), $why);
            Trail::note($expense, 'expense_undone', ['reason' => $why]);
        });
    }

    /** Money between the drawer, bKash and the bank. */
    public function transfer(string $from, string $to, int $amount, string $uuid, ?string $note): void
    {
        $from === $to && throw new Refused('একই জায়গায় সরানো যায় না।', 'SAME');
        DB::transaction(fn () => Ledger::post('transfer', [[Ledger::METHODS[$to], $amount], [Ledger::METHODS[$from], -$amount]], $note, uuid: $uuid));
    }

    public function partner(Partner $partner, string $kind, int $amount, string $method, string $uuid): void
    {
        $cash = Ledger::METHODS[$method];
        DB::transaction(fn () => Ledger::post($kind, $kind === 'capital' ? [[$cash, $amount], ['3000', -$amount, ['party' => ['partners', $partner->id]]]] : [['3100', $amount, ['party' => ['partners', $partner->id]]], [$cash, -$amount]], $partner->name, $partner, uuid: $uuid));
    }

    /** Each partner: money put in, money taken out, and the share of the profit of the period. @return list<array<string, mixed>> */
    public function partners(string $from, string $to): array
    {
        $profit = $this->profit($from, $to)['profit'];

        return Partner::where('active', true)->orderBy('id')->get()->map(fn (Partner $p) => ['id' => $p->id, 'name' => $p->name, 'share' => $p->share, 'capital' => -Ledger::balance('3000', party: ['partners', $p->id]), 'drawn' => Ledger::balance('3100', party: ['partners', $p->id]),
            'profit' => $profit >= 0 ? Money::percent($profit, $p->share) : -Money::percent(-$profit, $p->share)])->all();
    }

    // ------------------------------------------------------------------ people

    public function advance(Member $member, int $amount, string $method, string $uuid): void
    {
        DB::transaction(fn () => Ledger::post('advance', [['1300', $amount, ['party' => ['members', $member->id]]], [Ledger::METHODS[$method], -$amount]], $member->name, $member, uuid: $uuid));
    }

    /** The pay of a month: the salary less days not worked and less the advance. */
    public function pay(Member $member, string $month, int $cut, int $back, string $method): Payslip
    {
        return DB::transaction(function () use ($member, $month, $cut, $back, $method) {
            $job = StaffJob::where('member_id', $member->id)->lockForUpdate()->first() ?? throw new Refused('আগে এই কর্মীর বেতন বসান।', 'SALARY');
            Payslip::where('member_id', $member->id)->where('month', $month)->exists() && throw new Refused('এই মাসের বেতন দেওয়া হয়েছে।', 'PAID', status: 409);
            $owed = Ledger::balance('1300', party: ['members', $member->id]);
            $back <= $owed || throw new Refused('অগ্রিমের চেয়ে বেশি কাটা যায় না। বাকি অগ্রিম '.Money::show($owed).'।', 'ADVANCE');
            $net = $job->salary - $cut - $back;
            $cut >= 0 && $back >= 0 && $net >= 0 || throw new Refused('কাটার অঙ্ক বেতনের বেশি।', 'CUT');
            $entry = Ledger::post('salary', [['5110', $job->salary - $cut], ['1300', -$back, ['party' => ['members', $member->id]]], [Ledger::METHODS[$method], -$net]], "$member->name $month", $member);

            return Payslip::create(['member_id' => $member->id, 'month' => $month, 'salary' => $job->salary, 'cut' => $cut, 'advance' => $back, 'net' => $net, 'entry_id' => $entry->id]);
        });
    }

    /** One press on arrival, one on leaving. */
    public function clock(Member $member): Attendance
    {
        return DB::transaction(function () use ($member) {
            $row = Attendance::where('member_id', $member->id)->where('day', now()->format('Y-m-d'))->lockForUpdate()->first();
            if ($row === null || $row->in_at === null) {
                return Attendance::updateOrCreate(['member_id' => $member->id, 'day' => now()->format('Y-m-d')], ['in_at' => now(), 'kind' => 'present']);
            }
            $row->update(['out_at' => now()]);

            return $row;
        });
    }

    // ------------------------------------------------------------------ statements

    /** @return Collection<int, object{code: string, name: string, type: string, debit: int, credit: int}> */
    public function trial(string $until, ?string $from = null, ?int $branch = null): Collection
    {
        $sums = AccountDay::where('day', '<=', $until)->when($from, fn ($q) => $q->where('day', '>=', $from))->when($branch, fn ($q) => $q->where('branch_id', $branch))
            ->groupBy('account_id')->select('account_id', DB::raw('sum(debit) - sum(credit) as net'))->pluck('net', 'account_id');

        return Account::orderBy('code')->get()->map(fn (Account $a) => (object) ['code' => $a->code, 'name' => $a->name, 'type' => $a->type, 'debit' => max(0, (int) ($sums[$a->id] ?? 0)), 'credit' => max(0, -(int) ($sums[$a->id] ?? 0))])->filter(fn ($a) => $a->debit || $a->credit)->values();
    }

    /** @return array{income: list<object>, expense: list<object>, profit: int} */
    public function profit(string $from, string $to, ?int $branch = null): array
    {
        $rows = $this->trial($to, $from, $branch);
        $income = $rows->where('type', 'income')->map(fn ($r) => (object) ['code' => $r->code, 'name' => $r->name, 'amount' => $r->credit - $r->debit])->values();
        $expense = $rows->where('type', 'expense')->map(fn ($r) => (object) ['code' => $r->code, 'name' => $r->name, 'amount' => $r->debit - $r->credit])->values();

        return ['income' => $income->all(), 'expense' => $expense->all(), 'profit' => $income->sum('amount') - $expense->sum('amount')];
    }

    /** @return array{asset: list<object>, liability: list<object>, equity: list<object>, profit: int, balanced: bool} */
    public function sheet(string $until): array
    {
        $rows = $this->trial($until);
        $of = fn (string $type, int $sign) => $rows->where('type', $type)->map(fn ($r) => (object) ['code' => $r->code, 'name' => $r->name, 'amount' => $sign * ($r->debit - $r->credit)])->values();
        $profit = $rows->where('type', 'income')->sum(fn ($r) => $r->credit - $r->debit) - $rows->where('type', 'expense')->sum(fn ($r) => $r->debit - $r->credit);
        [$asset, $liability, $equity] = [$of('asset', 1), $of('liability', -1), $of('equity', -1)];

        return ['asset' => $asset->all(), 'liability' => $liability->all(), 'equity' => $equity->all(), 'profit' => $profit, 'balanced' => $asset->sum('amount') === $liability->sum('amount') + $equity->sum('amount') + $profit];
    }

    public function lock(string $month): void
    {
        $month < now()->format('Y-m') || throw new Refused('চলতি মাস লক করা যায় না।', 'THIS_MONTH');
        Shift::whereNull('closed_at')->where('day', '<=', date('Y-m-t', strtotime("$month-01")))->exists() && throw new Refused('এই মাসের একটি শিফট এখনো খোলা। আগে বন্ধ করুন।', 'SHIFT_OPEN');
        Trail::note(MonthLock::firstOrCreate(['month' => $month], ['member_id' => Tenant::member()->id]), 'month_locked');
    }

    /** Whom the centre owes. @return list<array{type: string, id: int, name: string, amount: int}> */
    public function owed(array $only = ['2000', '2100', '2200', '2400']): array
    {
        $out = [];
        foreach (['2000' => 'suppliers', '2100' => 'members', '2200' => 'referrers', '2400' => 'outside_labs'] as $code => $type) {
            if (! in_array((string) $code, $only, true)) {
                continue;
            }
            $sums = EntryLine::where('account_id', Account::where('code', $code)->value('id'))->where('party_type', $type)->groupBy('party_id')->select('party_id', DB::raw('sum(credit) - sum(debit) as net'))->pluck('net', 'party_id')->filter(fn ($n) => (int) $n !== 0);
            $names = DB::table($type)->where('org_id', Tenant::id())->whereIn('id', $sums->keys())->pluck('name', 'id');
            foreach ($sums as $id => $net) {
                $out[] = ['type' => $type, 'id' => $id, 'name' => $names[$id] ?? '', 'amount' => (int) $net];
            }
        }

        return $out;
    }

    /**
     * What is worth a question. Never an accusation: every line says how many, and leads to the bills.
     *
     * @return list<array{kind: string, who: ?string, count: int, amount: int, usual: ?int, bills: list<int>}>
     */
    public function odd(string $from, string $to): array
    {
        $out = [];
        $names = Member::pluck('name', 'id');
        $per = function (string $kind, Collection $rows, int $least) use (&$out, $names) {
            $sorted = $rows->pluck('n')->sort()->values();
            $middle = $sorted->isEmpty() ? 0 : (int) $sorted[intdiv($sorted->count() - 1, 2)];
            foreach ($rows as $r) {
                if ($r->n >= $least && ($rows->count() === 1 || $r->n > 2 * $middle)) {
                    $out[] = ['kind' => $kind, 'who' => $names[$r->member] ?? null, 'count' => (int) $r->n, 'amount' => (int) ($r->a ?? 0), 'usual' => $rows->count() > 1 ? $middle : null, 'bills' => []];
                }
            }
        };
        $days = [$from.' 00:00:00', $to.' 23:59:59'];
        $per('cancelled', DB::table('events')->where('org_id', Tenant::id())->where('what', 'cancelled')->whereBetween('created_at', $days)->groupBy('member_id')->selectRaw('member_id as member, count(*) as n')->get(), 5);
        $per('discount', DB::table('bills')->where('org_id', Tenant::id())->where('practice', false)->whereNull('card_id')->where('discount', '>', 0)->whereBetween('day', [$from, $to])->groupBy('discount_by')->selectRaw('discount_by as member, count(*) as n, sum(discount) as a')->get(), 8);
        $copies = Bill::where('printed', '>', 4)->whereBetween('day', [$from, $to])->orderByDesc('printed')->limit(20)->get();
        $copies->isEmpty() || $out[] = ['kind' => 'copies', 'who' => null, 'count' => $copies->count(), 'amount' => 0, 'usual' => null, 'bills' => $copies->pluck('id')->all()];
        $big = Bill::where('practice', false)->whereNull('card_id')->whereBetween('day', [$from, $to])->where('gross', '>', 0)->whereRaw('discount * 100 >= gross * 40')->limit(50)->pluck('id');
        $big->isEmpty() || $out[] = ['kind' => 'big_discount', 'who' => null, 'count' => $big->count(), 'amount' => (int) Bill::whereIn('id', $big)->sum('discount'), 'usual' => null, 'bills' => $big->all()];
        $after = Event::where('what', 'cancelled')->where('subject_type', 'bills')->whereBetween('created_at', $days)->pluck('subject_id')->unique();
        $after = Bill::whereIn('id', $after)->whereHas('samples', fn ($q) => $q->whereNotNull('taken_at'))->pluck('id');
        $after->isEmpty() || $out[] = ['kind' => 'after_sample', 'who' => null, 'count' => $after->count(), 'amount' => 0, 'usual' => null, 'bills' => $after->all()];
        $lost = MachineResult::whereNull('sample_id')->whereBetween('created_at', $days)->count();
        $lost > 0 && $out[] = ['kind' => 'no_bill', 'who' => null, 'count' => $lost, 'amount' => 0, 'usual' => null, 'bills' => []];
        $short = Shift::whereBetween('day', [$from, $to])->whereNotNull('closed_at')->get()->filter(fn ($s) => ($s->counted['cash'] ?? 0) !== ($s->expected['cash'] ?? 0));
        $short->isEmpty() || $out[] = ['kind' => 'drawer', 'who' => null, 'count' => $short->count(), 'amount' => (int) $short->sum(fn ($s) => ($s->counted['cash'] ?? 0) - ($s->expected['cash'] ?? 0)), 'usual' => null, 'bills' => []];

        return $out;
    }

    /** Money that came in between two moments, by way: bills and what the patients of the ward paid. @return Collection<string, int> */
    public static function taken(DateTimeInterface $from, DateTimeInterface $to): Collection
    {
        $sums = collect();
        foreach ([Payment::query(), AdmissionPayment::query()] as $rows) {
            foreach ($rows->whereBetween('created_at', [$from, $to])->groupBy('method')->selectRaw('method, sum(amount) as s')->pluck('s', 'method') as $way => $sum) {
                $sums[$way] = ($sums[$way] ?? 0) + (int) $sum;
            }
        }

        return $sums;
    }

    /** The day: money in by way, what is due, open drawers. */
    public function today(string $day): array
    {
        $in = self::taken(CarbonImmutable::parse($day)->startOfDay(), CarbonImmutable::parse($day)->endOfDay());

        return ['day' => $day, 'in' => $in, 'sum' => $in->sum(), 'billed' => (int) Bill::where('day', $day)->where('practice', false)->sum('net'), 'bills' => Bill::where('day', $day)->where('practice', false)->where('state', '!=', 'cancelled')->count(), 'due' => Ledger::balance('1100'), 'companies' => Ledger::balance('1110'),
            'have' => collect(Ledger::METHODS)->map(fn ($code) => Ledger::balance($code)), 'shifts' => Shift::with(['counter', 'member'])->where('day', $day)->orderBy('id')->get()->map(fn (Shift $s) => ['id' => $s->id, 'counter' => $s->counter->letter, 'by' => $s->member->name, 'from' => $s->opened_at->toIso8601String(), 'to' => $s->closed_at?->toIso8601String(), 'expected' => $s->expected, 'counted' => $s->counted, 'reason' => $s->reason])];
    }
}
