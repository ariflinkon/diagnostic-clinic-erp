<?php

namespace App\Services;

use App\Domain\Digits;
use App\Domain\Phone;
use App\Exceptions\Refused;
use App\Models\Event;
use App\Models\Patient;
use App\Support\Search;
use App\Support\Series;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PatientDesk
{
    /** Tables that name a patient. Merging moves these rows, and separating them moves the same rows back. */
    private const TABLES = ['bills', 'samples', 'orders', 'results', 'criticals', 'reports', 'studies', 'serials', 'visits', 'admissions', 'wishes'];

    /** @param array{name: string, phone?: ?string, sex?: ?string, age?: ?string, born_on?: ?string, same?: ?bool} $data */
    public function create(array $data): Patient
    {
        return DB::transaction(function () use ($data) {
            $name = trim($data['name']);
            if (Search::words($name) === []) {
                throw new Refused('রোগীর নাম লিখুন।', 'NAME');
            }
            if (filled($data['phone'] ?? null) && (($phone = Phone::normal($data['phone'])) === null || (Phone::nobody($phone) && ! Tenant::org()->is_demo))) {
                throw new Refused('ফোন নম্বরটি ১১ সংখ্যার নয়।', 'PHONE');
            }
            if (! ($data['new_for_sure'] ?? false) && ($alike = $this->alike($name, $data['phone'] ?? null))->isNotEmpty()) {
                throw new Refused('একই রোগী? কাছাকাছি নামের রোগী আগে থেকেই আছে।', 'ALIKE', ['patients' => $alike->map->brief()->values()], 409);
            }
            [$born, $kind] = self::born($data['born_on'] ?? null, $data['age'] ?? null);

            return Patient::create(['code' => 'P-'.Series::next('next_patient'), 'name' => $name, 'phone' => $data['phone'] ?? null, 'sex' => $data['sex'] ?? null, 'born_at' => $born, 'born_kind' => $kind,
                'address' => $data['address'] ?? null, 'nid' => $data['nid'] ?? null, 'allergies' => $data['allergies'] ?? null, 'conditions' => $data['conditions'] ?? null, 'consent_at' => ($data['consent'] ?? false) ? now() : null]);
        });
    }

    /** @return Collection<int, Patient> patients on the same phone with a name that sounds close */
    public function alike(string $name, ?string $phone): Collection
    {
        $phone = $phone === null ? null : Phone::normal($phone);

        return $phone === null ? new Collection : Patient::where('phone_hash', Search::phone($phone))->whereNull('merged_into')->get()->filter(fn (Patient $p) => Search::alike($p->name, $name));
    }

    /**
     * A date of birth ("2026-12-24" or "2026-12-24 08:30"), or an age: "34", "34y", "5m", "12d", "6h", also "৩৪ বছর".
     *
     * @return array{?CarbonImmutable, string}
     */
    public static function born(?string $date, ?string $age): array
    {
        if (filled($date)) {
            $born = CarbonImmutable::parse(Digits::en($date));
            if ($born->isFuture() || $born->lt(now()->subYears(125))) {
                throw new Refused('জন্মতারিখ ঠিক নয়।', 'BIRTH');
            }

            return [$born, strlen(trim($date)) > 10 ? 'time' : 'date'];
        }
        if (blank($age)) {
            return [null, 'unknown'];
        }
        $text = mb_strtolower(trim(Digits::en($age)));
        if (! preg_match('/^(\d{1,3})\s*(y|yr|years?|বছর|m|mo|months?|মাস|d|days?|দিন|h|hours?|ঘণ্টা|ঘন্টা)?$/u', $text, $m)) {
            throw new Refused('বয়স এভাবে লিখুন: 34, 5m, 12d বা 6h।', 'AGE');
        }
        $n = (int) $m[1];
        $unit = $m[2] ?? 'y';
        $now = CarbonImmutable::now();
        [$born, $kind] = match (true) {
            in_array($unit[0], ['h'], true) || str_starts_with($unit, 'ঘ') => [$now->subHours($n), 'time'],
            $unit[0] === 'd' || str_starts_with($unit, 'দ') => [$now->subDays($n)->startOfDay(), 'about'],
            $unit[0] === 'm' || str_starts_with($unit, 'মা') => [$now->subMonthsNoOverflow($n)->startOfDay(), 'about'],
            // An age in years alone: the middle of the year, so it stays right for the next months.
            default => [$now->subYearsNoOverflow($n)->subMonthsNoOverflow($n > 2 ? 3 : 0)->startOfDay(), 'about'],
        };
        if ($n > 125 && ! in_array($unit[0], ['d', 'h', 'm'], true)) {
            throw new Refused('বয়স ঠিক নয়।', 'AGE');
        }

        return [$born, $kind];
    }

    public function merge(Patient $keep, Patient $away): void
    {
        if ($keep->id === $away->id || $keep->merged_into || $away->merged_into) {
            throw new Refused('দুটি আলাদা রোগী বাছুন।', 'MERGE');
        }
        DB::transaction(function () use ($keep, $away) {
            $moved = [];
            foreach (self::TABLES as $table) {
                $rows = DB::table($table)->where('org_id', Tenant::id())->where('patient_id', $away->id);
                $moved[$table] = $rows->pluck('id')->all();
                $rows->update(['patient_id' => $keep->id]);
            }
            $away->update(['merged_into' => $keep->id]);
            Trail::note($away, 'merged', ['into' => $keep->id, 'rows' => $moved]);
            Trail::note($keep, 'merged_from', ['from' => $away->id]);
        });
    }

    public function separate(Patient $away): void
    {
        DB::transaction(function () use ($away) {
            $last = Event::where('subject_type', 'patients')->where('subject_id', $away->id)->where('what', 'merged')->latest('id')->first();
            if ($away->merged_into === null || $last === null) {
                throw new Refused('এই রোগী কারও সঙ্গে জোড়া নেই।', 'MERGE');
            }
            foreach ($last->data['rows'] as $table => $ids) {
                in_array($table, self::TABLES, true) && DB::table($table)->where('org_id', Tenant::id())->whereIn('id', $ids)->update(['patient_id' => $away->id]);
            }
            $away->update(['merged_into' => null]);
            Trail::note($away, 'separated', ['from' => $last->data['into']]);
        });
    }
}
