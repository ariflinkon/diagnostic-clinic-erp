<?php

namespace App\Http\Controllers;

use App\Domain\Formulas;
use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Message;
use App\Models\Org;
use App\Models\Rule;
use App\Models\Support;
use App\Services\Access;
use App\Services\Backup;
use App\Services\Carrier;
use App\Services\Channels;
use App\Services\Hub;
use App\Services\Messenger;
use App\Services\SupportDesk;
use App\Support\Brand;
use App\Support\Catalogue;
use App\Support\Platform;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The part of an administrator of the product, whose pages are in the admin of the website. Nothing here opens a report or names a patient. */
class AdminController extends Controller
{
    private const CARRIERS = ['sms', 'whatsapp'];

    public function branding(): JsonResponse
    {
        $now = Brand::stored();
        $before = Platform::before('brand');
        $look = fn (array $b): array => ['name' => $b['name'], 'name_en' => $b['name_en'], 'title' => $b['title'], 'title_en' => $b['title_en'], 'main' => $b['main'], 'accent' => $b['accent'], 'font' => $b['font'], 'font_en' => $b['font_en'], 'pictures' => Brand::addresses($b['pictures']) + ['mark' => Brand::mark($b['main'], $b['accent'])], 'colours' => Brand::colours($b)];

        return response()->json($look($now) + ['themes' => Brand::THEMES, 'fonts' => Brand::fontNames('font'), 'fonts_en' => Brand::fontNames('font_en'), 'font_files' => ['bn' => Brand::fontFiles('font'), 'en' => Brand::fontFiles('font_en')], 'mark' => url('mark').'/{main}-{accent}.svg',
            'before' => $before === null ? null : $look(Brand::stored($before))]);
    }

    public function saveBranding(Request $request): JsonResponse
    {
        $colour = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'];
        $data = $request->validate(['name' => 'required|string|max:80', 'name_en' => 'required|string|max:80', 'title' => 'nullable|string|max:80', 'title_en' => 'nullable|string|max:80', 'main' => $colour, 'accent' => $colour,
            'font' => 'nullable|in:store,'.implode(',', array_keys(Brand::FONTS['font'])), 'font_en' => 'nullable|in:store,'.implode(',', array_keys(Brand::FONTS['font_en'])), 'pictures' => 'sometimes|array:'.implode(',', Brand::PICTURES), 'pictures.*' => 'nullable|string|max:2900000']);
        $pictures = array_map(fn ($b) => $b === null ? null : (string) base64_decode($b, true), $data['pictures'] ?? []);
        // All or nothing: a wrong second picture does not leave half a new brand.
        DB::transaction(fn () => Brand::save($data, $pictures));

        return $this->branding();
    }

    public function brandingBack(): JsonResponse
    {
        Brand::back();

        return $this->branding();
    }

    public function channels(): JsonResponse
    {
        return response()->json(['plans' => Channels::PLANS, 'channels' => Channels::now(), 'agencies' => Org::where('is_demo', false)->get()->countBy(fn (Org $o) => Channels::plan($o)), 'carriers' => collect(self::CARRIERS)->mapWithKeys(fn ($c) => [$c => Carrier::show($c)])]);
    }

    public function saveChannels(Request $request): JsonResponse
    {
        $rules = ['carriers' => 'sometimes|array:'.implode(',', self::CARRIERS), 'channels' => 'required|array:'.implode(',', Channels::ALL)];
        foreach (self::CARRIERS as $c) {
            $rules += ["carriers.$c" => 'sometimes|array:key,'.implode(',', Carrier::FIELDS[$c]), "carriers.$c.*" => 'nullable|string|max:2000', "carriers.$c.key" => 'nullable|string|min:4|max:500'];
        }
        foreach (Channels::ALL as $c) {
            $rules += ["channels.$c" => 'required|array:mode,cost,plans', "channels.$c.mode" => 'required|in:'.($c === Channels::SHARE ? 'off,on' : 'off,test,on'), "channels.$c.cost" => 'nullable|integer|min:0|max:100000', "channels.$c.plans" => 'required|array:'.implode(',', Channels::PLANS), "channels.$c.plans.*" => 'array:on,quota', "channels.$c.plans.*.on" => 'required|boolean', "channels.$c.plans.*.quota" => 'nullable|integer|min:0|max:1000000'];
        }
        $data = $request->validate($rules);
        // Together: a refused channel does not leave a half changed account behind.
        try {
            DB::transaction(function () use ($data) {
                foreach ($data['carriers'] ?? [] as $c => $one) {
                    Carrier::save($c, $one);
                }
                Channels::save($data['channels']);
            });
        } catch (Refused $e) {
            // The rows went back, and so must what was remembered of them.
            foreach (['channels', ...array_map(fn ($c) => "carrier.$c", self::CARRIERS), ...array_map(fn ($c) => "secret.carrier.$c", self::CARRIERS)] as $k) {
                Cache::forget("platform.$k");
            }
            throw $e;
        }

        return $this->channels();
    }

    public function report(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');

        return response()->json(['month' => $month, 'months' => collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m')), 'rows' => Messenger::report($month)]);
    }

    public function overview(): JsonResponse
    {
        $orgs = Org::where('is_demo', false)->get();
        $quiet = $orgs->filter(fn (Org $o) => $o->last_used_at === null || $o->last_used_at->lt(now()->subDays(7)));
        // Only trials that had their time to decide; one that began yesterday is no answer yet.
        $tried = $orgs->filter(fn (Org $o) => $o->tried_at !== null && $o->tried_at->lt(now()->subDays(14)));
        $size = (int) DB::selectOne('select coalesce(sum(data_length + index_length), 0) as n from information_schema.tables where table_schema = database()')->n;
        $minute = Cache::get('clinic.minute');
        $copy = Backup::last();
        $days = Bill::withoutGlobalScope('org')->whereIn('org_id', $orgs->modelKeys())->where('practice', false)->where('day', '>=', now()->subDays(13)->format('Y-m-d'))->selectRaw('day, count(*) as bills, count(distinct org_id) as orgs')->groupBy('day')->orderByDesc('day')->get();

        return response()->json([
            'states' => $orgs->countBy(fn (Org $o) => $this->state($o)),
            'facts' => [
                ['Centres', number_format($orgs->count()), null, null],
                ['Not used for 7 days', number_format($quiet->count()), $quiet->take(5)->pluck('name')->implode(', ') ?: null, $quiet->isEmpty() ? null : 'warning'],
                ['Trials that became customers', $tried->isEmpty() ? '-' : round($tried->whereNotNull('paid_at')->count() * 100 / $tried->count()).'%', $tried->whereNotNull('paid_at')->count().' of '.$tried->count().' trials older than 14 days', null],
                ['Bills this month', number_format(Bill::withoutGlobalScope('org')->whereIn('org_id', $orgs->modelKeys())->where('practice', false)->where('day', '>=', now()->startOfMonth()->format('Y-m-d'))->count()), null, null],
                ['Database', number_format($size / 1048576).' MB', null, null],
                ['Last backup', $copy === null ? 'Never' : $copy['at'], $copy === null ? 'Set BACKUP_KEY' : number_format($copy['bytes'] / 1024).' KB, second place: '.($copy['second'] ?? 'not set'), $copy === null || $copy['old'] ? 'danger' : null],
                ['Task of every minute', $minute === null ? 'Never ran' : $minute, null, $minute === null || now()->diffInMinutes($minute, true) > 10 ? 'danger' : null],
            ],
            'daily' => ['columns' => ['Centres at work', 'Bills'], 'rows' => $days->map(fn ($d) => [(string) Carbon::parse($d->day)->format('Y-m-d'), (int) $d->orgs, (int) $d->bills])],
            'missing' => array_values(array_filter([Schema::hasTable('platform_files') ? null : 'Run the migrations', filled(config('clinic.backup.key')) ? null : 'BACKUP_KEY', filled(config('clinic.copy.disk')) ? null : 'CLINIC_COPY_DISK (a second place for backups)', Carrier::ready('sms') ? null : 'Account of an SMS company', Carrier::ready('whatsapp') ? null : 'WhatsApp Business account', (Platform::get('settings')['support_phone'] ?? null) === null ? 'Phone number of the support' : null])),
            'alarms' => array_values(array_filter([$minute === null || now()->diffInMinutes($minute, true) > 10 ? 'The task of every minute does not run, so dangerous results are not passed on to owners.' : null, $copy !== null && $copy['old'] ? 'No backup was made for more than 26 hours.' : null,
                ($n = Message::withoutGlobalScope('org')->where('state', 'failed')->where('created_at', '>', now()->subDay())->count()) > 0 ? "$n messages failed in 24 hours." : null])),
        ]);
    }

    public function customers(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => 'nullable|string|max:120', 'state' => 'nullable|string|max:20', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $like = '%'.addcslashes((string) ($data['search'] ?? ''), '%_\\').'%';
        $all = Org::with('owner')->where('is_demo', false)->when(filled($data['search'] ?? null), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('name_en', 'like', $like)->orWhereHas('owner', fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))))
            ->orderByDesc('id')->get()->when(filled($data['state'] ?? null), fn ($c) => $c->filter(fn (Org $o) => $this->state($o) === $data['state']))->values();
        $rows = $all->forPage($data['page'] ?? 1, $data['per_page'] ?? 25);

        return response()->json(['items' => $rows->map(fn (Org $o) => $this->brief($o))->values(), 'total' => $all->count()]);
    }

    public function customer(Request $request): JsonResponse
    {
        $o = $this->org($request);

        return response()->json($this->brief($o) + ['checked_at' => $o->access_at?->toIso8601String(), 'created_at' => $o->created_at->toIso8601String(), 'devices' => []]);
    }

    public function recheck(Request $request): JsonResponse
    {
        $o = $this->org($request);
        $o->forceFill(['access_at' => null])->save();
        Hub::refresh($o);

        return response()->json($this->brief($o->refresh()));
    }

    public function suspend(Request $request): JsonResponse
    {
        $o = $this->org($request);
        $on = $request->validate(['suspend' => 'required|boolean'])['suspend'];
        $o->forceFill($on ? ['suspended_at' => now(), 'suspended_reason' => $request->input('reason')] : ['suspended_at' => null, 'suspended_reason' => null])->save();

        return response()->json($this->brief($o));
    }

    public function look(Request $request): JsonResponse
    {
        return response()->json(SupportDesk::look($this->org($request)));
    }

    // ------------------------------------------------------------------ rules of the country and the library

    public function settings(): JsonResponse
    {
        $s = Platform::get('settings') ?? [];

        return response()->json(['providers' => [], 'settings' => [
            'support_phone' => $s['support_phone'] ?? null,
            'formulas' => collect(Formulas::ALL)->map(fn ($f, $k) => ['key' => $k, 'name' => $f[0], 'version' => Formulas::VERSION, 'source' => $s['formulas'][$k]['source'] ?? null, 'approved_by' => $s['formulas'][$k]['approved_by'] ?? null, 'approved_on' => $s['formulas'][$k]['approved_on'] ?? null])->values(),
            'rules' => Rule::orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get()->map(fn (Rule $r) => ['id' => $r->id, 'key' => $r->key, 'value' => $r->value, 'starts_on' => $r->starts_on->format('Y-m-d'), 'source' => $r->source, 'note' => $r->note]),
            'rules_now' => collect(Rule::DEFAULTS)->map(fn ($v, $k) => Rule::at($k)),
            'tests' => Platform::get('library')['tests'] ?? [], 'machines' => Platform::get('library')['machines'] ?? [], 'catalogue' => collect(Catalogue::tests())->map(fn ($t) => $t[0]),
        ]]);
    }

    /** A rule is added with the day it starts. One that has started is never changed: reports and bills of its time refer to it. */
    public function saveSettings(Request $request): JsonResponse
    {
        $s = $request->validate([
            'settings' => 'required|array', 'settings.support_phone' => ['nullable', 'regex:/^\+?[0-9 -]{6,20}$/'],
            'settings.formulas' => 'sometimes|array', 'settings.formulas.*.key' => 'required|in:'.implode(',', array_keys(Formulas::ALL)), 'settings.formulas.*.source' => 'nullable|string|max:300', 'settings.formulas.*.approved_by' => 'nullable|string|max:200', 'settings.formulas.*.approved_on' => 'nullable|date_format:Y-m-d',
            'settings.rule' => 'nullable|array', 'settings.rule.key' => 'required_with:settings.rule|in:'.implode(',', array_keys(Rule::DEFAULTS)), 'settings.rule.value' => 'required_with:settings.rule|array', 'settings.rule.starts_on' => 'required_with:settings.rule|date_format:Y-m-d|after_or_equal:today', 'settings.rule.source' => 'required_with:settings.rule|string|min:3|max:500', 'settings.rule.note' => 'required_with:settings.rule|string|min:3|max:500',
            'settings.tests' => 'sometimes|array|max:2000', 'settings.tests.*.code' => ['required', 'regex:/^[a-z0-9-]{2,20}$/', 'distinct'], 'settings.tests.*.name' => 'required|string|max:120', 'settings.tests.*.dept' => 'required|in:'.implode(',', array_keys(Catalogue::DEPTS)), 'settings.tests.*.specimen' => 'nullable|string|max:40', 'settings.tests.*.tube' => 'nullable|in:'.implode(',', array_keys(Catalogue::TUBES)), 'settings.tests.*.minutes' => 'required|integer|min:1|max:100000',
            'settings.tests.*.fields' => 'required|array|min:1|max:60', 'settings.tests.*.fields.*.code' => ['required', 'regex:/^[A-Za-z0-9_-]{1,20}$/'], 'settings.tests.*.fields.*.name' => 'required|string|max:120', 'settings.tests.*.fields.*.unit' => 'nullable|string|max:30', 'settings.tests.*.fields.*.kind' => 'required|in:number,text,choice', 'settings.tests.*.fields.*.decimals' => 'nullable|integer|min:0|max:4', 'settings.tests.*.fields.*.choices' => 'nullable|array|max:30', 'settings.tests.*.fields.*.choices.*' => 'string|max:60',
            'settings.machines' => 'sometimes|array|max:200', 'settings.machines.*.name' => 'required|string|max:120', 'settings.machines.*.source' => 'required|string|max:300', 'settings.machines.*.map' => 'required|array|min:1|max:100', 'settings.machines.*.map.*' => ['string', 'regex:/^[A-Za-z0-9_-]{1,20}$/'],
        ])['settings'];
        $clash = array_intersect(array_column($s['tests'] ?? [], 'code'), array_map('strval', array_keys(Catalogue::built())));
        $clash === [] || throw new Refused('This code is in the built-in list already: '.implode(', ', $clash), 'CODE');
        if ($rule = $s['rule'] ?? null) {
            Rule::create(['key' => $rule['key'], 'value' => $this->ruleValue($rule['key'], $rule['value']), 'starts_on' => $rule['starts_on'], 'source' => $rule['source'], 'note' => $rule['note'], 'set_by' => $request->input('admin')]);
        }
        $old = Platform::get('settings') ?? [];
        Platform::put('settings', ['support_phone' => array_key_exists('support_phone', $s) ? $s['support_phone'] : $old['support_phone'] ?? null, 'formulas' => isset($s['formulas']) ? collect($s['formulas'])->mapWithKeys(fn ($f) => [$f['key'] => collect($f)->only(['source', 'approved_by', 'approved_on'])->all()])->all() : $old['formulas'] ?? []]);
        $library = Platform::get('library') ?? [];
        Platform::put('library', ['tests' => $s['tests'] ?? $library['tests'] ?? [], 'machines' => array_map(fn ($m) => $m + ['key' => Str::slug($m['name'])], $s['machines'] ?? $library['machines'] ?? [])]);

        return $this->settings();
    }

    /** @param array<string, mixed> $v @return array<string, mixed> */
    private function ruleValue(string $key, array $v): array
    {
        if ($key === 'price_cap') {
            $caps = [];
            foreach ($v as $code => $amount) {
                isset(Catalogue::tests()[$code]) || isset(Catalogue::panels()[$code]) || throw new Refused("No test has the code $code.", 'CODE');
                is_int($amount) && $amount > 0 || throw new Refused("The highest price of $code must be whole poisha.", 'PRICE');
                $caps[(string) $code] = $amount;
            }

            return $caps;
        }
        if ($key === 'signature') {
            $signers = (int) ($v['signers'] ?? 0);
            $registered = (int) ($v['registered'] ?? 0);
            $signers >= 1 && $signers <= 4 && $registered >= 1 && $registered <= $signers || throw new Refused('One to four signers, at least one of them registered.', 'SIGNERS');

            return ['signers' => $signers, 'registered' => $registered, 'electronic' => (bool) ($v['electronic'] ?? false), 'on_licence' => (bool) ($v['on_licence'] ?? false)];
        }

        return ['allowed' => (bool) ($v['allowed'] ?? false)] + ($key === 'home_collection' ? ['warning' => (bool) ($v['warning'] ?? true)] : []);
    }

    private function org(Request $request): Org
    {
        return Org::with('owner')->where('is_demo', false)->findOrFail($request->validate(['company' => 'required|integer'])['company']);
    }

    private function state(Org $o): string
    {
        $a = Access::of($o);

        return match (true) {
            $o->suspended_at !== null => 'suspended', $a['state'] === 'active' => $a['trial'] ? 'trial' : 'active', $a['state'] === 'grace' => 'grace', default => 'read_only'
        };
    }

    /** @return array<string, mixed> */
    private function brief(Org $o): array
    {
        $limit = $o->access['entitlements']['bills_month'] ?? null;
        $bills = Bill::withoutGlobalScope('org')->where('org_id', $o->id)->where('practice', false)->where('day', '>=', now()->startOfMonth()->format('Y-m-d'))->count();
        $files = Cache::remember("org-size.$o->id", 3600, fn () => (int) round(collect(Storage::disk(config('clinic.disk'))->allFiles("orgs/$o->id"))->sum(fn ($f) => Storage::disk(config('clinic.disk'))->size($f)) / 1048576));
        $line = fn (int $used, ?int $max) => ['used' => $used, 'limit' => $max, 'warn' => $max !== null && $used >= 0.8 * $max, 'full' => $max !== null && $used >= $max];
        $support = Support::withoutGlobalScope('org')->where('org_id', $o->id)->whereNull('ended_at')->where('until', '>', now())->max('until');

        return ['id' => $o->id, 'name' => $o->name, 'owner' => ['name' => $o->owner->name, 'email' => $o->owner->email, 'geckox_id' => $o->owner->hub_id], 'kind' => $o->kind, 'state' => $this->state($o), 'suspended_reason' => $o->suspended_at === null ? null : ($o->suspended_reason ?? '-'), 'delete_requested_at' => null,
            'plan_name' => $o->access['plan_name'] ?? $o->access['plan'] ?? null, 'ends_at' => isset($o->access['ends_at']) ? date(DATE_ATOM, $o->access['ends_at']) : null, 'usage' => ['storage_mb' => $line($files, null), 'bills' => $line($bills, is_int($limit) ? $limit : null)],
            'last_active_at' => $o->last_used_at?->toIso8601String(), 'license' => $o->access['license'] ?? null, 'support_until' => $support === null ? null : Carbon::parse($support)->toIso8601String()];
    }
}
