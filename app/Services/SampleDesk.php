<?php

namespace App\Services;

use App\Domain\Flow;
use App\Exceptions\Refused;
use App\Models\Order;
use App\Models\OutsideJob;
use App\Models\OutsideLab;
use App\Models\Rule;
use App\Models\Sample;
use App\Support\Series;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SampleDesk
{
    public const REASONS = ['clotted' => 'জমাট', 'hemolysed' => 'ভাঙা (hemolysed)', 'short' => 'কম', 'wrong_tube' => 'ভুল টিউব', 'no_label' => 'লেবেল নেই', 'other' => 'অন্য কারণ'];

    public function find(string $barcode): Sample
    {
        return Sample::where('barcode', trim($barcode))->first() ?? throw new Refused('এই নম্বরের নমুনা নেই। লেবেলটি আবার স্ক্যান করুন।', 'UNKNOWN_SAMPLE', status: 404);
    }

    /** The patient said the name and age, and the label was scanned beside them. */
    public function take(Sample $sample, bool $identityAsked, ?string $at = null): Sample
    {
        if (! $identityAsked) {
            throw new Refused('রোগীকে নাম ও বয়স জিজ্ঞেস করে মিলিয়ে নিন।', 'IDENTITY');
        }

        // Without internet the step arrives later, with the time at which it was done.
        $time = $at === null ? now() : CarbonImmutable::parse($at)->setTimezone(config('app.timezone'));
        if ($time->isFuture() || $time->lt(now()->subDay()) || $time->lt($sample->created_at)) {
            $time = $time->isFuture() || $time->lt(now()->subDay()) ? now() : $sample->created_at;
        }

        return $this->step($sample, 'taken', ['taken_at' => $time, 'taken_by' => Tenant::member()->id]);
    }

    public function send(Sample $sample): Sample
    {
        return $this->step($sample, 'sent', ['sent_at' => now()]);
    }

    public function receive(Sample $sample): Sample
    {
        return DB::transaction(function () use ($sample) {
            $sample = $this->step($sample, 'received', ['received_at' => now(), 'received_by' => Tenant::member()->id] + $this->slot($sample));
            foreach ($sample->orders()->where('state', 'billed')->get() as $order) {
                $order->update(['state' => 'received']);
            }

            return $sample;
        });
    }

    /** The next free place of today's rack of the department. */
    private function slot(Sample $sample): array
    {
        $rack = $sample->dept.'-'.now()->format('md');
        Series::inside();
        DB::table('org_locks')->where('org_id', Tenant::id())->lockForUpdate()->first();

        return ['rack' => $rack, 'rack_slot' => (int) Sample::where('rack', $rack)->whereYear('received_at', now()->year)->max('rack_slot') + 1];
    }

    /** A bad sample: the patient gives a new one and pays nothing. */
    public function reject(Sample $sample, string $reason, ?string $note = null): Sample
    {
        isset(self::REASONS[$reason]) || throw new Refused('বাতিলের কারণ বাছুন।', 'REASON');

        return DB::transaction(function () use ($sample, $reason, $note) {
            $orders = $sample->orders()->whereNotIn('state', ['cancelled'])->lockForUpdate()->get();
            if ($orders->contains(fn (Order $o) => in_array($o->state, ['approved', 'delivered'], true))) {
                throw new Refused('এই নমুনার রিপোর্ট অনুমোদন হয়ে গেছে। আগে রিপোর্ট সংশোধন বা প্রত্যাহার করুন।', 'APPROVED');
            }
            $sample = $this->step($sample, 'rejected', ['rejected_at' => now(), 'reject_reason' => $reason], ['reason' => $reason, 'note' => $note]);
            $bill = $sample->bill;
            $new = Sample::create(['barcode' => Series::barcode($bill->counter->letter, $bill->seq, Sample::where('bill_id', $bill->id)->count() + 1), 'bill_id' => $bill->id, 'patient_id' => $sample->patient_id, 'branch_id' => $sample->branch_id,
                'specimen' => $sample->specimen, 'tube' => $sample->tube, 'dept' => $sample->dept, 'replaces_id' => $sample->id]);
            foreach ($orders as $order) {
                // Results of a bad sample stay in the history, and no longer count.
                $order->results()->where('current', true)->update(['current' => false]);
                $order->state === 'billed' || $order->state = Flow::must('test', $order->state, 'billed');
                $order->fill(['sample_id' => $new->id, 'entered_at' => null, 'entered_by' => null, 'verified_at' => null, 'verified_by' => null, 'run' => $order->run + 1])->save();
            }
            $sample->update(['state' => 'retaken']);
            Trail::note($new, 'asked_again', ['replaces' => $sample->barcode, 'reason' => $reason]);

            return $new;
        });
    }

    public function store(Sample $sample, string $shelf, ?int $days = null): Sample
    {
        if ($sample->state === 'received') {
            $sample = $this->step($sample, 'testing', []);
        }

        return $this->step($sample, 'stored', ['stored_at' => now(), 'shelf' => $shelf, 'keep_until' => now()->addDays($days ?? (int) Tenant::org()->setting('keep_days'))]);
    }

    public function discard(Sample $sample): Sample
    {
        return $this->step($sample, 'discarded', ['discarded_at' => now()]);
    }

    public function sendOutside(Order $order, OutsideLab $lab): OutsideJob
    {
        return DB::transaction(function () use ($order, $lab) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->update(['state' => Flow::must('test', $order->state, 'outside')]);
            $rate = $lab->rates[(string) $order->test_id] ?? throw new Refused('এই ল্যাবের দর বসানো নেই।', 'NO_RATE');
            $job = OutsideJob::create(['outside_lab_id' => $lab->id, 'order_id' => $order->id, 'cost' => $rate['cost'], 'sent_at' => now(), 'due_at' => now()->addHours($rate['hours'] ?? 24)]);
            $order->update(['outside_id' => $job->id]);
            $order->bill->practice || Ledger::post('outside', [['5010', $job->cost, ['dept' => 'pathology']], ['2400', -$job->cost, ['party' => ['outside_labs', $lab->id]]]], $lab->name, $job);
            Trail::note($order->sample, 'outside', ['lab' => $lab->name]);

            return $job;
        });
    }

    private function step(Sample $sample, string $to, array $set, ?array $note = null): Sample
    {
        return DB::transaction(function () use ($sample, $to, $set, $note) {
            $sample = Sample::whereKey($sample->id)->lockForUpdate()->firstOrFail();
            if (! Flow::can('sample', $sample->state, $to)) {
                throw new Refused(match (true) {
                    $sample->state === 'cancelled' => 'এই টেস্ট বাতিল হয়েছে।',
                    $sample->state === 'waiting' => 'আগে নমুনা নেওয়া হয়েছে বলে লিখুন।',
                    in_array($sample->state, ['rejected', 'retaken'], true) => 'এই নমুনা বাতিল। নতুন নমুনার লেবেল স্ক্যান করুন।',
                    default => 'এই নমুনার এই ধাপ আগেই হয়ে গেছে।',
                }, 'STATE', ['state' => $sample->state], 409);
            }
            $sample->update($set + ['state' => $to]);
            Trail::note($sample, $to, $note);
            if ($to === 'taken') {
                Order::with(['bill', 'test', 'line'])->where('sample_id', $sample->id)->where('state', '!=', 'cancelled')->get()->each(fn (Order $o) => app(ReferralDesk::class)->earn($o));
            }

            return $sample;
        });
    }

    /** Samples outside the licensed address are only taken when the rule of the country and the owner both allow it. */
    public static function homeAllowed(): bool
    {
        return Rule::at('home_collection')['allowed'] && Tenant::org()->setting('home_collection');
    }
}
