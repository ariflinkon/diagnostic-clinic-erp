<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Account;
use App\Models\Entry;
use App\Models\EntryLine;
use App\Models\MonthLock;
use App\Support\Series;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/** Double-entry books that are only added to. Each entry carries the hash of the one before, so a restored backup can be checked. */
final class Ledger
{
    public const METHODS = ['cash' => '1000', 'bkash' => '1010', 'nagad' => '1020', 'card' => '1030', 'bank' => '1040'];

    public const CHART = [
        ['1000', 'নগদ', 'asset'], ['1010', 'bKash', 'asset'], ['1020', 'Nagad', 'asset'], ['1030', 'কার্ড', 'asset'], ['1040', 'ব্যাংক', 'asset'],
        ['1100', 'রোগীর কাছে বাকি', 'asset'], ['1110', 'কর্পোরেটের কাছে বাকি', 'asset'], ['1200', 'রিএজেন্ট ও মালামাল', 'asset'], ['1300', 'কর্মীর অগ্রিম', 'asset'], ['1500', 'যন্ত্রপাতি', 'asset'],
        ['2000', 'সরবরাহকারীর পাওনা', 'liability'], ['2100', 'ডাক্তারের পাওনা', 'liability'], ['2200', 'রেফারেল ফি বাকি', 'liability'], ['2300', 'রোগীর অগ্রিম', 'liability'], ['2400', 'বাইরের ল্যাবের পাওনা', 'liability'], ['2500', 'বেতন বাকি', 'liability'], ['2600', 'উৎসে কর', 'liability'],
        ['3000', 'মূলধন', 'equity'], ['3100', 'তোলা', 'equity'],
        ['4000', 'ল্যাবের আয়', 'income'], ['4010', 'ইমেজিংয়ের আয়', 'income'], ['4020', 'ডাক্তারের ফি', 'income'], ['4030', 'ক্লিনিকের আয়', 'income'], ['4900', 'ছাড়', 'income'],
        ['5000', 'রিএজেন্ট খরচ', 'expense'], ['5010', 'বাইরের ল্যাব', 'expense'], ['5020', 'ডাক্তারের ভাগ', 'expense'], ['5030', 'রেফারেল ফি', 'expense'], ['5040', 'মালামাল নষ্ট', 'expense'],
        ['5100', 'ভাড়া', 'expense'], ['5110', 'বেতন', 'expense'], ['5120', 'বিদ্যুৎ', 'expense'], ['5130', 'সার্ভিস ও মেরামত', 'expense'], ['5190', 'অন্যান্য খরচ', 'expense'], ['5900', 'নগদের পার্থক্য', 'expense'],
    ];

    public static function open(): void
    {
        foreach (self::CHART as [$code, $name, $type]) {
            Account::firstOrCreate(['code' => $code], ['name' => $name, 'type' => $type]);
        }
        DB::table('org_locks')->insertOrIgnore(['org_id' => Tenant::id(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @param  list<array{0: string, 1: int, 2?: array{dept?: ?string, party?: ?array{string, int}}}>  $lines  account, amount (debit above zero, credit below), and whom it concerns
     */
    public static function post(string $kind, array $lines, ?string $memo = null, ?object $ref = null, ?string $day = null, ?int $branch = null, ?string $uuid = null, ?int $reverses = null): Entry
    {
        Series::inside();
        $uuid ??= (string) Str::uuid();
        if ($done = Entry::where('uuid', $uuid)->first()) {
            return $done;
        }
        $lines = array_values(array_filter($lines, fn ($line) => $line[1] !== 0));
        if (array_sum(array_column($lines, 1)) !== 0 || $lines === []) {
            throw new LogicException("An entry must balance: $kind.");
        }
        $day ??= now()->format('Y-m-d');
        if (MonthLock::where('month', substr($day, 0, 7))->exists()) {
            throw new Refused('এই মাসের হিসাব লক করা। চলতি মাসের তারিখে লিখুন।', 'MONTH_LOCKED');
        }
        $no = Series::next('next_entry');
        $accounts = Account::whereIn('code', array_column($lines, 0))->pluck('id', 'code');
        $before = $no > 1 ? Entry::where('no', $no - 1)->value('hash') : '';
        $entry = Entry::create(['uuid' => $uuid, 'no' => $no, 'day' => $day, 'kind' => $kind, 'memo' => $memo, 'branch_id' => $branch, 'member_id' => Tenant::member()?->id, 'reverses_id' => $reverses,
            'ref_type' => $ref === null ? null : $ref->getTable(), 'ref_id' => $ref?->id, 'hash' => self::hash($before, $no, $day, $kind, array_map(fn ($l) => [$l[0], $l[1]], $lines))]);
        foreach ($lines as $line) {
            EntryLine::create(['entry_id' => $entry->id, 'account_id' => $accounts[$line[0]] ?? throw new LogicException("Unknown account {$line[0]}."), 'debit' => max(0, $line[1]), 'credit' => max(0, -$line[1]),
                'dept' => $line[2]['dept'] ?? null, 'party_type' => $line[2]['party'][0] ?? null, 'party_id' => $line[2]['party'][1] ?? null]);
        }

        return $entry;
    }

    /** The same entry the other way round. */
    public static function reverse(Entry $entry, string $memo): Entry
    {
        $lines = $entry->lines()->with('account')->orderBy('id')->get()->map(fn (EntryLine $l) => [$l->account->code, $l->credit - $l->debit, ['dept' => $l->dept, 'party' => $l->party_type ? [$l->party_type, $l->party_id] : null]])->all();

        return self::post($entry->kind.'_back', $lines, $memo, branch: $entry->branch_id, reverses: $entry->id);
    }

    /** Debit minus credit of an account. */
    public static function balance(string $code, ?string $until = null, ?array $party = null, ?string $from = null): int
    {
        return (int) EntryLine::join('entries', 'entries.id', '=', 'entry_lines.entry_id')->join('accounts', 'accounts.id', '=', 'entry_lines.account_id')->where('accounts.code', $code)
            ->when($until, fn ($q) => $q->where('entries.day', '<=', $until))->when($from, fn ($q) => $q->where('entries.day', '>=', $from))
            ->when($party, fn ($q) => $q->where('party_type', $party[0])->where('party_id', $party[1]))->sum(DB::raw('debit - credit'));
    }

    /** @return ?int the number of the first entry that does not fit the chain, or null when all is well */
    public static function broken(): ?int
    {
        $before = '';
        $next = 1;
        foreach (Entry::with('lines.account')->orderBy('no')->lazy(500) as $entry) {
            $lines = $entry->lines->sortBy('id')->map(fn ($l) => [$l->account->code, $l->debit - $l->credit])->values()->all();
            if ($entry->no !== $next++ || $entry->hash !== self::hash($before, $entry->no, $entry->day->format('Y-m-d'), $entry->kind, $lines) || array_sum(array_column($lines, 1)) !== 0) {
                return $entry->no;
            }
            $before = $entry->hash;
        }

        return null;
    }

    private static function hash(string $before, int $no, string $day, string $kind, array $lines): string
    {
        return hash('sha256', $before.json_encode([$no, $day, $kind, $lines]));
    }
}
