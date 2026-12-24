<?php

namespace App\Http\Controllers;

use App\Domain\Digits;
use App\Domain\FetalSex;
use App\Domain\Number;
use App\Domain\Phone;
use App\Exceptions\Refused;
use App\Models;
use App\Services\Access;
use App\Support\Search;
use App\Support\Tenant;
use App\Support\Things;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reading and writing the lists of App\Support\Things. Nothing is deleted; what is not used any more is switched off. */
class ThingsController extends Controller
{
    /** @return array{0: string, 1: string, 2: class-string, 3: list<string>, 4: array<string, array>} */
    private function thing(string $name, bool $write = true): array
    {
        $thing = Things::ALL[$name] ?? abort(404);
        $me = Tenant::member();
        array_filter($thing[3], fn ($a) => $me->may($a)) !== [] || (! $write && $me->may('settings')) || throw new Refused('এই তালিকা দেখার অনুমতি আপনার নেই।', 'FORBIDDEN', status: 403);

        return $thing;
    }

    public function index(string $name): JsonResponse
    {
        [$title, $en, $model, , $fields] = $this->thing($name, false);
        $rows = $model::query()->orderByDesc('id')->limit(2000)->get();
        $form = [];
        foreach ($fields as $key => $f) {
            $form[] = ['key' => $key, 'name' => $f[0], 'name_en' => $f[1], 'kind' => $f[2], 'needed' => str_contains($f[3], 'required') && ! str_contains($f[3], 'required_if'), 'choices' => in_array($f[2], ['pick', 'many'], true) ? Things::choices($f[4]) : (in_array($f[2], ['of', 'these'], true) ? $this->names($f[4]) : null)];
        }

        return response()->json(['title' => $title, 'title_en' => $en, 'fields' => $form, 'rows' => $rows->map(fn ($r) => ['id' => $r->id] + collect($fields)->map(fn ($f, $k) => $this->plain($r->$k))->all() + $this->extra($name, $r))]);
    }

    private function plain(mixed $v): mixed
    {
        return $v instanceof \DateTimeInterface ? $v->format($v->format('H:i') === '00:00' ? 'Y-m-d' : 'Y-m-d\TH:i') : $v;
    }

    /** @return array<int, string> */
    private function names(string $list): array
    {
        return match ($list) {
            'tests' => Models\Test::orderBy('code')->get()->mapWithKeys(fn ($t) => [$t->id => $t->code.' · '.$t->name])->all(),
            'fields' => Models\TestField::where('kind', 'number')->whereNull('formula')->orderBy('id')->get()->mapWithKeys(fn ($f) => [$f->id => $f->name.' ('.$f->code.')'])->all(),
            default => (Things::ALL[$list][2])::orderBy('name')->pluck('name', 'id')->all(),
        };
    }

    private function extra(string $name, $row): array
    {
        return match ($name) {
            'members' => ['joined' => $row->user_id !== null, 'has_pin' => $row->pin !== null], 'machines' => ['connected' => $row->connector_hash !== null, 'last_seen_at' => $row->last_seen_at?->toIso8601String()],
            'cards' => ['code' => $row->code, 'by' => $row->approver->name], 'licences' => ['file' => $row->file_path !== null], default => [],
        };
    }

    public function save(Request $request, string $name, ?int $id = null): JsonResponse
    {
        [, , $model, , $fields] = $this->thing($name);
        $rules = array_map(fn ($f) => $f[3], $fields);
        $input = collect($request->only(array_keys($fields)))->map(fn ($v, $k) => in_array($fields[$k][2], ['number', 'percent', 'decimal', 'money', 'date'], true) && is_string($v) ? (trim($v) === '' ? null : Digits::en(trim($v))) : $v)->all();
        $data = validator($input, $rules, [], array_map(fn ($f) => $f[0], $fields))->validate();
        foreach ($fields as $key => $f) {
            $value = $data[$key] ?? null;
            if ($value === null) {
                in_array($f[2], ['money', 'number'], true) && array_key_exists($key, $data) && str_contains($f[3], 'min:0') && ! str_contains($f[3], 'open_days') && $data[$key] = in_array($key, ['amount'], true) ? null : 0;
                $f[2] === 'percent' && array_key_exists($key, $data) && $key !== 'percent' && $data[$key] = '0';

                continue;
            }
            if ($f[2] === 'percent' && ! (preg_match('/^\d{1,3}(\.\d{1,2})?$/', (string) $value) && (float) $value <= 100)) {
                throw new Refused("$f[0]: ০ থেকে ১০০-র মধ্যে লিখুন।", 'PERCENT', ['field' => $key]);
            }
            if ($f[2] === 'decimal' && ! Number::valid((string) $value)) {
                throw new Refused("$f[0]: সংখ্যা লিখুন।", 'NUMBER', ['field' => $key]);
            }
            in_array($f[2], ['percent', 'decimal'], true) && $data[$key] = (string) $value;
            if ($f[2] === 'pick' && ! array_key_exists((string) $value, Things::choices($f[4])) || ($f[2] === 'many' && array_diff($value, array_map('strval', array_keys(Things::choices($f[4])))) !== [])) {
                throw new Refused("$f[0]: তালিকা থেকে বাছুন।", 'CHOICE', ['field' => $key]);
            }
            if (in_array($f[2], ['of', 'these'], true)) {
                $ids = array_map('intval', (array) $value);
                $other = $f[4] === 'fields' ? Models\TestField::class : Things::ALL[$f[4]][2];
                $other::whereIn('id', $ids)->count() === count(array_unique($ids)) || throw new Refused("$f[0]: তালিকা থেকে বাছুন।", 'CHOICE', ['field' => $key]);
                $data[$key] = $f[2] === 'these' ? array_values(array_unique($ids)) : $ids[0];
            }
        }
        $row = $id === null ? new $model : $model::findOrFail($id);
        $more = $this->check($name, $row, $data);
        $row->fill($data)->fill($more)->save();
        Trail::note($row, $id === null ? 'added' : 'changed', ['fields' => array_keys($row->getChanges())]);

        return response()->json(['id' => $row->id], $id === null ? 201 : 200);
    }

    /** What a list needs beyond the form. May change the data. */
    private function check(string $name, $row, array &$data): array
    {
        $me = Tenant::member();
        if ($name === 'tests' || $name === 'panels') {
            $model = $name === 'tests' ? Models\Test::class : Models\Panel::class;
            $data['code'] = strtolower($data['code']);
            $model::where('code', $data['code'])->whereKeyNot($row->id ?? 0)->exists() && throw new Refused('এই কোড আগে থেকেই আছে।', 'CODE', ['field' => 'code']);
        }
        if ($name === 'tests' && ($data['active'] ?? $row->active)) {
            self::licensed($data['licence_category'] ?? $row->licence_category);
        }
        // A place that only collects samples is not counted as a branch.
        $whole = fn ($from, $or) => ($from['active'] ?? $or['active'] ?? true) && ! ($from['is_collection'] ?? $or['is_collection'] ?? false);
        if ($name === 'branches' && $whole($data, $row->getAttributes()) && ! ($row->exists && $whole($row->getAttributes(), [])) && ($most = Access::branches(Tenant::org())) !== null
            && Models\Branch::where('active', true)->where('is_collection', false)->count() >= $most) {
            throw new Refused('আপনার প্যাকেজে শাখা '.Digits::bn((string) $most).'টি। আরও শাখা চালু করতে প্যাকেজ বাড়ান।', 'PACKAGE', ['part' => 'branches'], 402);
        }
        if ($name === 'members') {
            // Nobody gives themselves or others the right to approve without a qualification, and the last owner stays.
            in_array('owner', $data['roles'], true) && ! $me->isA('owner') && throw new Refused('মালিকের ভূমিকা শুধু মালিক দিতে পারেন।', 'FORBIDDEN', status: 403);
            if ($row->exists && $row->isA('owner') && (! in_array('owner', $data['roles'], true) || ($data['active'] ?? true) === false) && Models\Member::where('active', true)->whereJsonContains('roles', 'owner')->count() < 2) {
                throw new Refused('কমপক্ষে একজন মালিক থাকতে হবে।', 'LAST_OWNER');
            }
            ($data['qualified'] ?? false) && blank($data['degrees'] ?? null) && throw new Refused('অনুমোদনের যোগ্যতা দিতে ডিগ্রি লিখুন।', 'DEGREES', ['field' => 'degrees']);
        }
        if ($name === 'controls') {
            Number::of($data['sd'])->isPositive() || throw new Refused('SD শূন্যের বেশি হবে।', 'SD', ['field' => 'sd']);
        }
        if ($name === 'cards') {
            $phone = isset($data['phone']) ? Phone::normal($data['phone']) : null;
            unset($data['phone']);

            return ['phone_hash' => $phone === null ? $row->phone_hash : Search::phone($phone), 'approved_by' => $me->id, 'code' => $row->code ?? strtoupper(substr(bin2hex(random_bytes(5)), 0, 8))];
        }
        if ($name === 'report_templates') {
            $data['dept'] === 'usg' && ($words = FetalSex::find(json_encode([$data['sections'], $data['phrases'] ?? []], JSON_UNESCAPED_UNICODE))) !== [] && throw new Refused('USG template-এ গর্ভের শিশুর লিঙ্গ রাখা যায় না: '.implode(', ', $words), 'FETAL_SEX');

            return ['member_id' => $me->may('settings') ? $row->member_id : $me->id];
        }
        if ($name === 'referral_rules') {
            Tenant::org()->setting('referral') || throw new Refused('রেফারেল ফি বন্ধ আছে। আগে সেটিংসে সতর্কতা পড়ে চালু করুন।', 'REFERRAL_OFF');
            (blank($data['percent'] ?? null) xor blank($data['amount'] ?? null)) || throw new Refused('শতাংশ অথবা টাকা, একটি লিখুন।', 'ONE');
        }
        if (in_array($name, ['waste', 'incidents'], true)) {
            return ['member_id' => $row->member_id ?? $me->id];
        }

        return [];
    }

    /** A test outside the categories of the licence is not switched on; it can be sent to another laboratory. */
    public static function licensed(?string $category): void
    {
        $allowed = Models\Licence::where('kind', 'dghs')->where('ends_on', '>=', now()->format('Y-m-d'))->get()->flatMap(fn ($l) => $l->categories ?? [])->map(fn ($c) => mb_strtolower(trim($c)));
        if ($category !== null && $allowed->isNotEmpty() && ! $allowed->contains(mb_strtolower($category))) {
            throw new Refused("লাইসেন্সে \"$category\" ক্যাটাগরি নেই, তাই এই টেস্ট এখানে করা যাবে না। বাইরের ল্যাবে পাঠানোর তালিকায় রাখুন, বা লাইসেন্সের খাতায় ক্যাটাগরি যোগ করুন।", 'LICENCE');
        }
    }
}
