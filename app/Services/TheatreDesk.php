<?php

namespace App\Services;

use App\Domain\Flow;
use App\Exceptions\Refused;
use App\Models\Admission;
use App\Models\Birth;
use App\Models\Item;
use App\Models\Member;
use App\Models\Operation;
use App\Models\Patient;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Operations and births. No time is given to a team that is not registered, and nothing starts before the list is ticked. */
final class TheatreDesk
{
    /** Asked aloud before the first cut. */
    public const BEFORE = ['who' => 'রোগীর নাম ও হাতের ফিতা মিলেছে', 'what' => 'কোন অপারেশন, শরীরের কোন জায়গা, সবাই মুখে বলেছেন', 'consent' => 'অপারেশন ও অজ্ঞানের সম্মতিপত্রে সই আছে', 'allergy' => 'ওষুধে অ্যালার্জি আছে কি না জিজ্ঞেস করা হয়েছে', 'fasting' => 'শেষ খাওয়ার সময় জানা আছে', 'anaesthesia' => 'অজ্ঞানের যন্ত্র ও ওষুধ দেখা হয়েছে', 'blood' => 'রক্ত লাগলে কোথায় আছে জানা', 'count' => 'যন্ত্র ও গজ গোনা হয়েছে'];

    /** Asked before the patient leaves the room. */
    public const AFTER = ['count' => 'যন্ত্র, গজ ও সুই গুনে মিলেছে', 'sample' => 'নমুনা থাকলে নাম লিখে রাখা হয়েছে', 'problems' => 'যন্ত্রের সমস্যা হলে লেখা হয়েছে', 'plan' => 'পরের দেখভাল নার্সকে বলা হয়েছে'];

    /** @param array{name: string, starts_at: string, minutes: int, surgeon_id: int, assistant_id: int, anaesthetist_id: int, charge?: int, surgeon_fee?: int} $data */
    public function plan(Admission $a, array $data, ?Operation $old = null): Operation
    {
        return DB::transaction(function () use ($a, $data, $old) {
            in_array($a->state, ['admitted', 'treated'], true) || throw new Refused('এই রোগীর ছাড়পত্র হয়ে গেছে।', 'LEFT', status: 409);
            $old !== null && $old->state !== 'planned' && throw new Refused('শুরু হয়ে যাওয়া অপারেশনের সময় বদলানো যায় না।', 'STARTED', status: 409);
            $from = CarbonImmutable::parse($data['starts_at'])->setTimezone(config('app.timezone'));
            $from->lt(now()->subMinutes(10)) && throw new Refused('পেরিয়ে যাওয়া সময় দেওয়া যায় না।', 'PAST');
            $team = ['surgeon_id' => 'সার্জন', 'assistant_id' => 'সহকারী', 'anaesthetist_id' => 'অজ্ঞানের ডাক্তার'];
            count(array_unique(array_map(fn ($k) => (int) $data[$k], array_keys($team)))) === 3 || throw new Refused('তিনটি কাজে তিনজন আলাদা মানুষ লাগবে।', 'TEAM');
            foreach ($team as $key => $word) {
                $m = Member::where('active', true)->findOrFail($data[$key]);
                $m->isA('doctor') || throw new Refused("$word: $m->name ডাক্তার হিসেবে যোগ করা নেই।", 'TEAM', ['field' => $key]);
                (blank($m->bmdc_no) || $m->bmdc_until === null || $m->bmdc_until->lt($from->startOfDay())) && throw new Refused("$word: $m->name-এর নিবন্ধন নম্বর বা চলতি মেয়াদ নেই, তাই সময় দেওয়া যাবে না।", 'BMDC', ['field' => $key]);
                $busy = Operation::whereIn('state', ['planned', 'started'])->whereKeyNot($old->id ?? 0)->where(fn ($q) => $q->where('surgeon_id', $m->id)->orWhere('assistant_id', $m->id)->orWhere('anaesthetist_id', $m->id))
                    ->where('starts_at', '<', $from->addMinutes($data['minutes']))->get()->contains(fn (Operation $o) => $o->starts_at->addMinutes($o->minutes)->gt($from));
                $busy && throw new Refused("এই সময়ে $m->name আরেক অপারেশনে আছেন।", 'BUSY', ['field' => $key], 409);
            }
            $row = $old ?? new Operation(['admission_id' => $a->id]);
            $row->fill(['name' => $data['name'], 'starts_at' => $from, 'minutes' => $data['minutes'], 'surgeon_id' => $data['surgeon_id'], 'assistant_id' => $data['assistant_id'], 'anaesthetist_id' => $data['anaesthetist_id'], 'charge' => $data['charge'] ?? 0, 'surgeon_fee' => $data['surgeon_fee'] ?? 0])->save();
            Trail::note($row, $old === null ? 'planned' : 'changed');

            return $row;
        });
    }

    /** @param list<string> $ticked */
    public function start(Operation $o, array $ticked): Operation
    {
        return DB::transaction(function () use ($o, $ticked) {
            $o = Operation::with('admission')->whereKey($o->id)->lockForUpdate()->firstOrFail();
            $missing = array_diff(array_keys(self::BEFORE), $ticked);
            $missing === [] || throw new Refused('আগের তালিকার সব কটি দেখা না হলে শুরু লেখা যায় না।', 'LIST', ['missing' => array_values($missing)]);
            foreach (['operation', 'anaesthesia'] as $paper) {
                isset($o->admission->consents[$paper]) || throw new Refused(WardDesk::CONSENTS[$paper].'-এর সম্মতিপত্রে সই নেই।', 'CONSENT', ['paper' => $paper]);
            }
            $o->update(['state' => Flow::must('operation', $o->state, 'started'), 'before' => self::ticks($ticked), 'started_at' => now()]);
            Trail::note($o, 'started');

            return $o;
        });
    }

    /** @param list<string> $ticked @param list<array{item_id: int, qty: int}> $used */
    public function finish(Operation $o, array $ticked, array $used, string $note): Operation
    {
        return DB::transaction(function () use ($o, $ticked, $used, $note) {
            $o = Operation::with(['admission.package', 'admission.bed', 'surgeon'])->whereKey($o->id)->lockForUpdate()->firstOrFail();
            $missing = array_diff(array_keys(self::AFTER), $ticked);
            $missing === [] || throw new Refused('পরের তালিকার সব কটি দেখা না হলে শেষ লেখা যায় না।', 'LIST', ['missing' => array_values($missing)]);
            $o->update(['state' => Flow::must('operation', $o->state, 'done'), 'after' => self::ticks($ticked), 'done_at' => now(), 'note' => $note]);
            $covered = (bool) $o->admission->package?->operation;
            $list = [];
            foreach ($used as $u) {
                $item = Item::findOrFail($u['item_id']);
                app(WardDesk::class)->used($o->admission, $item, $u['qty'], $o, $covered);
                $list[] = ['id' => $item->id, 'name' => $item->name, 'qty' => $u['qty']];
            }
            $o->update(['used' => $list]);
            $o->charge > 0 && app(WardDesk::class)->charge($o->admission, 'ot', 'অপারেশন', $o->charge, "operation:$o->id", 1, $covered);
            app(DoctorDesk::class)->earn($o->surgeon, 'operation', $o->surgeon_fee, '0', $o);
            Trail::note($o, 'done');

            return $o;
        });
    }

    public function cancel(Operation $o, string $why): Operation
    {
        return DB::transaction(function () use ($o, $why) {
            $o = Operation::whereKey($o->id)->lockForUpdate()->firstOrFail();
            $o->update(['state' => Flow::must('operation', $o->state, 'cancelled')]);
            Trail::note($o, 'cancelled', ['why' => $why]);

            return $o;
        });
    }

    /** @param list<string> $ticked @return array<string, array{at: string, by: string}> */
    private static function ticks(array $ticked): array
    {
        return array_fill_keys($ticked, ['at' => now()->toIso8601String(), 'by' => Tenant::member()->name]);
    }

    /**
     * A baby is a patient of its own, tied to the mother by one code on two wrists.
     *
     * @param  array{born_at: string, grams: int, way: string, sex: string, father?: ?string, mother?: ?string, address?: ?string}  $data
     */
    public function born(Admission $mother, array $data): Birth
    {
        return DB::transaction(function () use ($mother, $data) {
            $mother = Admission::with('patient')->whereKey($mother->id)->lockForUpdate()->firstOrFail();
            in_array($mother->state, ['admitted', 'treated'], true) || throw new Refused('এই রোগীর ছাড়পত্র হয়ে গেছে।', 'LEFT', status: 409);
            $mother->patient->sex === 'male' && throw new Refused('মায়ের ভর্তি বাছুন।', 'MOTHER');
            $at = CarbonImmutable::parse($data['born_at'])->setTimezone(config('app.timezone'));
            ($at->gt(now()) || $at->lt($mother->admitted_at->subDay())) && throw new Refused('জন্মের সময় ঠিক নয়।', 'WHEN');
            $n = Birth::where('admission_id', $mother->id)->count() + 1;
            $baby = app(PatientDesk::class)->create(['name' => $mother->patient->name.'-এর শিশু'.($n > 1 ? " $n" : ''), 'sex' => $data['sex'], 'born_on' => $at->format('Y-m-d'), 'phone' => $mother->patient->phone, 'new_for_sure' => true, 'consent' => true]);
            Patient::whereKey($baby->id)->update(['born_at' => $at]);
            do {
                $code = substr(str_shuffle(str_repeat('ACDEFGHJKLMNPQRTUVWXY34679', 3)), 0, 6);
            } while (Birth::where('pair_code', $code)->exists());
            $row = Birth::create(['admission_id' => $mother->id, 'baby_id' => $baby->id, 'pair_code' => $code, 'born_at' => $at, 'grams' => $data['grams'], 'way' => $data['way'], 'details' => array_filter(['father' => $data['father'] ?? null, 'mother' => $data['mother'] ?? $mother->patient->name, 'address' => $data['address'] ?? null, 'sex' => $data['sex']])]);
            Trail::note($row, 'born');

            return $row;
        });
    }
}
