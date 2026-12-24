<?php

namespace App\Services;

use App\Domain\Digits;
use App\Domain\Flow;
use App\Exceptions\Refused;
use App\Models\Admission;
use App\Models\AdmissionPayment;
use App\Models\Bed;
use App\Models\Bill;
use App\Models\Charge;
use App\Models\Counter;
use App\Models\Item;
use App\Models\Member;
use App\Models\Package;
use App\Models\Patient;
use App\Models\Stay;
use App\Models\WardLog;
use App\Models\WardOrder;
use App\Support\Series;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Beds, admission, the book of the nurse, the running bill and leaving. An advance is money we owe (2300) until the bill is settled;
 * every charge is booked on the day it is made, so relatives see the same sum every day and none comes as a surprise at the end.
 */
final class WardDesk
{
    /** How somebody may leave. */
    public const WAYS = ['home' => 'সুস্থ বা উন্নতি', 'referred' => 'অন্য হাসপাতালে রেফার', 'left' => 'নিজ ইচ্ছায় চলে যাওয়া', 'died' => 'মৃত্যু'];

    /** Papers a patient or guardian signs. The words of the papers are the clinic's own. */
    public const CONSENTS = ['admission' => 'ভর্তি ও চিকিৎসা', 'operation' => 'অপারেশন', 'anaesthesia' => 'অজ্ঞান করা', 'blood' => 'রক্ত দেওয়া', 'left' => 'নিজ ইচ্ছায় চলে যাওয়া'];

    /** @param array{patient_id?: ?int, patient?: ?array<string, mixed>, doctor_id: int, bed_id: int, package_id?: ?int, guardian: string, guardian_phone?: ?string, reason?: ?string, consents: list<string>, advance?: int, method?: ?string, uuid: string} $data */
    public function admit(array $data, ?Counter $counter): Admission
    {
        return DB::transaction(function () use ($data, $counter) {
            Access::mustBeOpen(Tenant::org());
            Access::needs(Tenant::org(), 'clinic', 'ভর্তি');
            $no = null;
            if ($done = AdmissionPayment::where('uuid', $data['uuid'])->first()) {
                return $done->admission;
            }
            in_array('admission', $data['consents'], true) || throw new Refused('ভর্তির সম্মতিপত্রে সই নিয়ে টিক দিন।', 'CONSENT');
            $patient = isset($data['patient_id']) ? Patient::whereNull('merged_into')->findOrFail($data['patient_id']) : app(PatientDesk::class)->create($data['patient']);
            Admission::where('patient_id', $patient->id)->whereNotIn('state', ['discharged'])->exists() && throw new Refused('এই রোগী এখনই ভর্তি আছেন।', 'ALREADY', status: 409);
            $doctor = Member::where('active', true)->findOrFail($data['doctor_id']);
            $doctor->isA('doctor') || throw new Refused('ভর্তি করতে একজন ডাক্তার বাছুন।', 'DOCTOR');
            $package = isset($data['package_id']) ? Package::where('active', true)->findOrFail($data['package_id']) : null;
            $bed = $this->take($data['bed_id']);
            $no = 'AD-'.str_pad((string) Series::next('next_admission'), 5, '0', STR_PAD_LEFT);
            $a = Admission::create(['no' => $no, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'bed_id' => $bed->id, 'package_id' => $package?->id, 'state' => 'admitted', 'guardian' => $data['guardian'],
                'guardian_phone' => $data['guardian_phone'] ?? null, 'reason' => $data['reason'] ?? null, 'consents' => $this->signed($data['consents']), 'admitted_at' => now()]);
            Stay::create(['admission_id' => $a->id, 'bed_id' => $bed->id, 'from_at' => now(), 'rate' => $bed->rate]);
            $package === null || $this->charge($a, 'package', $package->name, $package->price, 'package:'.$package->id);
            ($data['advance'] ?? 0) > 0 && $this->pay($a, ['uuid' => $data['uuid'], 'amount' => $data['advance'], 'method' => $data['method'] ?? 'cash'], $counter);
            Trail::note($a, 'admitted', ['bed' => $bed->label]);

            return $a;
        });
    }

    /** @param list<string> $kinds @return array<string, array{at: string, by: int}> */
    private function signed(array $kinds): array
    {
        return array_fill_keys(array_intersect($kinds, array_keys(self::CONSENTS)), ['at' => now()->toIso8601String(), 'by' => Tenant::member()->id]);
    }

    public function consent(Admission $a, string $kind): Admission
    {
        return DB::transaction(function () use ($a, $kind) {
            $a = $this->lock($a);
            $a->update(['consents' => ($a->consents ?? []) + $this->signed([$kind])]);
            Trail::note($a, 'consent', ['kind' => $kind]);

            return $a;
        });
    }

    private function take(int $id): Bed
    {
        $bed = Bed::whereKey($id)->where('active', true)->lockForUpdate()->firstOrFail();
        $bed->state === 'free' || throw new Refused($bed->state === 'busy' ? "বেড $bed->label-এ রোগী আছেন।" : "বেড $bed->label পরিষ্কার হচ্ছে।", 'BED', status: 409);
        $bed->update(['state' => 'busy']);

        return $bed;
    }

    /** Free after cleaning; or taken away for a while. */
    public function cleaned(Bed $bed, bool $clean): Bed
    {
        return DB::transaction(function () use ($bed, $clean) {
            $bed = Bed::whereKey($bed->id)->lockForUpdate()->firstOrFail();
            $bed->state === 'busy' && throw new Refused('এই বেডে রোগী আছেন।', 'BED', status: 409);
            $bed->update(['state' => $clean ? 'free' : 'cleaning']);

            return $bed;
        });
    }

    public function move(Admission $a, int $bedId): Admission
    {
        return DB::transaction(function () use ($a, $bedId) {
            $a = $this->lock($a);
            $this->inside($a);
            $a->bed_id === $bedId && throw new Refused('রোগী এই বেডেই আছেন।', 'SAME');
            $this->nights($a);
            $bed = $this->take($bedId);
            Stay::where('admission_id', $a->id)->whereNull('to_at')->update(['to_at' => now()]);
            Bed::whereKey($a->bed_id)->update(['state' => 'cleaning']);
            Stay::create(['admission_id' => $a->id, 'bed_id' => $bed->id, 'from_at' => now(), 'rate' => $bed->rate]);
            Trail::note($a, 'moved', ['from' => $a->bed_id, 'to' => $bed->id]);
            $a->update(['bed_id' => $bed->id]);

            return $a;
        });
    }

    private function lock(Admission $a): Admission
    {
        return Admission::whereKey($a->id)->lockForUpdate()->firstOrFail();
    }

    private function inside(Admission $a): void
    {
        in_array($a->state, ['admitted', 'treated', 'discharge_ordered'], true) || throw new Refused('এই রোগীর ছাড়পত্র হয়ে গেছে।', 'LEFT', status: 409);
    }

    // ------------------------------------------------------------------ the book of the nurse

    /** Only a doctor writes what is to be given. @param array{kind: string, text: string, times?: list<string>, item_id?: ?int} $data */
    public function order(Admission $a, array $data): WardOrder
    {
        return DB::transaction(function () use ($a, $data) {
            $a = $this->lock($a);
            $this->inside($a);
            Tenant::member()->isA('doctor') || throw new Refused('নির্দেশ শুধু ডাক্তার লিখতে পারেন।', 'FORBIDDEN', status: 403);
            isset($data['item_id']) && Item::where('kind', '!=', 'reagent')->findOrFail($data['item_id']);
            $a->state === 'admitted' && $a->update(['state' => Flow::must('admission', $a->state, 'treated')]);

            return WardOrder::create(['admission_id' => $a->id, 'kind' => $data['kind'], 'text' => $data['text'], 'times' => array_values(array_unique($data['times'] ?? [])), 'item_id' => $data['item_id'] ?? null, 'member_id' => Tenant::member()->id]);
        });
    }

    public function stop(WardOrder $order): void
    {
        Tenant::member()->isA('doctor') || throw new Refused('নির্দেশ শুধু ডাক্তার বন্ধ করতে পারেন।', 'FORBIDDEN', status: 403);
        WardOrder::whereKey($order->id)->whereNull('stopped_at')->update(['stopped_at' => now()]);
        Trail::note($order, 'stopped');
    }

    /**
     * What was given, at which of the written times. Never something the doctor did not write, and never the same time twice.
     *
     * @param  array{slot?: ?string, given: bool, why?: ?string, qty?: int, witness_id?: ?int}  $data
     */
    public function give(WardOrder $order, array $data): WardLog
    {
        return DB::transaction(function () use ($order, $data) {
            $a = $this->lock($order->admission);
            $this->inside($a);
            $order = WardOrder::with('item')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->stopped_at === null || throw new Refused('ডাক্তার এই নির্দেশ বন্ধ করেছেন।', 'STOPPED', status: 409);
            $slot = $data['slot'] ?? null;
            ($order->times ?? []) !== [] && ! in_array($slot, $order->times, true) && throw new Refused('ডাক্তারের লেখা সময় বাছুন।', 'SLOT');
            $data['given'] || filled($data['why'] ?? null) || throw new Refused('না দেওয়ার কারণ লিখুন।', 'WHY');
            if ($slot !== null && ($old = $this->today($order)->first(fn (WardLog $l) => ($l->data['slot'] ?? null) === $slot))) {
                throw new Refused($slot.'-এর ঘর '.$old->member->name.' আগেই পূরণ করেছেন।', 'TWICE', status: 409);
            }
            $item = $data['given'] ? $order->item : null;
            $witness = null;
            if ($item?->controlled) {
                $witness = Member::where('active', true)->find($data['witness_id'] ?? 0);
                ($witness === null || $witness->id === Tenant::member()->id || array_intersect($witness->roles, ['nurse', 'doctor', 'owner', 'manager']) === []) && throw new Refused('নিয়ন্ত্রিত ওষুধে সামনে থাকা আরেকজন নার্স বা ডাক্তারের নাম দিন।', 'WITNESS');
            }
            $qty = $item === null ? 0 : max(1, (int) ($data['qty'] ?? 1));
            $log = WardLog::create(['admission_id' => $a->id, 'ward_order_id' => $order->id, 'kind' => 'given', 'data' => ['given' => $data['given'], 'why' => $data['why'] ?? null, 'slot' => $slot, 'qty' => $qty, 'witness' => $witness?->name], 'member_id' => Tenant::member()->id, 'at' => now()]);
            $item === null || $this->used($a, $item, $qty, $log);

            return $log;
        });
    }

    /** @return Collection<int, WardLog> */
    public function today(WardOrder $order): Collection
    {
        return WardLog::with('member')->where('ward_order_id', $order->id)->where('at', '>=', now()->startOfDay())->get();
    }

    /** From the shelf of the ward: only lots that are in date, and onto the running bill. */
    public function used(Admission $a, Item $item, int $qty, object $ref, bool $covered = false): void
    {
        app(StockDesk::class)->use($item, $qty, 'ward', $ref, $a->no, strict: true);
        $item->sell > 0 && $this->charge($a, 'drug', $item->name, $item->sell * $qty, null, $qty, $covered || (bool) $a->package?->drugs);
    }

    /** Vitals, fluids, notes and handing over. What a nurse saw or did, not an order. @param array<string, mixed> $data */
    public function write(Admission $a, string $kind, array $data): WardLog
    {
        $this->inside($a);
        $data = array_filter($data, fn ($v) => $v !== null && $v !== '');
        $data === [] && throw new Refused('কিছু লেখা হয়নি।', 'EMPTY');

        return WardLog::create(['admission_id' => $a->id, 'kind' => $kind, 'data' => $data, 'member_id' => Tenant::member()->id, 'at' => now()]);
    }

    // ------------------------------------------------------------------ the running bill

    /** One charge, booked at once. What a package covers is shown with nothing to pay. */
    public function charge(Admission $a, string $kind, string $name, int $amount, ?string $ref = null, int $qty = 1, bool $covered = false, ?string $day = null, ?string $uuid = null): Charge
    {
        return DB::transaction(function () use ($a, $kind, $name, $amount, $ref, $qty, $covered, $day, $uuid) {
            $uuid ??= (string) Str::uuid();
            if ($done = Charge::where('uuid', $uuid)->first() ?? ($ref === null ? null : Charge::where('admission_id', $a->id)->where('ref', $ref)->first())) {
                return $done;
            }
            $amount = $covered ? 0 : $amount;
            $entry = $amount === 0 ? null : Ledger::post('ward', [['1100', $amount, ['party' => ['patients', $a->patient_id]]], [$amount < 0 ? '4900' : '4030', -$amount, ['dept' => 'clinic']]], $a->no, $a, branch: $a->bed?->branch_id);

            return Charge::create(['uuid' => $uuid, 'admission_id' => $a->id, 'day' => $day ?? now()->format('Y-m-d'), 'kind' => $kind, 'name' => $name, 'qty' => $qty, 'amount' => $amount, 'ref' => $ref, 'in_package' => $covered, 'member_id' => Tenant::known() ? Tenant::member()?->id : null, 'entry_id' => $entry?->id]);
        });
    }

    /** Something the desk adds by hand, before the bill is settled. */
    public function add(Admission $a, string $uuid, string $name, int $amount, int $qty): Charge
    {
        return DB::transaction(function () use ($a, $uuid, $name, $amount, $qty) {
            $a = $this->lock($a);
            $this->open($a);
            $amount > 0 || throw new Refused('টাকার পরিমাণ লিখুন।', 'AMOUNT');

            return $this->charge($a, 'service', $name, $amount * $qty, null, $qty, uuid: $uuid);
        });
    }

    /** A wrong charge is taken back with its opposite. Nothing is deleted. */
    public function undo(Charge $charge, string $why): Charge
    {
        return DB::transaction(function () use ($charge, $why) {
            $a = $this->lock($charge->admission);
            $this->open($a);
            ($charge->kind === 'undo' || $charge->amount <= 0) && throw new Refused('এই লাইন ফেরানো যায় না।', 'KIND');
            Charge::where('admission_id', $a->id)->where('ref', "undo:$charge->id")->exists() && throw new Refused('এটি আগেই বাদ দেওয়া হয়েছে।', 'TWICE', status: 409);
            $entry = Ledger::post('ward_back', [['1100', -$charge->amount, ['party' => ['patients', $a->patient_id]]], ['4030', $charge->amount, ['dept' => 'clinic']]], "$a->no: $why", $a, branch: $a->bed?->branch_id);

            return Charge::create(['uuid' => (string) Str::uuid(), 'admission_id' => $a->id, 'day' => now()->format('Y-m-d'), 'kind' => 'undo', 'name' => "$charge->name বাদ: $why", 'amount' => -$charge->amount, 'ref' => "undo:$charge->id", 'member_id' => Tenant::member()->id, 'entry_id' => $entry->id]);
        });
    }

    public function discount(Admission $a, int $amount, string $why): Charge
    {
        return DB::transaction(function () use ($a, $amount, $why) {
            $a = $this->lock($a);
            $this->open($a);
            $gross = (int) Charge::where('admission_id', $a->id)->where('kind', '!=', 'discount')->sum('amount');
            $given = -(int) Charge::where('admission_id', $a->id)->where('kind', 'discount')->sum('amount');
            $most = Tenant::member()->isA('owner') ? $gross : intdiv($gross * (int) round((float) Tenant::member()->discount_limit * 100), 10000);
            ($amount <= 0 || $given + $amount > $most) && throw new Refused('এই ছাড় আপনার সীমার বাইরে।', 'LIMIT', ['most' => max(0, $most - $given)], 403);

            return $this->charge($a, 'discount', "ছাড়: $why", -$amount);
        });
    }

    private function open(Admission $a): void
    {
        in_array($a->state, ['settled', 'discharged'], true) && throw new Refused('হিসাব শেষ হয়ে গেছে, নতুন কিছু যোগ হবে না।', 'SETTLED', status: 409);
    }

    /**
     * One charge for every night in a bed, at the price of the bed on that night, and one night at least. Safe to run any number of times.
     */
    public function nights(Admission $a, ?CarbonImmutable $until = null): void
    {
        if (in_array($a->state, ['settled', 'discharged'], true)) {
            return;
        }
        $until = ($until ?? CarbonImmutable::now())->startOfDay();
        // Somebody who came and leaves on one day still had the bed. Known as soon as the doctor signs, so the desk asks for all of it at once.
        $first = CarbonImmutable::parse($a->admitted_at)->startOfDay()->addDay();
        $a->discharge_by !== null && $until->lt($first) && $until = $first;
        $stays = Stay::with('bed')->where('admission_id', $a->id)->orderBy('from_at')->orderBy('id')->get();
        $free = $a->package?->bed_days ?? 0;
        for ($night = CarbonImmutable::parse($a->admitted_at)->startOfDay(), $n = 1; $night->lt($until); $night = $night->addDay(), $n++) {
            $end = $night->addDay();
            // The bed the patient lay in when the day ended.
            $stay = $stays->last(fn (Stay $s) => $s->from_at->lt($end)) ?? $stays->first();
            $this->charge($a, 'bed', ($stay->bed->kind === 'cabin' ? 'কেবিন ' : 'বেড ').$stay->bed->label, $stay->rate, 'bed:'.$night->format('Y-m-d'), 1, $n <= $free, $night->format('Y-m-d'));
        }
    }

    /** @param array{uuid: string, amount: int, method: string, note?: ?string} $data amount below zero gives back */
    public function pay(Admission $a, array $data, ?Counter $counter): AdmissionPayment
    {
        return DB::transaction(function () use ($a, $data, $counter) {
            if ($done = AdmissionPayment::where('uuid', $data['uuid'])->first()) {
                return $done;
            }
            $a = $this->lock($a);
            $after = in_array($a->state, ['settled', 'discharged'], true);
            $sum = $this->sums($a);
            $amount = $data['amount'];
            $amount === 0 && throw new Refused('টাকার পরিমাণ লিখুন।', 'AMOUNT');
            $after && $amount > $sum['due'] && throw new Refused('নেওয়া টাকা বাকির চেয়ে বেশি হতে পারে না।', 'TOO_MUCH', ['due' => $sum['due']]);
            $amount < 0 && -$amount > ($after ? 0 : $sum['paid']) && throw new Refused('জমার চেয়ে বেশি ফেরত দেওয়া যায় না।', 'TOO_MUCH');
            $entry = Ledger::post($amount > 0 ? 'advance' : 'refund', [[Ledger::METHODS[$data['method']], $amount], [$after ? '1100' : '2300', -$amount, ['party' => ['patients', $a->patient_id]]]], $a->no, $a, branch: $a->bed?->branch_id, uuid: $data['uuid']);
            Trail::note($a, 'paid', ['amount' => $amount, 'method' => $data['method']]);

            return AdmissionPayment::create(['uuid' => $data['uuid'], 'admission_id' => $a->id, 'method' => $data['method'], 'amount' => $amount, 'note' => $data['note'] ?? null, 'shift_id' => app(BillDesk::class)->shift($counter)?->id, 'member_id' => Tenant::member()->id, 'entry_id' => $entry->id]);
        });
    }

    /** Bills of tests that were made while the patient lay here. They have their own numbers; the relatives still see one sum. @return Collection<int, Bill> */
    public function bills(Admission $a): Collection
    {
        return Bill::where('patient_id', $a->patient_id)->where('practice', false)->where('created_at', '>=', $a->admitted_at)->when($a->ended_at, fn ($q, $end) => $q->where('created_at', '<=', $end))->whereNull('corporate_id')->orderBy('id')->get();
    }

    /** @return array{charges: int, paid: int, bills: int, bills_due: int, due: int} due is below zero while an advance is left */
    public function sums(Admission $a): array
    {
        $charges = (int) Charge::where('admission_id', $a->id)->sum('amount');
        $paid = (int) AdmissionPayment::where('admission_id', $a->id)->sum('amount');
        $bills = $this->bills($a);
        $owed = $bills->sum(fn (Bill $b) => $b->due());

        return ['charges' => $charges, 'paid' => $paid, 'bills' => (int) $bills->sum('net'), 'bills_due' => $owed, 'due' => $charges + $owed - $paid];
    }

    /**
     * Closes the bill: the nights so far, the bills of tests out of the advance, the advance against the charges, and the rest given back or left as a debt with a reason.
     */
    public function settle(Admission $a, string $method, ?string $why, ?Counter $counter): Admission
    {
        return DB::transaction(function () use ($a, $method, $why, $counter) {
            $a = $this->lock($a);
            $to = Flow::must('admission', $a->state, 'settled');
            $a->discharge_by === null && throw new Refused('আগে ডাক্তার ছাড়পত্রে সই করবেন।', 'NOT_SIGNED');
            $this->nights($a);
            $sum = $this->sums($a);
            if ($sum['due'] > 0 && (blank($why) || ! Tenant::member()->may('bill.approve'))) {
                throw new Refused('এখনো '.Digits::bn((string) intdiv($sum['due'] + 99, 100)).' টাকা বাকি। টাকা নিন, না হলে মালিক কারণ লিখে বাকি রাখবেন।', 'DUE', ['due' => $sum['due']]);
            }
            $left = $sum['paid'] - $sum['charges'];
            foreach ($this->bills($a) as $bill) {
                $part = min($left, $bill->due());
                if ($part > 0) {
                    $this->pay($a, ['uuid' => (string) Str::uuid(), 'amount' => -$part, 'method' => $method, 'note' => $bill->no], $counter);
                    app(BillDesk::class)->pay($bill, ['method' => $method, 'amount' => $part]);
                    $left -= $part;
                }
            }
            $left > 0 && $this->pay($a, ['uuid' => (string) Str::uuid(), 'amount' => -$left, 'method' => $method, 'note' => 'বাড়তি অগ্রিম ফেরত'], $counter);
            $held = (int) AdmissionPayment::where('admission_id', $a->id)->sum('amount');
            $held > 0 && Ledger::post('settle', [['2300', $held, ['party' => ['patients', $a->patient_id]]], ['1100', -$held, ['party' => ['patients', $a->patient_id]]]], $a->no, $a, branch: $a->bed?->branch_id);
            $a->update(['state' => $to]);
            Trail::note($a, 'settled', array_filter(['due' => max(0, $sum['due']), 'why' => $why]));

            return $a;
        });
    }

    // ------------------------------------------------------------------ leaving

    /**
     * The paper to take home. A doctor signs it with the PIN; without that nobody leaves.
     *
     * @param  array{way: string, diagnosis: string, treatment: string, medicines?: list<string>, advice?: ?string, return_on?: ?string}  $data
     */
    public function discharge(Admission $a, array $data, string $pin): Admission
    {
        return DB::transaction(function () use ($a, $data, $pin) {
            $me = Tenant::member();
            $me->isA('doctor') && filled($me->bmdc_no) || throw new Refused('ছাড়পত্রে সই করতে নিবন্ধন নম্বরসহ ডাক্তার লাগবে।', 'DOCTOR', status: 403);
            $me->bmdc_until !== null && $me->bmdc_until->lt(today()) && throw new Refused('আপনার নিবন্ধনের মেয়াদ শেষ।', 'BMDC', status: 403);
            Pins::check($me, $pin);
            $a = $this->lock($a);
            $this->nights($a);
            $a->operations()->whereIn('state', ['planned', 'started'])->exists() && throw new Refused('এই রোগীর একটি অপারেশন এখনো শেষ বা বাতিল লেখা হয়নি।', 'OPERATION');
            $a->state === 'admitted' && $data['way'] === 'home' && $a->update(['state' => 'treated']);
            $to = $data['way'] === 'home' ? 'discharge_ordered' : $data['way'];
            $a->update(['state' => Flow::must('admission', $a->state, $to), 'discharge' => $data, 'discharge_by' => $me->id, 'discharge_at' => now()]);
            WardOrder::where('admission_id', $a->id)->whereNull('stopped_at')->update(['stopped_at' => now()]);
            Trail::note($a, 'discharge_signed', ['way' => $data['way']]);

            return $a;
        });
    }

    /** The doctor changes their mind before the bill is settled. */
    public function keep(Admission $a): Admission
    {
        return DB::transaction(function () use ($a) {
            Tenant::member()->isA('doctor') || throw new Refused('শুধু ডাক্তার পারেন।', 'FORBIDDEN', status: 403);
            $a = $this->lock($a);
            $a->update(['state' => Flow::must('admission', $a->state, 'treated'), 'discharge_by' => null, 'discharge_at' => null]);
            Trail::note($a, 'kept');

            return $a;
        });
    }

    /** Out of the door. A mother and her baby are matched by the code on both wrists. @param list<string> $pairs */
    public function leave(Admission $a, array $pairs): Admission
    {
        return DB::transaction(function () use ($a, $pairs) {
            $a = $this->lock($a);
            $to = Flow::must('admission', $a->state, 'discharged');
            $codes = $a->births()->pluck('pair_code')->map(fn ($c) => strtoupper($c))->sort()->values()->all();
            $seen = collect($pairs)->map(fn ($c) => strtoupper(trim($c)))->unique()->sort()->values()->all();
            $codes === $seen || throw new Refused('মা ও শিশুর হাতের কোড মিলছে না। দুজনের হাতের ফিতা মিলিয়ে আবার লিখুন।', 'PAIR');
            Stay::where('admission_id', $a->id)->whereNull('to_at')->update(['to_at' => now()]);
            Bed::whereKey($a->bed_id)->update(['state' => 'cleaning']);
            $a->update(['state' => $to, 'ended_at' => now()]);
            Trail::note($a, 'left');

            return $a;
        });
    }

    /** Charges the nights of everybody who lies here, soon after midnight. */
    public function midnight(): void
    {
        Admission::with('package')->whereNotIn('state', ['settled', 'discharged'])->get()->each(fn (Admission $a) => DB::transaction(fn () => $this->nights($this->lock($a))));
    }
}
