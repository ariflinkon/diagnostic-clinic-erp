<?php

namespace App\Services;

use App\Domain\Bijoy;
use App\Domain\Digits;
use App\Domain\Money;
use App\Domain\Phone;
use App\Exceptions\Refused;
use App\Models\Admission;
use App\Models\Bill;
use App\Models\Import;
use App\Models\Order;
use App\Models\Patient;
use App\Models\Price;
use App\Models\Serial;
use App\Models\Test;
use App\Models\TestField;
use App\Models\Visit;
use App\Support\Catalogue;
use App\Support\Search;
use App\Support\Sheet;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Old patients, tests and prices from an Excel file: columns are matched, bad lines are listed, and one press takes it all back. */
final class Importer
{
    private const COLUMNS = [
        'patients' => ['name' => ['নাম', 'name', 'patient'], 'phone' => ['ফোন', 'phone', 'mobile', 'মোবাইল'], 'age' => ['বয়স', 'age'], 'sex' => ['লিঙ্গ', 'sex', 'gender'], 'address' => ['ঠিকানা', 'address']],
        'tests' => ['code' => ['কোড', 'code', 'short'], 'name' => ['নাম', 'name', 'test'], 'dept' => ['বিভাগ', 'dept', 'department'], 'price' => ['দাম', 'price', 'rate', 'মূল্য'], 'minutes' => ['মিনিট', 'minutes']],
        'prices' => ['code' => ['কোড', 'code', 'short'], 'price' => ['দাম', 'price', 'rate', 'মূল্য']],
    ];

    public function read(string $kind, ?UploadedFile $file): array
    {
        $file !== null && $file->isValid() && $file->getSize() < 10_000_000 || throw new Refused('ফাইলটি আসেনি, বা ১০ MB-র বেশি।', 'FILE');
        $rows = Sheet::read($file->getRealPath(), $file->getClientOriginalName());
        count($rows) > 1 || throw new Refused('ফাইলে কোনো লাইন নেই। প্রথম লাইনে কলামের নাম থাকবে।', 'EMPTY');
        $import = Import::create(['kind' => $kind, 'name' => mb_substr($file->getClientOriginalName(), 0, 200), 'rows' => $rows, 'member_id' => Tenant::member()->id]);
        $guess = [];
        foreach (self::COLUMNS[$kind] as $key => $names) {
            foreach ($rows[0] as $i => $head) {
                if (! in_array($i, $guess, true) && array_filter($names, fn ($n) => str_contains(mb_strtolower($head), $n))) {
                    $guess[$key] = $i;
                    break;
                }
            }
        }
        $sample = array_slice($rows, 1, 5);

        return ['id' => $import->id, 'columns' => $rows[0], 'fields' => array_map(fn ($n) => $n[0], self::COLUMNS[$kind]), 'guess' => $guess, 'sample' => $sample, 'count' => count($rows) - 1, 'bijoy' => collect($sample)->flatten()->contains(fn ($v) => Bijoy::likely((string) $v)), 'unicode' => array_map(fn ($r) => array_map(fn ($v) => Bijoy::likely($v) ? Bijoy::unicode($v) : $v, $r), $sample)];
    }

    /** @param array{map: array<string, int>, bijoy?: bool} $how */
    public function run(Import $import, array $how): array
    {
        $import->state === 'ready' || throw new Refused('এই ফাইল আগেই আনা হয়েছে।', 'DONE', status: 409);
        $made = $errors = [];
        foreach (array_slice($import->rows, 1) as $i => $row) {
            $line = [];
            foreach (array_intersect_key($how['map'], self::COLUMNS[$import->kind]) as $key => $col) {
                $v = trim((string) ($row[(int) $col] ?? ''));
                $line[$key] = ($how['bijoy'] ?? false) && Bijoy::likely($v) ? Bijoy::unicode($v) : $v;
            }
            try {
                DB::transaction(function () use ($import, $line, &$made) {
                    if ($id = $this->{$import->kind}($line)) {
                        $made[] = $id;
                    }
                });
            } catch (Refused $e) {
                $errors[] = ['line' => $i + 2, 'why' => $e->getMessage()];
            } catch (Throwable) {
                $errors[] = ['line' => $i + 2, 'why' => 'লাইনটি পড়া গেল না।'];
            }
        }
        $import->update(['state' => 'done', 'map' => $how['map'], 'made' => $made, 'errors' => $errors]);
        Trail::note($import, 'imported', ['made' => count($made)]);

        return ['made' => count($made), 'errors' => array_slice($errors, 0, 200), 'bad' => count($errors)];
    }

    private function patients(array $l): ?int
    {
        filled($l['name'] ?? '') || throw new Refused('নাম নেই।', 'NAME');
        $phone = filled($l['phone'] ?? '') ? (Phone::normal(str_pad(Digits::en($l['phone']), 11, '0', STR_PAD_LEFT)) ?? throw new Refused('ফোন নম্বর ঠিক নয়: '.$l['phone'], 'PHONE')) : null;
        if (Patient::where('name_hash', Search::name($l['name']))->where('phone_hash', $phone === null ? null : Search::phone($phone))->exists()) {
            throw new Refused('এই রোগী আগে থেকেই আছেন।', 'KNOWN');
        }
        $sex = mb_strtolower($l['sex'] ?? '');

        return app(PatientDesk::class)->create(['name' => $l['name'], 'phone' => $phone, 'age' => $l['age'] ?? null, 'address' => $l['address'] ?? null, 'new_for_sure' => true, 'sex' => match (true) {
            in_array($sex, ['m', 'male', 'পুরুষ', 'ছেলে'], true) => 'male', in_array($sex, ['f', 'female', 'নারী', 'মহিলা', 'মেয়ে'], true) => 'female', default => null
        }])->id;
    }

    private function tests(array $l): ?int
    {
        $code = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($l['code'] ?? '')), '-');
        $code !== '' && filled($l['name'] ?? '') || throw new Refused('কোড বা নাম নেই।', 'NAME');
        Test::where('code', $code)->exists() && throw new Refused("কোড \"$code\" আগে থেকেই আছে।", 'CODE');
        $dept = array_search(trim($l['dept'] ?? ''), Catalogue::DEPTS, true) ?: strtolower($l['dept'] ?? '');
        isset(Catalogue::DEPTS[$dept]) || throw new Refused('বিভাগ চেনা গেল না: '.($l['dept'] ?? ''), 'DEPT');
        $lab = array_search($dept, array_keys(Catalogue::DEPTS), true) < 7;
        $test = Test::create(['code' => $code, 'name' => $l['name'], 'dept' => $dept, 'kind' => $lab ? 'lab' : 'imaging', 'specimen' => $lab ? 'blood' : null, 'tube' => $lab ? 'red' : null, 'minutes' => max(1, (int) Digits::en($l['minutes'] ?? '240') ?: 240), 'licence_category' => $lab ? 'pathology' : $dept]);
        filled($l['price'] ?? '') && PriceList::set('test', $test->id, Money::parse($l['price']));

        return $test->id;
    }

    private function prices(array $l): ?int
    {
        $test = Test::where('code', strtolower(trim($l['code'] ?? '')))->first() ?? throw new Refused('এই কোডের টেস্ট নেই: '.($l['code'] ?? ''), 'CODE');

        return PriceList::set('test', $test->id, Money::parse($l['price'] ?? ''))->id;
    }

    /** Takes back what this file brought, but nothing that was used since. */
    public function undo(Import $import): array
    {
        $import->state === 'done' || throw new Refused('ফেরানোর মতো কিছু নেই।', 'STATE', status: 409);
        $kept = 0;
        DB::transaction(function () use ($import, &$kept) {
            foreach (array_chunk($import->made ?? [], 500) as $ids) {
                if ($import->kind === 'patients') {
                    $used = [...Bill::whereIn('patient_id', $ids)->pluck('patient_id')->all(), ...Visit::whereIn('patient_id', $ids)->pluck('patient_id')->all(), ...Serial::whereIn('patient_id', $ids)->pluck('patient_id')->all(), ...Admission::whereIn('patient_id', $ids)->pluck('patient_id')->all(), ...Patient::whereIn('merged_into', $ids)->pluck('merged_into')->all()];
                    $free = array_diff($ids, $used);
                    DB::table('patient_tokens')->where('org_id', Tenant::id())->whereIn('patient_id', $free)->delete();
                    Patient::whereIn('id', $free)->delete();
                } elseif ($import->kind === 'tests') {
                    $free = array_diff($ids, Order::whereIn('test_id', $ids)->pluck('test_id')->all());
                    Price::where('item_type', 'test')->whereIn('item_id', $free)->delete();
                    TestField::whereIn('test_id', $free)->doesntHave('ranges')->delete();
                    Test::whereIn('id', $free)->doesntHave('fields')->delete();
                } else {
                    $free = $ids;
                    Price::whereIn('id', $ids)->delete();
                }
                $kept += count($ids) - count($free);
            }
            $import->update(['state' => 'undone']);
            Trail::note($import, 'import_undone', ['kept' => $kept]);
        });

        return ['kept' => $kept];
    }
}
