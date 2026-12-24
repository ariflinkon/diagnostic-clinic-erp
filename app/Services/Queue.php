<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Counter;
use App\Models\Token;
use App\Support\Series;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/** Lines with a number: samples, reception, doctors. Urgent people, elderly people and pregnant women are called first. */
final class Queue
{
    public const LINES = ['desk' => 'রিসেপশন', 'sample' => 'নমুনা', 'imaging' => 'ইমেজিং', 'doctor' => 'ডাক্তার'];

    public function give(string $line, int $branch, int $priority = 0, ?Bill $bill = null): Token
    {
        isset(self::LINES[$line]) || throw new Refused('লাইন বাছুন।', 'LINE');

        return DB::transaction(function () use ($line, $branch, $priority, $bill) {
            Series::inside();
            DB::table('org_locks')->where('org_id', Tenant::id())->lockForUpdate()->first();
            $day = now()->format('Y-m-d');
            $no = (int) Token::where('branch_id', $branch)->where('day', $day)->where('line', $line)->max('no') + 1;

            return Token::create(['day' => $day, 'line' => $line, 'no' => $no, 'branch_id' => $branch, 'bill_id' => $bill?->id, 'priority' => $priority]);
        });
    }

    /** The tokens a bill needs, and how early they are called. */
    public function forBill(Bill $bill): void
    {
        if ($bill->practice) {
            return;
        }
        $years = $bill->patient->born_at?->diffInYears(now()) ?? 0;
        $priority = $bill->urgent ? 2 : ($bill->pregnant || $years >= 60 ? 1 : 0);
        $orders = $bill->orders()->with('test')->get();
        $orders->contains(fn ($o) => $o->test->kind === 'lab') && $this->give('sample', $bill->branch_id, $priority, $bill);
        $orders->contains(fn ($o) => $o->test->kind === 'imaging') && $this->give('imaging', $bill->branch_id, $priority, $bill);
    }

    /** The next one, for a room or a counter. */
    public function next(string $line, int $branch): ?Token
    {
        return DB::transaction(function () use ($line, $branch) {
            $day = now()->format('Y-m-d');
            Token::where('branch_id', $branch)->where('day', $day)->where('line', $line)->where('state', 'called')->update(['state' => 'done']);
            $next = Token::where('branch_id', $branch)->where('day', $day)->where('line', $line)->where('state', 'waiting')->orderByDesc('priority')->orderBy('no')->lockForUpdate()->first();
            $next?->update(['state' => 'called', 'called_at' => now()]);

            return $next;
        });
    }

    /** Numbers only. What stands on the television never says who or why. */
    public function board(int $branch): array
    {
        $tokens = Token::where('branch_id', $branch)->where('day', now()->format('Y-m-d'))->get();
        $lines = [];
        foreach (self::LINES as $key => $name) {
            $mine = $tokens->where('line', $key);
            if ($mine->isNotEmpty()) {
                $called = $mine->where('state', 'called')->sortByDesc('called_at')->first();
                $lines[] = ['key' => $key, 'name' => $name, 'now' => $called?->no, 'called_at' => $called?->called_at?->timestamp, 'next' => $mine->where('state', 'waiting')->sortBy([['priority', 'desc'], ['no', 'asc']])->take(5)->pluck('no')->values(), 'waiting' => $mine->where('state', 'waiting')->count()];
            }
        }

        return $lines;
    }
}
