<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Models\Account;
use App\Models\Attendance;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Entry;
use App\Models\EntryLine;
use App\Models\Expense;
use App\Models\Member;
use App\Models\MonthLock;
use App\Models\OutsideLab;
use App\Models\Partner;
use App\Models\Payslip;
use App\Models\ReferralFee;
use App\Models\Referrer;
use App\Models\Rule;
use App\Models\StaffJob;
use App\Models\Supplier;
use App\Services\Books;
use App\Services\DoctorDesk;
use App\Services\Ledger;
use App\Services\ReferralDesk;
use App\Services\StockDesk;
use App\Services\Worth;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MoneyController extends Controller
{
    private const WAY = 'required|in:cash,bkash,nagad,card,bank';

    public function __construct(private readonly Books $books) {}

    /** @return array{string, string} */
    private function days(Request $request): array
    {
        $d = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);

        return [$d['from'] ?? now()->format('Y-m-01'), $d['to'] ?? now()->format('Y-m-d')];
    }

    public function today(Request $request): JsonResponse
    {
        $day = $request->validate(['day' => 'nullable|date_format:Y-m-d'])['day'] ?? now()->format('Y-m-d');

        return response()->json($this->books->today($day) + ['owed' => $this->books->owed()]);
    }

    // ------------------------------------------------------------------ expenses

    public function expenses(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request);
        $back = Entry::whereNotNull('reverses_id')->pluck('reverses_id')->flip();

        return response()->json(['kinds' => Account::whereIn('code', Books::EXPENSES)->pluck('name', 'code'), 'branches' => Branch::orderBy('id')->get(['id', 'name']),
            'rows' => Expense::with('member')->whereBetween('day', [$from, $to])->orderByDesc('day')->orderByDesc('id')->limit(500)->get()->map(fn (Expense $e) => $e->only(['id', 'account', 'amount', 'method', 'dept', 'branch_id', 'note']) + ['day' => $e->day->format('Y-m-d'), 'by' => $e->member->name, 'undone' => isset($back[$e->entry_id])])]);
    }

    public function expense(Request $request): JsonResponse
    {
        $this->books->expense($request->validate(['uuid' => 'required|uuid', 'account' => 'required|string|max:10', 'day' => 'required|date_format:Y-m-d|before_or_equal:today', 'amount' => 'required|integer|min:1|max:4000000000', 'method' => self::WAY, 'dept' => 'nullable|in:pathology,imaging,doctor,clinic', 'branch_id' => 'nullable|integer', 'note' => 'nullable|string|max:300']));

        return $this->expenses($request);
    }

    public function undoExpense(Request $request, int $id): JsonResponse
    {
        $this->books->undo(Expense::findOrFail($id), $request->validate(['reason' => 'required|string|min:5|max:300'])['reason']);

        return response()->json(['ok' => true]);
    }

    public function transfer(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => self::WAY, 'to' => self::WAY, 'amount' => 'required|integer|min:1', 'uuid' => 'required|uuid', 'note' => 'nullable|string|max:300']);
        $this->books->transfer($d['from'], $d['to'], $d['amount'], $d['uuid'], $d['note'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** Doctors, senders, suppliers and other laboratories. */
    public function settle(Request $request, string $type, int $id): JsonResponse
    {
        $d = $request->validate(['method' => self::WAY, 'uuid' => 'required|uuid', 'amount' => 'nullable|integer|min:1']);
        if (Entry::where('uuid', $d['uuid'])->exists()) {
            return response()->json(['ok' => true]);
        }
        match ($type) {
            'members' => app(DoctorDesk::class)->pay(Member::findOrFail($id), now()->format('Y-m-d'), $d['method']),
            'referrers' => app(ReferralDesk::class)->pay(Referrer::findOrFail($id), $d['method']),
            'suppliers' => app(StockDesk::class)->paySupplier(Supplier::findOrFail($id), $this->most('2000', $type, $id, $d['amount'] ?? null), $d['method'], uuid: $d['uuid']),
            'outside_labs' => DB::transaction(function () use ($id, $d, $type) {
                $lab = OutsideLab::findOrFail($id);
                $sum = $this->most('2400', $type, $id, $d['amount'] ?? null);
                Ledger::post('outside_paid', [['2400', $sum, ['party' => [$type, $id]]], [Ledger::METHODS[$d['method']], -$sum]], $lab->name, $lab, uuid: $d['uuid']);
            }), default => abort(404),
        };

        return response()->json(['ok' => true]);
    }

    private function most(string $code, string $type, int $id, ?int $amount): int
    {
        $owed = -Ledger::balance($code, party: [$type, $id]);
        $owed > 0 || throw new Refused('এখন কিছু পাওনা নেই।', 'NOTHING');
        ($amount ?? $owed) <= $owed || throw new Refused('পাওনার চেয়ে বেশি টাকা লেখা হয়েছে।', 'TOO_MUCH');

        return $amount ?? $owed;
    }

    // ------------------------------------------------------------------ what it comes to

    public function tests(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request);

        return response()->json(Worth::tests($from, $to, $request->integer('branch') ?: null));
    }

    public function odd(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request);
        $rows = $this->books->odd($from, $to);
        $bills = Bill::with('patient')->whereIn('id', collect($rows)->flatMap(fn ($r) => array_slice($r['bills'], 0, 20)))->get()->keyBy('id');

        return response()->json(array_map(fn ($r) => ['bills' => collect($r['bills'])->take(20)->map(fn ($id) => isset($bills[$id]) ? ['id' => $id, 'no' => $bills[$id]->no, 'name' => $bills[$id]->patient->name, 'net' => $bills[$id]->net, 'discount' => $bills[$id]->discount, 'printed' => $bills[$id]->printed] : null)->filter()->values()] + $r, $rows));
    }

    public function books(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request);
        $branch = $request->integer('branch') ?: null;

        return response()->json(['from' => $from, 'to' => $to, 'profit' => $this->books->profit($from, $to, $branch), 'sheet' => $this->books->sheet($to), 'trial' => $this->books->trial($to), 'broken' => $request->boolean('check') ? Ledger::broken(20000) : null, 'checked' => $request->boolean('check'), 'entries' => (int) Entry::max('no'), 'branches' => Branch::orderBy('id')->get(['id', 'name']), 'locked' => MonthLock::orderByDesc('month')->limit(24)->pluck('month')]);
    }

    public function entries(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request);
        $code = $request->validate(['account' => 'required|string|max:10'])['account'];

        return response()->json(EntryLine::with('entry')->whereHas('account', fn ($q) => $q->where('code', $code))->whereHas('entry', fn ($q) => $q->whereBetween('day', [$from, $to]))->orderByDesc('id')->limit(400)->get()->map(fn ($l) => ['id' => $l->id, 'no' => $l->entry->no, 'day' => $l->entry->day->format('Y-m-d'), 'memo' => $l->entry->memo, 'kind' => $l->entry->kind, 'debit' => $l->debit, 'credit' => $l->credit]));
    }

    public function lock(Request $request): JsonResponse
    {
        $this->books->lock($request->validate(['month' => 'required|date_format:Y-m'])['month']);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ partners and people

    public function partners(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request);

        return response()->json($this->books->partners($from, $to));
    }

    public function partner(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['kind' => 'required|in:capital,drawing', 'amount' => 'required|integer|min:1', 'method' => self::WAY, 'uuid' => 'required|uuid']);
        $this->books->partner(Partner::findOrFail($id), $d['kind'], $d['amount'], $d['method'], $d['uuid']);

        return $this->partners($request);
    }

    public function staff(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        $last = date('Y-m-t', strtotime("$month-01"));
        $jobs = StaffJob::all()->keyBy('member_id');
        $days = Attendance::whereBetween('day', ["$month-01", $last])->get()->groupBy('member_id');
        $slips = Payslip::where('month', $month)->get()->keyBy('member_id');
        $money = Tenant::member()->may('books.write');

        return response()->json(['month' => $month, 'days' => (int) substr($last, 8), 'money' => $money, 'rows' => Member::where('active', true)->orderBy('name')->get()->map(function (Member $m) use ($jobs, $days, $slips, $money) {
            $job = $jobs[$m->id] ?? null;
            $late = fn (Attendance $a) => $job !== null && $a->in_at !== null && $a->in_at->format('H:i') > CarbonImmutable::parse($job->shift_from)->addMinutes(15)->format('H:i');

            return ['id' => $m->id, 'name' => $m->name, 'shift' => $job === null ? null : [$job->shift_from, $job->shift_to], 'salary' => $money ? $job?->salary : null, 'advance' => $money ? Ledger::balance('1300', party: ['members', $m->id]) : 0,
                'slip' => $money && isset($slips[$m->id]) ? $slips[$m->id]->only(['salary', 'cut', 'advance', 'net']) : null,
                'days' => ($days[$m->id] ?? collect())->mapWithKeys(fn (Attendance $a) => [(int) $a->day->format('j') => ['kind' => $a->kind, 'in' => $a->in_at?->format('H:i'), 'out' => $a->out_at?->format('H:i'), 'late' => $late($a)]])];
        })]);
    }

    public function attendance(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['day' => 'required|date_format:Y-m-d|before_or_equal:today', 'kind' => 'required|in:present,absent,leave']);
        Attendance::updateOrCreate(['member_id' => Member::findOrFail($id)->id, 'day' => $d['day']], ['kind' => $d['kind']]);

        return response()->json(['ok' => true]);
    }

    /** Somebody comes or goes. Only for oneself. */
    public function clock(): JsonResponse
    {
        $row = $this->books->clock(Tenant::member());

        return response()->json(['in' => $row->in_at?->toIso8601String(), 'out' => $row->out_at?->toIso8601String()]);
    }

    public function here(): JsonResponse
    {
        $row = Attendance::where('member_id', Tenant::member()->id)->where('day', now()->format('Y-m-d'))->first();

        return response()->json(['in' => $row?->in_at?->toIso8601String(), 'out' => $row?->out_at?->toIso8601String()]);
    }

    public function advance(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['amount' => 'required|integer|min:1', 'method' => self::WAY, 'uuid' => 'required|uuid']);
        $this->books->advance(Member::findOrFail($id), $d['amount'], $d['method'], $d['uuid']);

        return response()->json(['ok' => true]);
    }

    public function salary(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['month' => 'required|date_format:Y-m', 'cut' => 'integer|min:0', 'back' => 'integer|min:0', 'method' => self::WAY]);
        $this->books->pay(Member::findOrFail($id), $d['month'], $d['cut'] ?? 0, $d['back'] ?? 0, $d['method']);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ where patients come from

    public function sources(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request);
        $bills = fn () => Bill::where('practice', false)->where('state', '!=', 'cancelled')->whereBetween('day', [$from, $to]);
        $fees = ReferralFee::whereBetween('day', [$from, $to])->groupBy('referrer_id')->selectRaw('referrer_id, sum(amount) as s')->pluck('s', 'referrer_id');
        $names = Referrer::pluck('name', 'id');

        return response()->json(['sources' => $bills()->groupBy('source')->selectRaw('source, count(*) as n, sum(net) as net')->get(), 'referrers' => $bills()->whereNotNull('referrer_id')->groupBy('referrer_id')->selectRaw('referrer_id as id, count(*) as n, sum(net) as net, sum(fee_to_patient) as gifts')->orderByDesc('n')->limit(200)->get()->map(fn ($r) => ['id' => $r->id, 'name' => $names[$r->id] ?? '', 'n' => (int) $r->n, 'net' => (int) $r->net, 'gifts' => (int) $r->gifts, 'fee' => (int) ($fees[$r->id] ?? 0)]),
            'referral' => ['on' => ReferralDesk::on(), 'allowed' => (bool) Rule::at('referral')['allowed'], 'stops' => Rule::where('key', 'referral')->where('starts_on', '>', now()->format('Y-m-d'))->get()->first(fn ($r) => ! ($r->value['allowed'] ?? true))?->starts_on->format('Y-m-d')]]);
    }
}
