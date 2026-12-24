<?php

namespace App\Services;

use App\Domain\Bill as Sum;
use App\Domain\Flow;
use App\Exceptions\Refused;
use App\Models\Ask;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Corporate;
use App\Models\Counter;
use App\Models\Order;
use App\Models\Panel;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Sample;
use App\Models\Shift;
use App\Models\Test;
use App\Support\Series;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Bills, money taken and money given back. */
final class BillDesk
{
    /**
     * Makes a bill with its tubes and the money taken, or returns the one that this UUID already made.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Counter $counter, array $data): Bill
    {
        return DB::transaction(function () use ($counter, $data) {
            $counter = Counter::whereKey($counter->id)->lockForUpdate()->firstOrFail();
            if ($done = Bill::where('uuid', $data['uuid'])->first()) {
                return $done;
            }
            $member = Tenant::member();
            $offline = $data['offline'] ?? null;
            if ($offline !== null && (int) $offline['seq'] !== $counter->next_bill) {
                throw new Refused('এই কাউন্টারের বিল নম্বরের ধারা মিলছে না। আগের বিলগুলো আগে পাঠান।', 'SERIES', ['next' => $counter->next_bill], 409);
            }
            $at = $offline === null ? CarbonImmutable::now() : CarbonImmutable::parse($offline['at'])->min(now());
            $patient = isset($data['patient_id']) ? Patient::whereNull('merged_into')->findOrFail($data['patient_id']) : app(PatientDesk::class)->create($data['patient']);
            [$items, $tests] = $this->items($data, $counter->branch_id, $at->format('Y-m-d'));
            $total = Sum::total($items, $data['discounts'] ?? []);
            $this->checkDiscount($total, $data);
            if (isset($data['expected_net']) && (int) $data['expected_net'] !== $total['net']) {
                // The price changed while the counter was away, or on another computer. A person decides, not the software.
                throw new Refused('দাম বদলেছে। নতুন অঙ্ক দেখে আবার নিশ্চিত করুন।', 'PRICE_CHANGED', ['net' => $total['net']], 409);
            }
            $this->checkCorporate($data['corporate_id'] ?? null, $total['net']);
            $urgent = (bool) ($data['urgent'] ?? false);
            $promised = $this->promise($tests, $at, $urgent);
            $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
            $practice = (bool) ($data['practice'] ?? false);
            $bill = Bill::create([
                'uuid' => $data['uuid'], 'counter_id' => $counter->id, 'branch_id' => $counter->branch_id, 'seq' => $counter->next_bill, 'no' => $counter->letter.'-'.str_pad((string) $counter->next_bill, 6, '0', STR_PAD_LEFT),
                'patient_id' => $patient->id, 'shift_id' => $this->shift($counter)?->id, 'day' => $at->format('Y-m-d'), 'state' => 'final', 'gross' => $total['gross'], 'discount' => $total['discount'], 'net' => $total['net'],
                'discount_reason' => $data['discount_reason'] ?? null, 'discount_by' => $total['discount'] > 0 ? $member?->id : null, 'source' => $data['source'] ?? 'self', 'referrer_id' => $data['referrer_id'] ?? null,
                'corporate_id' => $data['corporate_id'] ?? null, 'price_list' => $data['price_list'] ?? 'general', 'urgent' => $urgent, 'pregnant' => $data['pregnant'] ?? null, 'promised_at' => $promised,
                'link_token' => $token, 'link_hash' => hash('sha256', $token), 'receipt_code' => $data['receipt_code'] ?? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                'link_until' => now()->addDays(config('clinic.link_days')), 'practice' => $practice, 'member_id' => $member->id,
            ]);
            $counter->increment('next_bill');
            foreach ($total['lines'] as $line) {
                $row = BillLine::create(['bill_id' => $bill->id, 'item_type' => $line['type'], 'item_id' => $line['item_id'], 'name' => $line['name'], 'dept' => $line['dept'], 'price' => $line['price'], 'discount' => $line['discount']]);
                foreach ($line['tests'] as $test) {
                    Order::create(['bill_id' => $bill->id, 'bill_line_id' => $row->id, 'patient_id' => $patient->id, 'test_id' => $test, 'urgent' => $urgent, 'promised_at' => $this->promise([$tests[$test]], $at, $urgent)]);
                }
            }
            $this->tubes($bill, $counter);
            app(Queue::class)->forBill($bill);
            $practice || $this->book($bill, 1);
            Trail::note($bill, 'billed', $offline ? ['offline' => $at->toDateTimeString()] : null);
            foreach ($data['payments'] ?? [] as $payment) {
                $this->pay($bill, $payment);
            }

            return $bill->refresh();
        });
    }

    /** Another link and another code; whoever has the old ones sees nothing any more. */
    public function newLink(Bill $bill): void
    {
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $bill->update(['link_token' => $token, 'link_hash' => hash('sha256', $token), 'receipt_code' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT), 'link_failed' => 0, 'link_revoked_at' => null, 'link_until' => now()->addDays(config('clinic.link_days'))]);
        Trail::note($bill, 'link_new');
    }

    /** @return array{list<array<string, mixed>>, array<int, Test>} */
    private function items(array $data, int $branch, string $day): array
    {
        $list = $data['price_list'] ?? 'general';
        $listId = $list === 'corporate' ? ($data['corporate_id'] ?? null) : null;
        $lines = $seen = $tests = [];
        // Panels first: a test that a panel has anyway is not charged again beside it.
        foreach (collect($data['items'])->unique(fn ($i) => $i['type'].$i['id'])->sortBy(fn ($i) => $i['type'] === 'panel' ? 0 : 1) as $item) {
            $panel = $item['type'] === 'panel';
            $row = $panel ? Panel::where('active', true)->findOrFail($item['id']) : Test::where('active', true)->findOrFail($item['id']);
            $own = $panel ? $row->test_ids : [$row->id];
            $new = array_values(array_diff($own, $seen));
            if ($new === []) {
                continue;
            }
            $price = PriceList::of($item['type'], $row->id, $list, $listId, $branch, $day);
            if ($price === null) {
                throw new Refused("{$row->name}-এর দাম বসানো নেই। সেটিংস থেকে দাম বসান।", 'NO_PRICE');
            }
            foreach (array_diff($own, $new) as $again) {
                $price = max(0, $price - (PriceList::of('test', $again, $list, $listId, $branch, $day) ?? 0));
            }
            foreach (Test::whereIn('id', $new)->get() as $test) {
                $tests[$test->id] = $test;
            }
            $seen = array_merge($seen, $new);
            $lines[] = ['id' => $item['type'].$row->id, 'type' => $item['type'], 'item_id' => $row->id, 'name' => $row->name, 'dept' => self::group($panel ? $tests[$new[0]] : $row), 'price' => $price, 'tests' => $new];
        }

        return [$lines, $tests];
    }

    /** Pathology or imaging: the two parts a discount is given on. */
    private static function group(Test $test): string
    {
        return $test->kind === 'lab' ? 'pathology' : 'imaging';
    }

    private function checkDiscount(array $total, array $data): void
    {
        if ($total['discount'] === 0) {
            return;
        }
        $member = Tenant::member();
        if (! $member->may('bill.discount')) {
            throw new Refused('ছাড় দেওয়ার অনুমতি আপনার নেই।', 'FORBIDDEN', status: 403);
        }
        if (blank($data['discount_reason'] ?? null)) {
            throw new Refused('ছাড়ের কারণ লিখুন।', 'DISCOUNT_REASON');
        }
        $limit = $member->isA('owner') ? '100' : $member->discount_limit;
        if ($total['discount'] > \App\Domain\Money::percent($total['gross'], $limit)) {
            throw new Refused("আপনি সর্বোচ্চ $limit% ছাড় দিতে পারেন। এর বেশি হলে মালিকের অনুমোদন নিন।", 'DISCOUNT_LIMIT', ['limit' => $limit]);
        }
    }

    private function checkCorporate(?int $id, int $net): void
    {
        if ($id === null) {
            return;
        }
        $company = Corporate::where('active', true)->findOrFail($id);
        if ($company->valid_until !== null && $company->valid_until->endOfDay()->isPast()) {
            throw new Refused('এই প্রতিষ্ঠানের চুক্তির মেয়াদ শেষ।', 'CONTRACT_ENDED');
        }
        if ($company->credit_limit > 0 && Ledger::balance('1110', party: ['corporates', $id]) + $net > $company->credit_limit) {
            throw new Refused('এই প্রতিষ্ঠানের বাকির সীমা পার হয়ে যাবে।', 'CREDIT_LIMIT');
        }
    }

    /**
     * When the last test is ready: the next day the test is run, and the time it takes.
     *
     * @param  iterable<Test>  $tests
     */
    public function promise(iterable $tests, CarbonImmutable $from, bool $urgent = false): ?CarbonImmutable
    {
        $last = null;
        foreach ($tests as $test) {
            $start = $from;
            for ($i = 0; $i < 7 && ! str_contains($test->run_days ?: '1234567', (string) $start->dayOfWeekIso); $i++) {
                $start = $start->addDay()->setTime(9, 0);
            }
            $ready = $start->addMinutes($urgent ? intdiv($test->minutes, 2) : $test->minutes);
            $last = $last === null || $ready->gt($last) ? $ready : $last;
        }

        return $last === null ? null : $last->setSecond(0)->addMinutes((5 - $last->minute % 5) % 5);
    }

    /** One tube for the tests of a department that share it. */
    private function tubes(Bill $bill, Counter $counter): void
    {
        $orders = $bill->orders()->with('test')->get()->filter(fn (Order $o) => $o->test->kind === 'lab');
        $n = 1;
        foreach ($orders->groupBy(fn (Order $o) => implode('|', [$o->test->specimen, $o->test->tube, $o->test->dept])) as $group) {
            $test = $group->first()->test;
            $sample = Sample::create(['barcode' => Series::barcode($counter->letter, $bill->seq, $n++), 'bill_id' => $bill->id, 'patient_id' => $bill->patient_id, 'branch_id' => $bill->branch_id, 'specimen' => $test->specimen, 'tube' => $test->tube, 'dept' => $test->dept]);
            Order::whereIn('id', $group->pluck('id'))->update(['sample_id' => $sample->id]);
        }
    }

    private function book(Bill $bill, int $sign, ?Collection $lines = null, string $kind = 'bill'): void
    {
        $lines ??= $bill->lines()->get();
        $party = $bill->corporate_id ? ['corporates', $bill->corporate_id] : ['patients', $bill->patient_id];
        $post = [[$bill->corporate_id ? '1110' : '1100', $sign * $lines->sum(fn ($l) => $l->price - $l->discount), ['party' => $party]]];
        foreach ($lines->groupBy('dept') as $dept => $group) {
            $post[] = ['4900', $sign * $group->sum('discount'), ['dept' => $dept]];
            $post[] = [match ($dept) {
                'pathology' => '4000', 'imaging' => '4010', 'doctor' => '4020', default => '4030'
            }, -$sign * $group->sum('price'), ['dept' => $dept]];
        }
        if ($lines->sum('price') > 0) {
            Ledger::post($kind, $post, $bill->no, $bill, $sign > 0 ? $bill->day->format('Y-m-d') : null, $bill->branch_id);
        }
    }

    /** @param array{uuid?: string, method: string, amount: int, ref?: ?string} $data */
    public function pay(Bill $bill, array $data): Payment
    {
        return DB::transaction(function () use ($bill, $data) {
            $uuid = $data['uuid'] ?? (string) Str::uuid();
            $locked = Bill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($done = Payment::where('uuid', $uuid)->first()) {
                return $done;
            }
            $amount = (int) $data['amount'];
            if ($amount <= 0 || $amount > $locked->due()) {
                throw new Refused('নেওয়া টাকা বাকির চেয়ে বেশি হতে পারে না।', 'TOO_MUCH', ['due' => $locked->due()]);
            }
            $payment = $this->move($locked, $amount, $data['method'], $uuid, $data['ref'] ?? null);
            $locked->paid += $amount;
            if (in_array($locked->state, ['final', 'part_paid'], true)) {
                $locked->state = Flow::must('bill', $locked->state === 'part_paid' && $locked->due() > 0 ? 'final' : $locked->state, $locked->due() > 0 ? 'part_paid' : 'paid');
            }
            $locked->save();
            Trail::note($locked, 'paid', ['amount' => $amount, 'method' => $data['method']]);
            $bill->setRawAttributes($locked->getAttributes(), true);

            return $payment;
        });
    }

    private function move(Bill $bill, int $amount, string $method, string $uuid, ?string $ref): Payment
    {
        $shift = $this->shift($bill->counter()->first());
        $party = $bill->corporate_id ? ['corporates', $bill->corporate_id] : ['patients', $bill->patient_id];
        if ($bill->practice) {
            throw new Refused('অনুশীলনের বিলে টাকা নেওয়া হয় না।', 'PRACTICE');
        }
        $entry = Ledger::post($amount > 0 ? 'payment' : 'refund', [[Ledger::METHODS[$method], $amount], [$bill->corporate_id ? '1110' : '1100', -$amount, ['party' => $party]]], $bill->no, $bill, branch: $bill->branch_id, uuid: $uuid);

        return Payment::create(['uuid' => $uuid, 'bill_id' => $bill->id, 'shift_id' => $shift?->id, 'method' => $method, 'amount' => $amount, 'ref' => $ref, 'member_id' => Tenant::member()->id, 'entry_id' => $entry->id]);
    }

    public function shift(?Counter $counter): ?Shift
    {
        return $counter === null ? null : Shift::where('counter_id', $counter->id)->whereNull('closed_at')->latest('id')->first();
    }

    /** The desk asks; somebody who may, decides. @param list<int> $lines */
    public function askCancel(Bill $bill, array $lines, string $reason): Ask
    {
        $open = $this->cancellable($bill, $lines);

        return Ask::create(['kind' => 'cancel', 'bill_id' => $bill->id, 'data' => ['lines' => $open->pluck('id')->all(), 'after_sample' => $this->sampleTaken($bill, $open)], 'reason' => $reason, 'asked_by' => Tenant::member()->id]);
    }

    public function decide(Ask $ask, bool $yes): Ask
    {
        return DB::transaction(function () use ($ask, $yes) {
            $ask = Ask::whereKey($ask->id)->lockForUpdate()->firstOrFail();
            if ($ask->state !== 'open') {
                return $ask;
            }
            $ask->update(['state' => $yes ? 'yes' : 'no', 'decided_by' => Tenant::member()->id, 'decided_at' => now()]);
            $yes && $this->cancel($ask->bill, $ask->data['lines'], $ask->reason);

            return $ask;
        });
    }

    /** @param list<int> $ids @return int what has to be given back, in paisa */
    public function cancel(Bill $bill, array $ids, string $reason): int
    {
        return DB::transaction(function () use ($bill, $ids, $reason) {
            $bill = Bill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $lines = $this->cancellable($bill, $ids);
            if (Tenant::org()->setting('refund_after_sample') === 'never' && $this->sampleTaken($bill, $lines)) {
                throw new Refused('নমুনা নেওয়ার পরে বাতিল করার নিয়ম এই প্রতিষ্ঠানে নেই।', 'SAMPLE_TAKEN');
            }
            foreach ($lines as $line) {
                $line->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
                foreach (Order::where('bill_line_id', $line->id)->get() as $order) {
                    $order->update(['state' => Flow::must('test', $order->state, 'cancelled')]);
                }
            }
            foreach ($bill->samples()->where('state', 'waiting')->with('orders')->get() as $sample) {
                $sample->orders->every(fn ($o) => $o->state === 'cancelled') && $sample->update(['state' => 'cancelled']);
            }
            $bill->practice || $this->book($bill, -1, $lines, 'bill_cancel');
            $left = $bill->lines()->whereNull('cancelled_at')->get();
            $bill->gross = $left->sum('price');
            $bill->discount = $left->sum('discount');
            $bill->net = $bill->gross - $bill->discount;
            $bill->state = Flow::must('bill', $bill->state, $left->isEmpty() ? 'cancelled' : 'part_cancelled');
            $bill->save();
            Trail::note($bill, 'cancelled', ['lines' => $ids, 'reason' => $reason]);

            return max(0, $bill->paid - $bill->net);
        });
    }

    /** Gives back what was paid too much after a cancellation, never more. */
    public function refund(Bill $bill, string $method, ?string $uuid = null): Payment
    {
        return DB::transaction(function () use ($bill, $method, $uuid) {
            $bill = Bill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($uuid !== null && $done = Payment::where('uuid', $uuid)->first()) {
                return $done;
            }
            $back = $bill->paid - $bill->net;
            if ($back <= 0) {
                throw new Refused('এই বিলে ফেরত দেওয়ার মতো টাকা নেই।', 'NOTHING_BACK');
            }
            $payment = $this->move($bill, -$back, $method, $uuid ?? (string) Str::uuid(), null);
            $bill->paid = $bill->net;
            $bill->state = Flow::must('bill', $bill->state, 'refunded');
            $bill->save();
            Trail::note($bill, 'refunded', ['amount' => $back, 'method' => $method]);

            return $payment;
        });
    }

    /** @param list<int> $ids @return Collection<int, BillLine> */
    private function cancellable(Bill $bill, array $ids): Collection
    {
        $lines = $bill->lines()->whereIn('id', $ids)->whereNull('cancelled_at')->get();
        if ($lines->isEmpty() || $lines->count() !== count(array_unique($ids))) {
            throw new Refused('বাতিলের জন্য চালু টেস্ট বাছুন।', 'NO_LINES');
        }
        if (Order::whereIn('bill_line_id', $lines->pluck('id'))->whereNotIn('state', ['billed', 'received', 'outside'])->exists()) {
            throw new Refused('যে টেস্টের ফল লেখা হয়ে গেছে তা বাতিল করা যায় না।', 'RESULT_ENTERED');
        }

        return $lines;
    }

    private function sampleTaken(Bill $bill, Collection $lines): bool
    {
        return Order::whereIn('bill_line_id', $lines->pluck('id'))->whereHas('sample', fn ($q) => $q->whereNotNull('taken_at'))->exists();
    }
}
