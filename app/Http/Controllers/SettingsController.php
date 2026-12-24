<?php

namespace App\Http\Controllers;

use App\Domain\Digits;
use App\Domain\Expression;
use App\Domain\Money;
use App\Domain\Number;
use App\Domain\Ranges;
use App\Exceptions\Refused;
use App\Models\Branch;
use App\Models\Corporate;
use App\Models\Counter;
use App\Models\Import;
use App\Models\Invitation;
use App\Models\Machine;
use App\Models\MachineNote;
use App\Models\Member;
use App\Models\Org;
use App\Models\Panel;
use App\Models\Price;
use App\Models\Range;
use App\Models\Result;
use App\Models\Rule;
use App\Models\Test;
use App\Models\TestField;
use App\Services\Access;
use App\Services\Channels;
use App\Services\Importer;
use App\Services\OrgSetup;
use App\Services\Paper;
use App\Services\PriceList;
use App\Services\SupportDesk;
use App\Support\Catalogue;
use App\Support\Files;
use App\Support\Platform;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SettingsController extends Controller
{
    /** Settings the owner may change, and what they may be. */
    private const RULES = [
        'consent_text' => 'array:admission,operation,anaesthesia,blood,left', 'consent_text.*' => 'nullable|string|max:6000',
        'steps' => 'integer|in:2,3', 'refund_after_sample' => 'in:approve,never', 'keep_days' => 'integer|min:1|max:3650', 'busy_factor' => 'boolean', 'hold_for_due' => 'boolean', 'critical_minutes' => 'integer|min:5|max:1440', 'lock_minutes' => 'integer|min:1|max:60',
        'whatsapp_share' => 'boolean', 'link' => 'boolean', 'home_collection' => 'boolean', 'referral' => 'boolean', 'reading_ai' => 'boolean', 'paper' => 'array', 'paper.mode' => 'in:plain,pad', 'paper.size' => 'in:A4,A5', 'paper.top' => 'numeric|min:5|max:120', 'paper.bottom' => 'numeric|min:5|max:80', 'paper.left' => 'numeric|min:3|max:40', 'paper.right' => 'numeric|min:3|max:40',
        'delta_percent' => 'nullable|string|max:8', 'delta_days' => 'nullable|integer|min:1|max:3650', 'westgard' => 'array', 'westgard.*' => 'in:1-3s,R-4s,2-2s', 'draw_order' => 'array', 'draw_order.*' => 'string|max:20', 'night' => 'nullable|array', 'night.from' => 'date_format:H:i', 'night.to' => 'date_format:H:i',
        'auto' => 'array:channel,kinds', 'auto.channel' => 'nullable|in:whatsapp,sms', 'auto.kinds' => 'array', 'auto.kinds.*' => 'in:receipt,ready,due,serial',
        'tubes' => 'nullable|array', 'tubes.*.name' => 'required|string|max:40', 'tubes.*.colour' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'pacs' => 'nullable|url:https|max:300', 'notifiable' => 'array', 'notifiable.*.disease' => 'required|string|max:60', 'notifiable.*.test_ids' => 'required|array|min:1', 'notifiable.*.test_ids.*' => 'integer', 'referral_warned' => 'boolean',
    ];

    /** Limits with a medical meaning belong to a qualified person, not to the owner. */
    private const MEDICAL = ['delta_percent', 'delta_days', 'westgard', 'draw_order', 'critical_minutes'];

    public function show(): JsonResponse
    {
        $org = Tenant::org();

        return response()->json(['org' => $org->only(['name', 'name_en', 'kind', 'address', 'phone']) + ['logo' => Files::inline($org->setting('logo'))], 'settings' => array_diff_key(($org->settings ?? []) + Org::DEFAULTS, Channels::of($org) === [] ? ['auto' => 1] : []), 'channels' => array_values(array_diff(Channels::of($org), ['email'])), 'share' => Channels::open($org, Channels::SHARE), 'rules' => ['signature' => Rule::at('signature'), 'referral' => Rule::at('referral'), 'home_collection' => Rule::at('home_collection')],
            'tubes' => Catalogue::TUBES, 'counters' => Counter::orderBy('id')->get()->map(fn (Counter $c) => $c->only(['id', 'letter', 'name', 'branch_id', 'active', 'next_bill']) + ['paired' => $c->device_hash !== null]),
            'serial_page' => route('serial.page', SerialController::key(Tenant::org())), 'branches' => Branch::orderBy('id')->get()->map(fn (Branch $b) => $b->only(['id', 'name', 'licence_address']) + ['tv' => route('tv', OpenController::tvKey($b)), 'fees' => route('fees', OpenController::tvKey($b))]), 'location' => config('clinic.location')]);
    }

    public function save(Request $request): JsonResponse
    {
        $org = Tenant::org();
        $about = $request->validate(['org' => 'array', 'org.name' => 'string|min:2|max:120', 'org.name_en' => 'nullable|string|max:120', 'org.kind' => 'in:'.implode(',', Org::KINDS), 'org.address' => 'nullable|string|max:250', 'org.phone' => 'nullable|string|max:20'])['org'] ?? [];
        $set = $request->validate(['settings' => 'array'] + collect(self::RULES)->mapWithKeys(fn ($r, $k) => ["settings.$k" => $r])->all())['settings'] ?? [];
        if (array_intersect(array_keys($set), self::MEDICAL) !== [] && ! Tenant::member()->qualified) {
            throw new Refused('এই সীমাগুলো শুধু যোগ্যতাসম্পন্ন ব্যক্তি বসাতে পারেন।', 'QUALIFIED', status: 403);
        }
        if (isset($set['delta_percent']) && ! Number::valid($set['delta_percent'] = Digits::en($set['delta_percent']))) {
            throw new Refused('শতাংশ সংখ্যা হবে।', 'NUMBER');
        }
        if (($set['auto']['channel'] ?? null) !== null && ! in_array($set['auto']['channel'], Channels::of($org), true)) {
            throw new Refused('এই পথে বার্তা পাঠানো যায় না।', 'CHANNEL_OFF', status: 403);
        }
        foreach (['referral' => 'রেফারেল ফি', 'home_collection' => 'বাড়ি থেকে নমুনা'] as $key => $name) {
            if (($set[$key] ?? false) && ! $org->setting($key)) {
                Rule::at($key)['allowed'] || throw new Refused("$name এখন সব প্রতিষ্ঠানে বন্ধ।", 'RULE');
                $request->boolean('warning_read') || throw new Refused("$name চালুর আগে সতর্কতা পড়ে নিশ্চিত করুন।", 'WARNING', ['which' => $key], 409);
                Trail::note($org, 'warning_read', ['which' => $key]);
            }
        }
        $org->fill($about)->save();
        foreach ($set as $key => $value) {
            $org->put($key, $value);
        }
        Trail::note($org, 'settings', ['keys' => [...array_keys($about), ...array_keys($set)]]);

        return $this->show();
    }

    public function logo(Request $request): JsonResponse
    {
        $org = Tenant::org();
        $old = $org->setting('logo');
        $org->put('logo', $request->boolean('remove') ? null : Files::keep($request->file('file'), 'logo', Files::PICTURE, 1));
        Files::drop($old);

        return $this->show();
    }

    /** Recorded words of the centre for the television: "token", the digits, and the names of the lines. */
    public function sound(Request $request): JsonResponse
    {
        $name = $request->validate(['name' => 'required|in:token,0,1,2,3,4,5,6,7,8,9,desk,sample,imaging,doctor'])['name'];
        $org = Tenant::org();
        $sounds = $org->setting('sounds') ?? [];
        Files::drop($sounds[$name] ?? null);
        unset($sounds[$name]);
        if (! $request->boolean('remove')) {
            $sounds[$name] = Files::keep($request->file('file'), 'sounds', ['audio/mpeg' => 'mp3'], 1);
        }
        $org->put('sounds', $sounds);

        return response()->json(['sounds' => array_map('strval', array_keys($sounds))]);
    }

    // ------------------------------------------------------------------ setup in thirty minutes

    public function catalogue(): JsonResponse
    {
        $have = Test::pluck('code')->all();

        return response()->json(['depts' => Catalogue::DEPTS, 'tests' => collect(Catalogue::tests())->map(fn ($t, $code) => ['code' => (string) $code, 'name' => $t[0], 'dept' => $t[1], 'have' => in_array((string) $code, $have, true)])->values()]);
    }

    public function install(Request $request): JsonResponse
    {
        Catalogue::install(array_map('strval', $request->validate(['codes' => 'required|array|min:1', 'codes.*' => 'string|max:20'])['codes']));

        return response()->json(['tests' => Test::count()]);
    }

    // ------------------------------------------------------------------ support

    public function support(): JsonResponse
    {
        return response()->json(SupportDesk::show());
    }

    public function allowSupport(Request $request): JsonResponse
    {
        $request->boolean('on') ? SupportDesk::allow() : SupportDesk::stop();

        return $this->support();
    }

    /** Ready lists of which code of a machine is which field. The person still sends one tube and compares it before using them. */
    public function machineMaps(): JsonResponse
    {
        return response()->json(array_map(fn ($m) => ['key' => $m['key'], 'name' => $m['name'], 'source' => $m['source'], 'codes' => count($m['map'])], Platform::get('library')['machines'] ?? []));
    }

    public function useMachineMap(Request $request, int $id): JsonResponse
    {
        $machine = Machine::findOrFail($id);
        $map = collect(Platform::get('library')['machines'] ?? [])->firstWhere('key', $request->input('key')) ?? abort(404);
        $machine->update(['map' => array_map(fn ($field) => ['field' => $field], $map['map']) + ($machine->map ?? [])]);
        Trail::note($machine, 'machine_map', ['key' => $map['key']]);

        return response()->json(['codes' => count($machine->map)]);
    }

    public function finish(): JsonResponse
    {
        Tenant::org()->update(['setup_done_at' => Tenant::org()->setup_done_at ?? now()]);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ prices

    public function prices(Request $request): JsonResponse
    {
        [$list, $id] = $this->priceList($request);

        return response()->json(['items' => collect(PriceList::catalogue(null, $list, $id))->map(fn ($i) => ['type' => $i['type'], 'id' => $i['id'], 'code' => $i['code'], 'name' => $i['name'], 'dept' => $i['dept'], 'price' => $i['price']]),
            'next' => Price::where('starts_on', '>', now()->format('Y-m-d'))->where('list', $list)->where('list_id', $id)->orderBy('starts_on')->get(['item_type', 'item_id', 'amount', 'starts_on'])->map(fn ($p) => ['type' => $p->item_type, 'id' => $p->item_id, 'amount' => $p->amount, 'from' => $p->starts_on->format('Y-m-d')])]);
    }

    public function savePrices(Request $request): JsonResponse
    {
        [$list, $id] = $this->priceList($request);
        $data = $request->validate(['from' => 'nullable|date|after_or_equal:today', 'prices' => 'required|array|max:1000', 'prices.*.type' => 'required|in:test,panel', 'prices.*.id' => 'required|integer', 'prices.*.amount' => 'required|integer|min:0|max:1000000000']);
        DB::transaction(function () use ($data, $list, $id) {
            foreach ($data['prices'] as $p) {
                $row = $p['type'] === 'test' ? Test::findOrFail($p['id']) : Panel::findOrFail($p['id']);
                $cap = PriceList::cap($p['type'], $p['id'], $data['from'] ?? null);
                $cap !== null && $p['amount'] > $cap && throw new Refused("{$row->name}: সরকারের বেঁধে দেওয়া সর্বোচ্চ দাম ".Money::show($cap).'।', 'PRICE_CAP', ['id' => $p['id']]);
                PriceList::set($p['type'], $p['id'], $p['amount'], $list, $id, $data['from'] ?? null);
            }
        });
        Trail::note(Tenant::org(), 'prices', ['list' => $list, 'count' => count($data['prices'])]);

        return $this->prices($request);
    }

    /** @return array{string, ?int} */
    private function priceList(Request $request): array
    {
        $list = $request->validate(['list' => 'nullable|in:general,corporate,branch,night'])['list'] ?? 'general';
        $id = match ($list) {
            'corporate' => Corporate::findOrFail($request->integer('list_id'))->id, 'branch' => Branch::findOrFail($request->integer('list_id'))->id, default => null
        };

        return [$list, $id];
    }

    // ------------------------------------------------------------------ fields of a test, and their ranges

    public function fields(int $test): JsonResponse
    {
        $test = Test::with('fields')->findOrFail($test);

        return response()->json(['test' => $test->only(['id', 'code', 'name', 'method']), 'fields' => $test->fields->sortBy('sort')->values()->map(function (TestField $f) {
            $ranges = Range::where('field_id', $f->id)->orderBy('from_days')->orderBy('id')->get();
            $live = $ranges->filter(fn ($r) => $r->approved_at !== null && ($r->ends_on === null || $r->ends_on->format('Y-m-d') >= now()->format('Y-m-d')));

            return $f->only(['id', 'code', 'name', 'unit', 'kind', 'choices', 'decimals', 'formula', 'heading', 'delta_percent', 'delta_days', 'sort']) + ['ranges' => $ranges->map(fn (Range $r) => $r->only(['id', 'sex', 'from_days', 'to_days', 'pregnant', 'method', 'low', 'high', 'crit_low', 'crit_high', 'source']) + ['starts_on' => $r->starts_on->format('Y-m-d'), 'ends_on' => $r->ends_on?->format('Y-m-d'), 'approved' => $r->approved_at !== null, 'by' => Member::find($r->approved_by ?? $r->proposed_by)?->name]),
                'problems' => $live->isEmpty() ? [] : Ranges::problems($live->map->only(['sex', 'from_days', 'to_days', 'pregnant', 'method'])->all())];
        })]);
    }

    public function saveField(Request $request, int $test, ?int $id = null): JsonResponse
    {
        $test = Test::findOrFail($test);
        $data = $request->validate(['code' => 'required|string|max:30|regex:/^[A-Za-z][A-Za-z0-9_]*$/', 'name' => 'required|string|max:120', 'unit' => 'nullable|string|max:30', 'kind' => 'required|in:number,choice,text', 'choices' => 'nullable|array|required_if:kind,choice', 'choices.*' => 'string|max:60', 'decimals' => 'nullable|integer|min:0|max:6',
            'formula' => 'nullable|string|max:200', 'heading' => 'nullable|string|max:80', 'sort' => 'nullable|integer|min:0|max:500']);
        if (filled($data['formula'] ?? null) && ! str_starts_with($data['formula'], 'fn:')) {
            $data['formula'] = Digits::en($data['formula']);
            try {
                $codes = Expression::check($data['formula']);
            } catch (\InvalidArgumentException) {
                throw new Refused('সূত্রটি পড়া গেল না। ঘরের কোড বন্ধনীতে লিখুন, যেমন [TC] - [HDL] - [TG] / 5।', 'FORMULA', ['field' => 'formula']);
            }
            ($lost = array_diff($codes, TestField::pluck('code')->all())) === [] || throw new Refused('এই কোডের কোনো ঘর নেই: '.implode(', ', $lost), 'FORMULA', ['field' => 'formula']);
        }
        str_starts_with($data['formula'] ?? '', 'fn:') && ! in_array($data['formula'], TestField::where('formula', 'like', 'fn:%')->pluck('formula')->all(), true) && throw new Refused('এই নামের তৈরি সূত্র নেই।', 'FORMULA', ['field' => 'formula']);
        $row = $id === null ? new TestField(['test_id' => $test->id]) : TestField::where('test_id', $test->id)->findOrFail($id);
        if ($row->exists && $row->unit !== ($data['unit'] ?? null) && Result::where('field_id', $row->id)->exists()) {
            throw new Refused('এই ঘরে ফল লেখা হয়ে গেছে, তাই একক বদলানো যায় না। নতুন এককের জন্য নতুন ঘর বানান।', 'UNIT_USED');
        }
        $row->fill($data)->save();

        return $this->fields($test->id);
    }

    /** A proposal. It is not printed before a qualified person approves it. */
    public function proposeRange(Request $request, int $field): JsonResponse
    {
        $field = TestField::findOrFail($field);
        $data = $request->validate(['sex' => 'nullable|in:male,female', 'from_days' => 'required|integer|min:0|max:60000', 'to_days' => 'nullable|integer|gte:from_days|max:60000', 'pregnant' => 'nullable|boolean', 'method' => 'nullable|string|max:120', 'low' => 'nullable|string|max:20', 'high' => 'nullable|string|max:20', 'crit_low' => 'nullable|string|max:20', 'crit_high' => 'nullable|string|max:20',
            'source' => 'required|string|min:3|max:300', 'starts_on' => 'nullable|date', 'replaces' => 'nullable|integer']);
        $last = null;
        foreach (['crit_low', 'low', 'high', 'crit_high'] as $limit) {
            if (($data[$limit] = blank($data[$limit] ?? null) ? null : Digits::en(trim($data[$limit]))) !== null) {
                Number::valid($data[$limit]) || throw new Refused('মাত্রা সংখ্যা হবে।', 'NUMBER', ['field' => $limit]);
                $last !== null && Number::of($data[$limit])->isLessThan($last) && throw new Refused('মাত্রাগুলো ছোট থেকে বড় ক্রমে নেই।', 'ORDER', ['field' => $limit]);
                $last = $data[$limit];
            }
        }
        $last === null && throw new Refused('কমপক্ষে একটি মাত্রা লিখুন।', 'EMPTY');
        $row = Range::create(collect($data)->except('replaces')->all() + ['field_id' => $field->id, 'proposed_by' => Tenant::member()->id, 'starts_on' => $data['starts_on'] ?? now()->format('Y-m-d')]);
        Trail::note($row, 'range_proposed', ['replaces' => $data['replaces'] ?? null]);

        return $this->fields($field->test_id);
    }

    public function approveRange(int $id): JsonResponse
    {
        $range = Range::whereNull('approved_at')->findOrFail($id);
        DB::transaction(function () use ($range) {
            // The range it takes the place of ends the day before. It stays, and old reports keep it.
            $same = Range::where('field_id', $range->field_id)->whereNotNull('approved_at')->whereNull('ends_on')->where('from_days', $range->from_days)->where(fn ($q) => $q->where('to_days', $range->to_days))->where(fn ($q) => $q->where('sex', $range->sex))->where(fn ($q) => $q->where('pregnant', $range->pregnant))->where(fn ($q) => $q->where('method', $range->method))->get();
            $others = Range::where('field_id', $range->field_id)->whereNotNull('approved_at')->whereNull('ends_on')->whereNotIn('id', $same->pluck('id'))->get()->push($range)->map->only(['sex', 'from_days', 'to_days', 'pregnant', 'method'])->all();
            collect(Ranges::problems($others))->contains('kind', 'overlap') && throw new Refused('এই বয়সের জন্য আরেকটি মাত্রা আছে। একটির ওপর আরেকটি পড়ছে।', 'OVERLAP');
            foreach ($same as $old) {
                $old->update(['ends_on' => $range->starts_on->subDay()->format('Y-m-d')]);
            }
            $range->update(['approved_by' => Tenant::member()->id, 'approved_at' => now()]);
            Trail::note($range, 'range_approved');
        });

        return $this->fields($range->field->test_id);
    }

    // ------------------------------------------------------------------ people and computers

    public function invite(int $member): JsonResponse
    {
        $member = Member::where('active', true)->findOrFail($member);
        $member->user_id === null || throw new Refused('ইনি আগেই যোগ দিয়েছেন।', 'JOINED');
        $token = Str::random(48);
        Invitation::where('member_id', $member->id)->whereNull('used_at')->update(['expires_at' => now()]);
        Invitation::create(['token_hash' => hash('sha256', $token), 'member_id' => $member->id, 'created_by' => Tenant::member()->id, 'expires_at' => now()->addDays(7)]);
        $link = route('invitation', $token);

        return response()->json(['link' => $link, 'text' => Tenant::org()->name.": কাজে যোগ দিতে এই লিংকে নিজের অ্যাকাউন্ট দিয়ে ঢুকুন। ৭ দিন চলবে।\n$link"]);
    }

    public function counter(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:60', 'branch_id' => 'required|integer', 'active' => 'boolean']);
        $branch = Branch::findOrFail($data['branch_id']);
        $id === null ? OrgSetup::counter($branch, $data['name']) : Counter::findOrFail($id)->update(['name' => $data['name'], 'active' => $data['active'] ?? true] + (($data['active'] ?? true) ? [] : ['device_hash' => null]));

        return $this->show();
    }

    /** A code for the small Windows connector, good once and for ten minutes. */
    public function pairMachine(int $id): JsonResponse
    {
        Access::needs(Tenant::org(), 'machines', 'যন্ত্র সরাসরি যুক্ত করা');
        $code = strtoupper(substr(str_replace(['+', '/', '=', '0', 'O', 'I', '1'], '', base64_encode(random_bytes(30))), 0, 10));
        Machine::findOrFail($id)->update(['pairing_hash' => hash('sha256', $code), 'pairing_until' => now()->addMinutes(10)]);

        return response()->json(['code' => $code, 'server' => url('/')]);
    }

    public function machineNote(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:calibration,service,down,up', 'note' => 'required|string|min:3|max:1000', 'next_on' => 'nullable|date|required_if:kind,calibration']);
        $machine = Machine::findOrFail($id);
        MachineNote::create($data + ['machine_id' => $machine->id, 'member_id' => Tenant::member()->id]);
        $machine->update(match ($data['kind']) {
            'calibration' => ['calibrated_on' => now()->format('Y-m-d'), 'calibrate_by' => $data['next_on']], 'down' => ['down_since' => $machine->down_since ?? now()], 'up' => ['down_since' => null], default => []
        });

        return response()->json(['ok' => true]);
    }

    public function machineNotes(int $id): JsonResponse
    {
        return response()->json(MachineNote::where('machine_id', Machine::findOrFail($id)->id)->orderByDesc('id')->limit(200)->get()->map(fn ($n) => $n->only(['id', 'kind', 'note']) + ['next_on' => $n->next_on, 'at' => $n->created_at->toIso8601String(), 'by' => Member::find($n->member_id)?->name]));
    }

    /** A sheet with a frame and a scale, to fit the margins of the printed pad. */
    public function testPrint(): Response
    {
        $paper = Tenant::org()->setting('paper') + Org::DEFAULTS['paper'];

        return response(app(Paper::class)->page('paper.test', ['p' => $paper, 'w' => $paper['size'] === 'A5' ? 148 : 210, 'h' => $paper['size'] === 'A5' ? 210 : 297], 'Test', $paper['size'], false))->withHeaders(['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="test.pdf"']);
    }

    // ------------------------------------------------------------------ old data from Excel

    public function import(Request $request): JsonResponse
    {
        return response()->json(app(Importer::class)->read($request->validate(['kind' => 'required|in:patients,tests,prices'])['kind'], $request->file('file')), 201);
    }

    public function runImport(Request $request, int $id): JsonResponse
    {
        return response()->json(app(Importer::class)->run(Import::findOrFail($id), $request->validate(['map' => 'required|array', 'bijoy' => 'boolean'])));
    }

    public function undoImport(int $id): JsonResponse
    {
        return response()->json(app(Importer::class)->undo(Import::findOrFail($id)));
    }

    public function imports(): JsonResponse
    {
        return response()->json(Import::orderByDesc('id')->limit(20)->get()->map(fn ($i) => $i->only(['id', 'kind', 'name', 'state', 'errors']) + ['made' => count($i->made ?? []), 'at' => $i->created_at->toIso8601String()]));
    }
}
