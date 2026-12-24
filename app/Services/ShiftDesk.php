<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\AdmissionPayment;
use App\Models\Counter;
use App\Models\Payment;
use App\Models\Shift;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

final class ShiftDesk
{
    public function open(Counter $counter, int $float): Shift
    {
        return DB::transaction(function () use ($counter, $float) {
            Counter::whereKey($counter->id)->lockForUpdate()->first();
            if (Shift::where('counter_id', $counter->id)->whereNull('closed_at')->exists()) {
                throw new Refused('এই কাউন্টারে একটি শিফট খোলা আছে। আগে সেটি বন্ধ করুন।', 'OPEN', status: 409);
            }

            return Shift::create(['counter_id' => $counter->id, 'member_id' => Tenant::member()->id, 'day' => now()->format('Y-m-d'), 'opened_at' => now(), 'float_amount' => $float]);
        });
    }

    /** @param array<string, int> $counted */
    public function close(Shift $shift, array $counted, ?string $reason): array
    {
        return DB::transaction(function () use ($shift, $counted, $reason) {
            $shift = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->closed_at !== null) {
                throw new Refused('এই শিফট বন্ধ হয়ে গেছে।', 'CLOSED', status: 409);
            }
            $sums = self::sums($shift);
            $expected = $difference = [];
            foreach (array_keys(Ledger::METHODS) as $method) {
                $expected[$method] = (int) ($sums[$method] ?? 0) + ($method === 'cash' ? $shift->float_amount : 0);
                $counted[$method] = (int) ($counted[$method] ?? 0);
                $difference[$method] = $counted[$method] - $expected[$method];
            }
            if (array_filter($difference) !== [] && blank($reason)) {
                throw new Refused('গোনা টাকা আর হিসাব মিলছে না। কারণ লিখে বন্ধ করুন।', 'DIFFERENCE', ['difference' => $difference, 'expected' => $expected]);
            }
            $shift->update(['closed_at' => now(), 'counted' => $counted, 'expected' => $expected, 'reason' => $reason]);
            $lines = [];
            foreach (array_filter($difference) as $method => $amount) {
                $lines[] = [Ledger::METHODS[$method], $amount];
                $lines[] = ['5900', -$amount];
            }
            $lines === [] || Ledger::post('shift', $lines, $reason, $shift, branch: $shift->counter->branch_id);

            return ['expected' => $expected, 'counted' => $counted, 'difference' => $difference];
        });
    }

    /** What came into this drawer by each way: bills, and money for admitted patients. @return array<string, int> */
    public static function sums(Shift $shift): array
    {
        $all = [];
        foreach ([Payment::class, AdmissionPayment::class] as $of) {
            foreach ($of::where('shift_id', $shift->id)->groupBy('method')->select('method', DB::raw('sum(amount) as total'))->pluck('total', 'method') as $method => $total) {
                $all[$method] = ($all[$method] ?? 0) + (int) $total;
            }
        }

        return $all;
    }
}
