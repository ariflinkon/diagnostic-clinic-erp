<?php

namespace App\Services;

use App\Domain\Flow;
use App\Domain\Money;
use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Doctor;
use App\Models\Earning;
use App\Models\Member;
use App\Models\Order;
use App\Models\Patient;
use App\Models\Serial;
use App\Models\Study;
use App\Models\Test;
use App\Models\Visit;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Times of doctors, serial numbers, the visit itself and what the doctor is owed. */
final class DoctorDesk
{
    public const KINDS = ['new' => 'নতুন', 'old' => 'পুরোনো', 'report' => 'রিপোর্ট দেখানো', 'free' => 'বিনামূল্যে'];

    // ------------------------------------------------------------------ serials

    /** @return array{open: bool, why: ?string, from: ?string, to: ?string, taken: int, left: int} */
    public function day(Doctor $doctor, string $day): array
    {
        $hours = $doctor->hours[CarbonImmutable::parse($day)->dayOfWeekIso] ?? null;
        $taken = Serial::where('doctor_id', $doctor->id)->where('day', $day)->where('state', '!=', 'cancelled')->count();
        $why = match (true) {
            $day < now()->format('Y-m-d') => 'তারিখ পার হয়ে গেছে', in_array($day, $doctor->away ?? [], true) => 'ডাক্তারের ছুটি', ! $hours => 'এই দিন বসেন না', $taken >= $doctor->daily_limit => 'সিরিয়াল শেষ', default => null
        };

        return ['open' => $why === null, 'why' => $why, 'from' => $hours[0] ?? null, 'to' => $hours[1] ?? null, 'taken' => $taken, 'left' => max(0, $doctor->daily_limit - $taken)];
    }

    /** An old patient is one this doctor saw within the days the doctor set. */
    public function kind(Doctor $doctor, int $patient, string $day): string
    {
        $last = Serial::where('doctor_id', $doctor->id)->where('patient_id', $patient)->where('state', 'done')->where('day', '<=', $day)->max('day');

        return $last !== null && CarbonImmutable::parse($last)->addDays($doctor->old_days)->format('Y-m-d') >= $day ? 'old' : 'new';
    }

    public static function fee(Doctor $doctor, string $kind): int
    {
        return match ($kind) {
            'new' => $doctor->fee_new, 'old' => $doctor->fee_old, 'report' => $doctor->fee_report, default => 0
        };
    }

    /** @param array{uuid: string, day: string, kind?: ?string, via?: string, over?: bool, link_hash?: string} $data */
    public function book(Doctor $doctor, Patient $patient, array $data): Serial
    {
        return DB::transaction(function () use ($doctor, $patient, $data) {
            $doctor = Doctor::whereKey($doctor->id)->lockForUpdate()->firstOrFail();
            if ($done = Serial::where('uuid', $data['uuid'])->first()) {
                return $done;
            }
            $doctor->active || throw new Refused('এই ডাক্তারের সিরিয়াল বন্ধ।', 'DOCTOR');
            $day = $this->day($doctor, $data['day']);
            // A person at the counter may squeeze somebody in; nobody can on a day off.
            $day['open'] || ($day['left'] === 0 && ($data['over'] ?? false) && $day['from'] !== null) || throw new Refused($day['why'].'।', $day['left'] === 0 && $day['from'] !== null ? 'FULL' : 'DAY_OFF', status: 409);
            if ($again = Serial::where('doctor_id', $doctor->id)->where('patient_id', $patient->id)->where('day', $data['day'])->whereIn('state', ['taken', 'arrived', 'inside'])->first()) {
                throw new Refused("এই রোগীর আজকের সিরিয়াল আগে থেকেই আছে: নম্বর {$again->no}।", 'AGAIN', ['id' => $again->id], 409);
            }
            $kind = $data['kind'] ?? $this->kind($doctor, $patient->id, $data['day']);
            $years = $patient->born_at?->diffInYears(now()) ?? 0;
            $serial = Serial::create(['uuid' => $data['uuid'], 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'day' => $data['day'], 'no' => (int) Serial::where('doctor_id', $doctor->id)->where('day', $data['day'])->max('no') + 1, 'kind' => $kind, 'fee' => self::fee($doctor, $kind),
                'priority' => $years >= 60 ? 1 : 0, 'via' => $data['via'] ?? 'desk', 'link_hash' => $data['link_hash'] ?? null]);
            Trail::note($serial, 'serial');
            Messenger::serial($serial->setRelation('patient', $patient));

            return $serial;
        });
    }

    public function step(Serial $serial, string $to): Serial
    {
        return DB::transaction(function () use ($serial, $to) {
            $serial = Serial::whereKey($serial->id)->lockForUpdate()->with('doctor')->firstOrFail();
            if ($serial->state === $to) {
                return $serial;
            }
            Flow::can('serial', $serial->state, $to) || throw new Refused('সিরিয়ালের এই ধাপে এখন যাওয়া যায় না।', 'STATE', ['state' => $serial->state], 409);
            if ($to === 'cancelled' && $serial->bill_id !== null) {
                throw new Refused('এই সিরিয়ালের ফি নেওয়া হয়েছে। আগে বিল থেকে ফি বাতিল করুন।', 'BILLED', ['bill' => $serial->bill_id], 409);
            }
            $serial->update(['state' => $to] + (in_array($to, ['arrived', 'inside', 'done'], true) ? ["{$to}_at" => now()] : []));
            $to === 'done' && $this->earnFee($serial);
            Trail::note($serial, "serial_$to");

            return $serial;
        });
    }

    /** Who is called next: urgent and elderly people first, then by number. The time is counted from how long the visits of today really took. */
    public function line(Doctor $doctor, string $day): Collection
    {
        $all = Serial::with(['patient', 'bill'])->where('doctor_id', $doctor->id)->where('day', $day)->orderBy('no')->get();
        $done = $all->filter(fn ($s) => $s->state === 'done' && $s->inside_at !== null);
        $each = $done->count() >= 3 ? max(3, min(45, (int) round($done->avg(fn ($s) => $s->inside_at->diffInMinutes($s->done_at))))) : $doctor->minutes;
        $hours = $doctor->hours[CarbonImmutable::parse($day)->dayOfWeekIso] ?? null;
        $at = CarbonImmutable::parse($day.' '.($hours[0] ?? '17:00'));
        $doctor->late_on?->format('Y-m-d') === $day && $at = $at->addMinutes($doctor->late_minutes);
        $day === now()->format('Y-m-d') && $at = $at->max(now());
        $all->firstWhere('state', 'inside') && $at = $at->addMinutes($each);
        $rank = fn ($s) => [$s->state === 'arrived' ? 0 : 1, -$s->priority, $s->no];
        foreach ($all->whereIn('state', ['taken', 'arrived'])->sortBy($rank)->values() as $i => $s) {
            $s->setAttribute('expected', $at->addMinutes($i * $each)->toIso8601String());
        }

        return $all->sortBy(fn ($s) => [['inside' => 0, 'arrived' => 1, 'taken' => 2, 'absent' => 3, 'done' => 4, 'cancelled' => 5][$s->state], ...$rank($s)])->values();
    }

    // ------------------------------------------------------------------ the visit

    public function visit(Serial $serial): Visit
    {
        return DB::transaction(function () use ($serial) {
            $serial->state === 'taken' && $serial = $this->step($serial, 'arrived');
            $serial->state === 'arrived' && $serial = $this->step($serial, 'inside');
            in_array($serial->state, ['inside', 'done'], true) || throw new Refused('এই সিরিয়াল বাতিল বা অনুপস্থিত।', 'STATE', status: 409);

            return Visit::firstOrCreate(['serial_id' => $serial->id], ['patient_id' => $serial->patient_id, 'doctor_id' => $serial->doctor_id]);
        });
    }

    /** @param array<string, mixed> $data @return array{visit: Visit, warnings: list<string>} */
    public function save(Visit $visit, array $data, bool $finish): array
    {
        return DB::transaction(function () use ($visit, $data, $finish) {
            $visit = Visit::whereKey($visit->id)->lockForUpdate()->with(['patient', 'doctor'])->firstOrFail();
            $visit->finished_at !== null && $visit->finished_at->lt(now()->subDay()) && throw new Refused('পুরোনো ব্যবস্থাপত্র বদলানো যায় না। নতুন সিরিয়ালে লিখুন।', 'OLD', status: 409);
            $visit->bill_id !== null && array_diff($visit->test_ids ?? [], $data['test_ids'] ?? []) !== [] && throw new Refused('লেখা টেস্টের বিল হয়ে গেছে, তাই বাদ দেওয়া যায় না।', 'BILLED', status: 409);
            isset($data['test_ids']) && $data['test_ids'] = Test::where('active', true)->whereIn('id', $data['test_ids'])->pluck('id')->all();
            $data['medicines'] = array_values(array_filter($data['medicines'] ?? [], fn ($m) => filled($m['name'] ?? null)));
            $visit->fill(collect($data)->only(['complaints', 'examination', 'vitals', 'diagnosis', 'advice', 'medicines', 'test_ids', 'follow_up'])->all());
            $finish && $visit->finished_at ??= now();
            $visit->save();
            foreach (['allergies', 'conditions'] as $key) {
                array_key_exists($key, $data) && $data[$key] !== $visit->patient->$key && $visit->patient->update([$key => $data[$key]]);
            }
            $finish && $visit->serial_id !== null && $visit->serial->state === 'inside' && $this->step($visit->serial, 'done');
            Trail::note($visit, $finish ? 'visit_done' : 'visit_saved');

            return ['visit' => $visit, 'warnings' => self::warnings($visit)];
        });
    }

    /** Only what the doctor wrote is compared with what the doctor wrote. Nothing is looked up and no dose is judged. @return list<string> */
    public static function warnings(Visit $visit): array
    {
        $out = $seen = [];
        $plain = fn (string $s) => trim(preg_replace('/[\d.]+\s*(mg|mcg|ml|gm?|iu)?\b|\b(tab|cap|syp|inj|susp|cream|drop)s?\b\.?/iu', '', mb_strtolower($s)));
        $allergies = array_filter(array_map(fn ($a) => trim(mb_strtolower($a)), preg_split('/[,;।\n]+/u', (string) $visit->patient->allergies)), fn ($a) => mb_strlen($a) > 2);
        foreach ($visit->medicines ?? [] as $m) {
            $names = array_unique(array_filter([$plain($m['name']), $plain((string) ($m['generic'] ?? ''))]));
            foreach ($names as $name) {
                isset($seen[$name]) && $out[] = "একই ওষুধ দুবার: {$m['name']}";
                foreach ($allergies as $a) {
                    (str_contains($name, $a) || str_contains($a, $name)) && $out[] = "রোগীর অ্যালার্জিতে লেখা আছে \"$a\": {$m['name']}";
                }
            }
            foreach ($names as $name) {
                $seen[$name] = true;
            }
        }
        $last = Visit::where('patient_id', $visit->patient_id)->where('id', '<', $visit->id)->whereNotNull('finished_at')->latest('id')->first();
        $until = $last === null ? [] : array_filter($last->medicines ?? [], fn ($m) => (int) ($m['days'] ?? 0) > 0 && $last->finished_at->addDays((int) $m['days'])->isFuture());
        foreach ($visit->medicines ?? [] as $m) {
            foreach ($until as $old) {
                $plain($old['name']) === $plain($m['name']) && $out[] = "আগের ব্যবস্থাপত্রের {$m['name']} এখনো চলার কথা";
            }
        }

        return array_values(array_unique($out));
    }

    // ------------------------------------------------------------------ what the doctor is owed

    public function earnFee(Serial $serial): ?Earning
    {
        $line = $serial->bill_id === null ? null : BillLine::where('bill_id', $serial->bill_id)->where('item_type', 'fee')->where('item_id', $serial->id)->whereNull('cancelled_at')->first();

        return $line === null || $serial->bill->practice ? null : $this->earn($serial->doctor->member, 'chamber', $line->price - $line->discount, $serial->doctor->centre_percent, $serial);
    }

    public function earnReading(Order $order, Member $approver): ?Earning
    {
        $reader = Study::where('order_id', $order->id)->first()?->reader ?? $approver;

        return $order->test->reader_fee === 0 || $order->bill->practice ? null : $this->earn($reader, 'reading', $order->test->reader_fee, '0', $order);
    }

    /** One earning for one piece of work, however often it is asked for. */
    public function earn(Member $member, string $kind, int $gross, string $centre, object $ref): ?Earning
    {
        if ($gross <= 0 || ($done = Earning::where('kind', $kind)->where('ref_type', $ref->getTable())->where('ref_id', $ref->id)->first())) {
            return $done ?? null;
        }
        $keeps = Money::percent($gross, $centre);
        $tax = Money::percent($gross - $keeps, Doctor::where('member_id', $member->id)->value('tax_percent') ?? '0');
        $amount = $gross - $keeps - $tax;
        if ($gross === $keeps) {
            return null;
        }
        $entry = Ledger::post('doctor_share', [['5020', $gross - $keeps, ['dept' => $kind === 'reading' ? 'imaging' : 'doctor']], ['2100', -$amount, ['party' => ['members', $member->id]]], ['2600', -$tax, ['party' => ['members', $member->id]]]], $member->name, $ref);

        return Earning::create(['member_id' => $member->id, 'kind' => $kind, 'ref_type' => $ref->getTable(), 'ref_id' => $ref->id, 'day' => now()->format('Y-m-d'), 'gross' => $gross, 'centre' => $keeps, 'tax' => $tax, 'amount' => $amount, 'entry_id' => $entry->id]);
    }

    /** Pays everything that is owed until a day, once. */
    public function pay(Member $member, string $until, string $method): int
    {
        return DB::transaction(function () use ($member, $until, $method) {
            $rows = Earning::where('member_id', $member->id)->whereNull('paid_entry_id')->where('day', '<=', $until)->lockForUpdate()->get();
            $sum = $rows->sum('amount');
            $sum > 0 || throw new Refused('এই তারিখ পর্যন্ত পাওনা নেই।', 'NOTHING');
            $entry = Ledger::post('doctor_paid', [['2100', $sum, ['party' => ['members', $member->id]]], [Ledger::METHODS[$method], -$sum]], $member->name, $member);
            Earning::whereIn('id', $rows->pluck('id'))->update(['paid_entry_id' => $entry->id]);
            Trail::note($member, 'earnings_paid', ['amount' => $sum]);

            return $sum;
        });
    }

    /** Tests a doctor wrote that nobody made a bill for yet. */
    public static function requests(): Collection
    {
        return Visit::with(['patient', 'doctor.member'])->whereNull('bill_id')->whereNotNull('test_ids')->where('updated_at', '>', now()->subDays(7))->latest('updated_at')->limit(60)->get()->filter(fn ($v) => $v->test_ids !== [])->values();
    }

    public static function billed(int $visit, Bill $bill): void
    {
        Visit::whereKey($visit)->where('patient_id', $bill->patient_id)->whereNull('bill_id')->update(['bill_id' => $bill->id]);
    }
}
