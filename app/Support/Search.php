<?php

namespace App\Support;

use App\Domain\Digits;
use App\Domain\Phone;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Finds a patient whose name and phone are encrypted. Kept are keyed hashes: a phone from its 5th digit on, its last 4, and the beginnings of the words of a name. */
final class Search
{
    public static function phone(string $phone): string
    {
        return Vault::hash('phone', $phone);
    }

    public static function name(string $name): string
    {
        return Vault::hash('name', implode(' ', self::words($name)));
    }

    public static function index(Patient $patient): void
    {
        $tokens = [];
        foreach (self::words($patient->name) as $word) {
            $length = mb_strlen($word);
            foreach (array_unique([min(2, $length), min(3, $length), min(4, $length), min(6, $length), $length]) as $n) {
                $tokens[] = 'n:'.mb_substr($word, 0, $n);
            }
        }
        if ($patient->phone !== null) {
            for ($n = 5; $n <= strlen($patient->phone); $n++) {
                $tokens[] = 'p:'.substr($patient->phone, 0, $n);
            }
            $tokens[] = 'e:'.substr($patient->phone, -4);
        }
        $tokens[] = 'c:'.ltrim(preg_replace('/\D/', '', $patient->code), '0');
        DB::table('patient_tokens')->where('org_id', Tenant::id())->where('patient_id', $patient->id)->delete();
        DB::table('patient_tokens')->insert(array_map(fn ($token) => ['org_id' => Tenant::id(), 'token' => Vault::hash('token', $token, 16), 'patient_id' => $patient->id], array_values(array_unique($tokens))));
    }

    /** @return Collection<int, Patient> */
    public static function patients(string $typed, int $limit = 12): Collection
    {
        $typed = trim(Digits::en($typed));
        $digits = preg_replace('/[\s+()-]/', '', $typed);
        $wanted = [];
        if (preg_match('/^p-?(\d+)$/i', $typed, $m)) {
            $wanted[] = 'c:'.ltrim($m[1], '0');
        } elseif (ctype_digit($digits)) {
            $phone = Phone::normal($digits) ?? preg_replace('/^88(?=01)/', '', $digits);
            $wanted[] = strlen($digits) === 4 ? 'e:'.$digits : 'p:'.$phone;
            if (strlen($digits) < 4) {
                return new Collection;
            }
        } else {
            foreach (self::words($typed) as $word) {
                $n = mb_strlen($word);
                $n > 1 && $wanted[] = 'n:'.mb_substr($word, 0, $n > 5 ? 6 : min($n, 4));
            }
        }
        if ($wanted === []) {
            return new Collection;
        }
        // Newest first from the longest word on; the other words only have to exist for the same patient.
        usort($wanted, fn ($a, $b) => strlen($b) <=> strlen($a));
        $hash = fn (string $token) => Vault::hash('token', $token, 16);
        $query = DB::table('patient_tokens as a')->where('a.org_id', Tenant::id())->where('a.token', $hash(array_shift($wanted)));
        foreach ($wanted as $token) {
            $query->whereExists(fn ($q) => $q->from('patient_tokens as b')->whereColumn('b.patient_id', 'a.patient_id')->where('b.org_id', Tenant::id())->where('b.token', $hash($token)));
        }
        $ids = $query->orderByDesc('a.patient_id')->limit($limit * 3)->pluck('a.patient_id');
        $words = ctype_digit($digits) ? [] : self::words($typed);

        // A long word is only kept by its beginning, so the rest is compared after reading.
        return Patient::whereIn('id', $ids)->whereNull('merged_into')->orderByDesc('id')->get()
            ->filter(fn (Patient $p) => preg_match('/^p-?\d+$/i', $typed) || collect($words)->every(fn ($w) => collect(self::words($p->name))->contains(fn ($own) => str_starts_with($own, $w))))
            ->take($limit)->values();
    }

    /** Names that sound close, for "is this the same person?". */
    public static function alike(string $a, string $b): bool
    {
        $a = implode(' ', self::words($a));
        $b = implode(' ', self::words($b));
        similar_text($a, $b, $percent);

        return $percent >= 78 || ($a !== '' && $b !== '' && (str_contains($a, $b) || str_contains($b, $a)));
    }

    /** @return list<string> */
    public static function words(string $name): array
    {
        $name = \Normalizer::normalize(mb_strtolower($name), \Normalizer::FORM_C) ?: $name;
        // The same name is written with or without a dot, a title and long vowels.
        $name = strtr($name, ['ী' => 'ি', 'ূ' => 'ু', 'ণ' => 'ন', 'ষ' => 'স', 'শ' => 'স', 'মোঃ' => ' ', 'মো:' => ' ', 'মো.' => ' ']);
        $words = preg_split('/[^\p{L}\p{M}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_diff($words, ['md', 'mst', 'mrs', 'mr', 'মোসাম্মৎ', 'মোছাঃ']) ?: $words));
    }
}
