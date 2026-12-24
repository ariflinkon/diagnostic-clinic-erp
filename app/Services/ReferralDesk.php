<?php

namespace App\Services;

use App\Domain\Money;
use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Entry;
use App\Models\Order;
use App\Models\ReferralFee;
use App\Models\ReferralRule;
use App\Models\Referrer;
use App\Models\Rule;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Support\Facades\DB;

/**
 * Fees for sending patients. Off unless the owner read the warning and switched it on, and off everywhere from the day the super admin sets.
 * It is an expense with its own name in the books, and nothing here can raise a price.
 */
final class ReferralDesk
{
    public static function on(?string $day = null): bool
    {
        return (bool) Tenant::org()->setting('referral') && (bool) Rule::at('referral', $day)['allowed'];
    }

    /** The closest rule wins: this person before everybody, this test before its department. */
    public static function rule(int $referrer, int $test, string $dept): ?ReferralRule
    {
        return ReferralRule::where('active', true)->where(fn ($q) => $q->whereNull('referrer_id')->orWhere('referrer_id', $referrer))->where(fn ($q) => $q->whereNull('test_id')->orWhere('test_id', $test))->where(fn ($q) => $q->whereNull('dept')->orWhere('dept', $dept))->get()
            ->sortByDesc(fn ($r) => ($r->referrer_id ? 4 : 0) + ($r->test_id ? 2 : 0) + ($r->dept ? 1 : 0))->first();
    }

    public static function amount(ReferralRule $rule, int $net): int
    {
        return min($net, $rule->amount ?? Money::percent($net, (string) $rule->percent));
    }

    /** Called when the sample was taken: before that nothing is owed. Counted on what the patient really pays. */
    public function earn(Order $order): ?ReferralFee
    {
        $bill = $order->bill;
        if (! self::on() || $bill->referrer_id === null || $bill->practice || $bill->fee_to_patient || ReferralFee::where('order_id', $order->id)->exists()) {
            return null;
        }
        $rule = self::rule($bill->referrer_id, $order->test_id, $order->test->dept);
        $amount = $rule === null ? 0 : self::amount($rule, Worth::net($order));
        if ($amount === 0) {
            return null;
        }
        $entry = Ledger::post('referral', [['5030', $amount, ['dept' => $order->test->kind === 'imaging' ? 'imaging' : 'pathology']], ['2200', -$amount, ['party' => ['referrers', $bill->referrer_id]]]], 'রেফারেল ফি '.$bill->no, $order, branch: $bill->branch_id);

        return ReferralFee::create(['referrer_id' => $bill->referrer_id, 'order_id' => $order->id, 'amount' => $amount, 'day' => now()->format('Y-m-d'), 'entry_id' => $entry->id]);
    }

    /** A cancelled test owes nothing. What was paid already is taken off the next payment. */
    public function undo(Order $order): void
    {
        $fee = ReferralFee::where('order_id', $order->id)->where('amount', '>', 0)->first();
        if ($fee !== null) {
            Ledger::reverse(Entry::findOrFail($fee->entry_id), 'বাতিল টেস্ট');
            $fee->update(['amount' => 0]);
        }
    }

    /** What the fee would be for a bill that is being written, to give it to the patient instead. @param list<array{test: \App\Models\Test, net: int}> $lines */
    public static function gift(int $referrer, array $lines): int
    {
        return self::on() ? array_sum(array_map(fn ($l) => ($r = self::rule($referrer, $l['test']->id, $l['test']->dept)) === null ? 0 : self::amount($r, $l['net']), $lines)) : 0;
    }

    public function pay(Referrer $who, string $method): int
    {
        return DB::transaction(function () use ($who, $method) {
            Referrer::whereKey($who->id)->lockForUpdate()->first();
            $sum = -Ledger::balance('2200', party: ['referrers', $who->id]);
            $sum > 0 || throw new Refused('এখন কিছু পাওনা নেই।', 'NOTHING');
            $entry = Ledger::post('referral_paid', [['2200', $sum, ['party' => ['referrers', $who->id]]], [Ledger::METHODS[$method], -$sum]], $who->name, $who);
            ReferralFee::where('referrer_id', $who->id)->whereNull('paid_entry_id')->update(['paid_entry_id' => $entry->id]);
            Trail::note($who, 'referral_paid', ['amount' => $sum]);

            return $sum;
        });
    }
}
