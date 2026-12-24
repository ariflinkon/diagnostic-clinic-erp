<?php

namespace App\Http\Controllers;

use App\Domain\Digits;
use App\Domain\Money;
use App\Exceptions\Refused;
use App\Http\Middleware\Shell;
use App\Models\Admission;
use App\Models\Bed;
use App\Models\Bill;
use App\Models\Birth;
use App\Models\Charge;
use App\Models\Item;
use App\Models\Member;
use App\Models\Operation;
use App\Models\Package;
use App\Models\PaperFile;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Models\WardLog;
use App\Models\WardOrder;
use App\Services\Ledger;
use App\Services\Paper;
use App\Services\StockDesk;
use App\Services\TheatreDesk;
use App\Services\WardDesk;
use App\Support\Files;
use App\Support\Sheet;
use App\Support\Tenant;
use App\Support\Trail;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** The desk of the wards. Care is seen by nurses and doctors, money by those at the counter; each answer holds only the part its reader may see. */
class WardController extends Controller
{
    public function __construct(private readonly WardDesk $desk, private readonly TheatreDesk $theatre) {}

    /** The plan of the wards as they are built, with who lies where. */
    public function index(): JsonResponse
    {
        $me = Tenant::member();
        $in = Admission::with(['patient', 'doctor'])->where('state', '!=', 'discharged')->get()->keyBy('bed_id');
        $due = $this->overdue($in->pluck('id')->all());
        $mine = fn (Admission $a) => $me->may('ward.view') || $me->may('admit') || $this->own($a);

        return response()->json([
            'beds' => Bed::where('active', true)->when($me->branch_id, fn ($q, $b) => $q->where('branch_id', $b))->orderBy('ward')->orderBy('row')->orderBy('col')->get()->map(function (Bed $b) use ($in, $mine, $due) {
                $a = $b->state === 'busy' ? $in->get($b->id) : null;

                return $b->only(['id', 'ward', 'label', 'kind', 'rate', 'col', 'row', 'state']) + ['in' => $a === null ? null : ($mine($a) ? ['id' => $a->id, 'no' => $a->no, 'name' => $a->patient->name, 'age' => $a->patient->age(), 'sex' => $a->patient->sex, 'doctor' => $a->doctor->name, 'state' => $a->state, 'days' => (int) $a->admitted_at->startOfDay()->diffInDays(now()->startOfDay()) + 1, 'late' => $due[$a->id] ?? 0] : ['id' => null])];
            }),
            'doctors' => Member::where('active', true)->whereJsonContains('roles', 'doctor')->orderBy('name')->get()->map(fn (Member $m) => ['id' => $m->id, 'name' => $m->name, 'title' => $m->title, 'bmdc' => filled($m->bmdc_no) && $m->bmdc_until?->gte(today())]),
            'packages' => Package::where('active', true)->orderBy('name')->get(),
            'consents' => WardDesk::CONSENTS, 'ways' => WardDesk::WAYS,
        ]);
    }

    /** Doses whose time passed more than half an hour ago and that nobody ticked. @param list<int> $ids @return array<int, int> */
    private function overdue(array $ids): array
    {
        $given = WardLog::whereIn('admission_id', $ids)->where('kind', 'given')->where('at', '>=', now()->startOfDay())->get()->mapWithKeys(fn (WardLog $l) => [$l->ward_order_id.($l->data['slot'] ?? '') => true]);
        $late = [];
        foreach (WardOrder::whereIn('admission_id', $ids)->whereNull('stopped_at')->get() as $o) {
            foreach ($o->times ?? [] as $slot) {
                $at = now()->setTimeFromTimeString($slot);
                if ($at->lt(now()->subMinutes(30)) && $at->gt($o->created_at) && ! isset($given[$o->id.$slot])) {
                    $late[$o->admission_id] = ($late[$o->admission_id] ?? 0) + 1;
                }
            }
        }

        return $late;
    }

    /** A doctor sees those in their care and those they operate on. */
    private function own(Admission $a): bool
    {
        $id = Tenant::member()->id;

        return Tenant::member()->isA('doctor') && ($a->doctor_id === $id || $a->operations()->where(fn ($q) => $q->where('surgeon_id', $id)->orWhere('assistant_id', $id)->orWhere('anaesthetist_id', $id))->exists());
    }

    private function care(Admission $a): bool
    {
        return Tenant::member()->may('ward.view') || $this->own($a);
    }

    private function find(int $id): Admission
    {
        $a = Admission::with(['patient', 'doctor', 'bed', 'package'])->findOrFail($id);
        $this->care($a) || Tenant::member()->may('admit') || throw new Refused('এই রোগী আপনার দায়িত্বে নেই।', 'NOT_YOURS', status: 403);

        return $a;
    }

    public function show(int $id): JsonResponse
    {
        $a = $this->find($id);
        $care = $this->care($a);
        $care && Trail::seen($a, $a->patient_id, 'screen');
        $me = Tenant::member();
        $money = $me->may('admit') || $me->may('bill.view');
        $money && $this->desk->nights($a);

        return response()->json([
            'id' => $a->id, 'no' => $a->no, 'state' => $a->state, 'patient' => $a->patient->brief(), 'doctor' => $a->doctor->name, 'bed' => $a->bed?->only(['id', 'label', 'ward', 'kind', 'rate']), 'package' => $a->package,
            'guardian' => $a->guardian, 'guardian_phone' => $a->guardian_phone, 'consents' => array_keys($a->consents ?? []), 'admitted_at' => $a->admitted_at->toIso8601String(), 'signed' => $a->discharge_by !== null,
            'papers' => PaperFile::where('subject_type', 'admissions')->where('subject_id', $a->id)->when(! $care, fn ($q) => $q->whereRaw('1 = 0'))->get(['id', 'name']),
            'births' => $a->births()->with('baby')->get()->map(fn (Birth $b) => ['id' => $b->id, 'name' => $b->baby->name, 'code' => $b->pair_code, 'at' => $b->born_at->toIso8601String(), 'grams' => $b->grams, 'way' => $b->way, 'sex' => $b->baby->sex]),
            'care' => $care ? $this->sheet($a) : null, 'money' => $money ? $this->bill($a) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function sheet(Admission $a): array
    {
        $logs = WardLog::with(['member', 'wardOrder'])->where('admission_id', $a->id)->latest('at')->latest('id')->limit(120)->get();

        return [
            'reason' => $a->reason, 'discharge' => $a->discharge,
            'orders' => WardOrder::with(['member', 'item'])->where('admission_id', $a->id)->orderByRaw('stopped_at is not null')->orderBy('id')->get()->map(fn (WardOrder $o) => ['id' => $o->id, 'kind' => $o->kind, 'text' => $o->text, 'times' => $o->times ?? [], 'by' => $o->member->name, 'from' => $o->created_at->toIso8601String(), 'stopped' => $o->stopped_at?->toIso8601String(), 'item' => $o->item?->only(['id', 'name', 'unit', 'controlled']),
                'today' => $logs->filter(fn (WardLog $l) => $l->ward_order_id === $o->id && $l->at->isToday())->map(fn (WardLog $l) => ['slot' => $l->data['slot'] ?? null, 'given' => $l->data['given'], 'by' => $l->member->name, 'at' => $l->at->toIso8601String(), 'why' => $l->data['why'] ?? null])->values()]),
            'logs' => $logs->map(fn (WardLog $l) => ['id' => $l->id, 'kind' => $l->kind, 'at' => $l->at->toIso8601String(), 'by' => $l->member->name, 'data' => $l->data, 'order' => $l->wardOrder?->text]),
            'operations' => $a->operations()->with(['surgeon', 'assistant', 'anaesthetist'])->orderBy('starts_at')->get()->map(fn (Operation $o) => $this->operation($o)),
        ];
    }

    /** @return array<string, mixed> */
    private function operation(Operation $o): array
    {
        return ['id' => $o->id, 'admission_id' => $o->admission_id, 'name' => $o->name, 'at' => $o->starts_at->toIso8601String(), 'minutes' => $o->minutes, 'state' => $o->state, 'surgeon' => $o->surgeon->name, 'assistant' => $o->assistant->name, 'anaesthetist' => $o->anaesthetist->name, 'note' => $o->note, 'used' => $o->used ?? [], 'started_at' => $o->started_at?->toIso8601String(), 'done_at' => $o->done_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function bill(Admission $a): array
    {
        $undone = Charge::where('admission_id', $a->id)->where('kind', 'undo')->pluck('ref')->map(fn ($r) => (int) substr((string) $r, 5))->all();

        return ['sums' => $this->desk->sums($a), 'tonight' => in_array($a->state, ['settled', 'discharged'], true) ? 0 : (int) $a->bed?->rate,
            'charges' => Charge::where('admission_id', $a->id)->orderBy('day')->orderBy('id')->get()->map(fn (Charge $c) => $c->only(['id', 'kind', 'name', 'qty', 'amount', 'in_package']) + ['day' => $c->day->format('Y-m-d'), 'undone' => in_array($c->id, $undone, true)]),
            'payments' => $a->payments()->with('member')->orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'method' => $p->method, 'amount' => $p->amount, 'note' => $p->note, 'by' => $p->member->name, 'at' => $p->created_at->toIso8601String()]),
            'bills' => $this->desk->bills($a)->map(fn (Bill $b) => ['id' => $b->id, 'no' => $b->no, 'day' => $b->day->format('Y-m-d'), 'net' => $b->net, 'due' => $b->due()])];
    }

    public function admit(Request $request): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'patient_id' => 'nullable|integer', 'patient' => 'required_without:patient_id|array', 'patient.name' => 'required_without:patient_id|string|max:120', 'patient.phone' => 'nullable|string|max:20', 'patient.age' => 'nullable|string|max:12', 'patient.sex' => 'nullable|in:male,female,other', 'patient.new_for_sure' => 'boolean', 'patient.consent' => 'boolean',
            'doctor_id' => 'required|integer', 'bed_id' => 'required|integer', 'package_id' => 'nullable|integer', 'guardian' => 'required|string|max:120', 'guardian_phone' => 'nullable|string|max:20', 'reason' => 'nullable|string|max:1000', 'consents' => 'array', 'consents.*' => 'in:'.implode(',', array_keys(WardDesk::CONSENTS)), 'advance' => 'nullable|integer|min:0', 'method' => 'nullable|in:'.implode(',', array_keys(Ledger::METHODS))]);

        return $this->show($this->desk->admit(['consents' => $data['consents'] ?? [], 'advance' => (int) ($data['advance'] ?? 0)] + $data, Shell::counter($request))->id)->setStatusCode(201);
    }

    /** Runs one step on an admission and answers with how it stands now. */
    private function step(int $id, Closure $work): JsonResponse
    {
        $work($this->find($id));

        return $this->show($id);
    }

    public function move(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['bed_id' => 'required|integer']);

        return $this->step($id, fn ($a) => $this->desk->move($a, $data['bed_id']));
    }

    public function bed(Request $request, int $id): JsonResponse
    {
        $this->desk->cleaned(Bed::findOrFail($id), $request->boolean('clean'));

        return $this->index();
    }

    public function consent(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:'.implode(',', array_keys(WardDesk::CONSENTS))]);

        return $this->step($id, fn ($a) => $this->desk->consent($a, $data['kind']));
    }

    public function scan(Request $request, int $id): JsonResponse
    {
        return $this->step($id, fn ($a) => PaperFile::create(['subject_type' => 'admissions', 'subject_id' => $a->id, 'name' => Str::limit($request->file('file')?->getClientOriginalName() ?? 'paper', 100, ''), 'file_path' => Files::keep($request->file('file'), 'paper', Files::PAPER), 'member_id' => Tenant::member()->id]));
    }

    // ------------------------------------------------------------------ care

    public function order(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:drug,fluid,care,diet', 'text' => 'required|string|max:1000', 'times' => 'array|max:12', 'times.*' => 'date_format:H:i', 'item_id' => 'nullable|integer']);

        return $this->step($id, function ($a) use ($data) {
            $this->own($a) || throw new Refused('এই রোগী আপনার দায়িত্বে নেই।', 'NOT_YOURS', status: 403);
            $this->desk->order($a, $data);
        });
    }

    public function stop(int $id): JsonResponse
    {
        $o = WardOrder::with('admission')->findOrFail($id);
        $this->own($o->admission) || throw new Refused('এই রোগী আপনার দায়িত্বে নেই।', 'NOT_YOURS', status: 403);

        return $this->step($o->admission_id, fn () => $this->desk->stop($o));
    }

    public function give(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['slot' => 'nullable|date_format:H:i', 'given' => 'required|boolean', 'why' => 'nullable|string|max:300', 'qty' => 'nullable|integer|min:1|max:1000', 'witness_id' => 'nullable|integer']);
        $o = WardOrder::findOrFail($id);

        return $this->step($o->admission_id, fn () => $this->desk->give($o, $data));
    }

    public function write(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:vital,fluid,note,handover', 'data' => 'required|array:bp,pulse,temp,resp,spo2,in,out,what,text,to', 'data.*' => 'nullable|string|max:1500']);

        return $this->step($id, fn ($a) => $this->desk->write($a, $data['kind'], $data['data']));
    }

    /** Gloves, syringes, a drip set: from the shelf onto the bill. Medicines go through an order. */
    public function used(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['item_id' => 'required|integer', 'qty' => 'required|integer|min:1|max:1000']);

        return $this->step($id, function ($a) use ($data) {
            $item = Item::where('kind', 'supply')->findOrFail($data['item_id']);
            $log = $this->desk->write($a, 'used', ['item' => $item->name, 'qty' => (string) $data['qty']]);
            $this->desk->used($a, $item, $data['qty'], $log);
        });
    }

    /** What stands on the shelf of the ward. */
    public function items(): JsonResponse
    {
        return response()->json(collect(app(StockDesk::class)->shelf())->whereIn('kind', ['drug', 'supply'])->map(fn ($i) => array_intersect_key($i, array_flip(['id', 'name', 'kind', 'unit', 'good', 'controlled'])))->values());
    }

    /** Those who may stand by when a controlled medicine is given, and those a shift is handed to. */
    public function staff(): JsonResponse
    {
        return response()->json(Member::where('active', true)->whereKeyNot(Tenant::member()->id)->where(fn ($q) => $q->whereJsonContains('roles', 'nurse')->orWhereJsonContains('roles', 'doctor')->orWhereJsonContains('roles', 'manager')->orWhereJsonContains('roles', 'owner'))->orderBy('name')->get(['id', 'name']));
    }

    // ------------------------------------------------------------------ operations and births

    public function operations(Request $request): JsonResponse
    {
        $day = $request->validate(['day' => 'nullable|date_format:Y-m-d'])['day'] ?? now()->format('Y-m-d');
        $rows = Operation::with(['surgeon', 'assistant', 'anaesthetist', 'admission.patient', 'admission.bed'])->whereDate('starts_at', $day)->orderBy('starts_at')->get()->filter(fn (Operation $o) => $this->care($o->admission));

        return response()->json(['day' => $day, 'before' => TheatreDesk::BEFORE, 'after' => TheatreDesk::AFTER, 'rows' => $rows->map(fn (Operation $o) => $this->operation($o) + ['patient' => $o->admission->patient->name, 'no' => $o->admission->no, 'bed' => $o->admission->bed?->label])->values()]);
    }

    public function plan(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:200', 'starts_at' => 'required|date', 'minutes' => 'required|integer|min:5|max:1440', 'surgeon_id' => 'required|integer', 'assistant_id' => 'required|integer', 'anaesthetist_id' => 'required|integer', 'charge' => 'nullable|integer|min:0|max:1000000000', 'surgeon_fee' => 'nullable|integer|min:0|max:1000000000', 'operation_id' => 'nullable|integer']);

        return $this->step($id, fn ($a) => $this->theatre->plan($a, $data, isset($data['operation_id']) ? $a->operations()->findOrFail($data['operation_id']) : null));
    }

    public function operate(Request $request, int $id, string $what): JsonResponse
    {
        $o = Operation::findOrFail($id);
        $data = $request->validate(match ($what) {
            'start' => ['ticked' => 'array', 'ticked.*' => 'string|max:20'],
            'finish' => ['ticked' => 'array', 'ticked.*' => 'string|max:20', 'used' => 'array|max:60', 'used.*.item_id' => 'required|integer', 'used.*.qty' => 'required|integer|min:1|max:1000', 'note' => 'required|string|min:3|max:5000'],
            'cancel' => ['why' => 'required|string|min:3|max:300'],
        });

        return $this->step($o->admission_id, fn () => match ($what) {
            'start' => $this->theatre->start($o, $data['ticked'] ?? []), 'finish' => $this->theatre->finish($o, $data['ticked'] ?? [], $data['used'] ?? [], $data['note']), 'cancel' => $this->theatre->cancel($o, $data['why'])
        });
    }

    public function born(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['born_at' => 'required|date', 'grams' => 'required|integer|min:200|max:9000', 'way' => 'required|in:normal,caesarean,assisted', 'sex' => 'required|in:male,female,other', 'father' => 'nullable|string|max:120', 'mother' => 'nullable|string|max:120', 'address' => 'nullable|string|max:300']);

        return $this->step($id, fn ($a) => $this->theatre->born($a, $data));
    }

    // ------------------------------------------------------------------ money and leaving

    public function charge(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'name' => 'required|string|min:2|max:120', 'amount' => 'required|integer|min:1|max:100000000', 'qty' => 'nullable|integer|min:1|max:1000']);

        return $this->step($id, fn ($a) => $this->desk->add($a, $data['uuid'], $data['name'], $data['amount'], $data['qty'] ?? 1));
    }

    public function undo(Request $request, int $id): JsonResponse
    {
        $why = $request->validate(['why' => 'required|string|min:3|max:200'])['why'];
        $c = Charge::findOrFail($id);

        return $this->step($c->admission_id, fn () => $this->desk->undo($c, $why));
    }

    public function discount(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['amount' => 'required|integer|min:1', 'why' => 'required|string|min:3|max:200']);

        return $this->step($id, fn ($a) => $this->desk->discount($a, $data['amount'], $data['why']));
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'amount' => 'required|integer', 'method' => 'required|in:'.implode(',', array_keys(Ledger::METHODS)), 'note' => 'nullable|string|max:200']);
        $data['amount'] < 0 && ! Tenant::member()->may('bill.approve') && throw new Refused('অগ্রিম ফেরত দিতে মালিক বা ম্যানেজার লাগবে।', 'FORBIDDEN', status: 403);

        return $this->step($id, fn ($a) => $this->desk->pay($a, $data, Shell::counter($request)));
    }

    public function settle(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['method' => 'required|in:'.implode(',', array_keys(Ledger::METHODS)), 'why' => 'nullable|string|max:200']);

        return $this->step($id, fn ($a) => $this->desk->settle($a, $data['method'], $data['why'] ?? null, Shell::counter($request)));
    }

    public function discharge(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['way' => 'required|in:'.implode(',', array_keys(WardDesk::WAYS)), 'diagnosis' => 'required|string|max:2000', 'treatment' => 'required|string|max:4000', 'medicines' => 'array|max:40', 'medicines.*' => 'string|max:300', 'advice' => 'nullable|string|max:3000', 'return_on' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'pin' => 'required|string|max:12']);
        $pin = $data['pin'];
        unset($data['pin']);

        return $this->step($id, function ($a) use ($data, $pin) {
            $this->own($a) || throw new Refused('এই রোগী আপনার দায়িত্বে নেই।', 'NOT_YOURS', status: 403);
            $this->desk->discharge($a, $data, $pin);
        });
    }

    public function keep(int $id): JsonResponse
    {
        return $this->step($id, function ($a) {
            $this->own($a) || throw new Refused('এই রোগী আপনার দায়িত্বে নেই।', 'NOT_YOURS', status: 403);
            $this->desk->keep($a);
        });
    }

    public function leave(Request $request, int $id): JsonResponse
    {
        $pairs = $request->validate(['pairs' => 'array|max:10', 'pairs.*' => 'string|max:12'])['pairs'] ?? [];
        $this->desk->leave($this->find($id), $pairs);

        return $this->index();
    }

    // ------------------------------------------------------------------ papers

    private function pdf(string $view, array $data, string $title, string $format = 'A4', bool $head = true, array $margins = []): Response
    {
        return response(app(Paper::class)->page("paper.ward.$view", $data, $title, $format, $head, $margins))->withHeaders(['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$view.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function paper(Request $request, int $id, string $what): Response
    {
        $a = $this->find($id);
        $me = Tenant::member();
        if ($what === 'bill') {
            $me->may('admit') || $me->may('bill.view') || abort(403);
            $this->desk->nights($a);
            $day = $request->validate(['day' => 'nullable|date_format:Y-m-d'])['day'] ?? null;

            return $this->pdf('bill', ['a' => $a, 'day' => $day] + $this->bill($a), $a->no);
        }
        if ($what === 'wrist') {
            return $this->pdf('wrist', ['a' => $a, 'births' => $a->births()->with('baby')->get()], $a->no, 'A5-L', false, ['margin_top' => 10, 'margin_bottom' => 8]);
        }
        if ($what === 'consent') {
            $kind = $request->validate(['kind' => 'required|in:'.implode(',', array_keys(WardDesk::CONSENTS))])['kind'];
            $text = Tenant::org()->setting('consent_text')[$kind] ?? null;
            blank($text) && throw new Refused('এই সম্মতিপত্রের লেখা বসানো নেই। মালিক সেটিংস → ওয়ার্ডে বসাবেন।', 'NO_TEXT');

            return $this->pdf('consent', ['a' => $a, 'title' => WardDesk::CONSENTS[$kind].'-এর সম্মতিপত্র', 'text' => $text], $a->no);
        }
        $this->care($a) || abort(403);
        if ($what === 'birth') {
            return $this->pdf('birth', ['a' => $a, 'births' => $a->births()->with('baby')->get()], $a->no);
        }
        // The paper to go home with is only printed once it is signed.
        $a->discharge_by === null && throw new Refused('ডাক্তার এখনো সই করেননি।', 'NOT_SIGNED');
        Trail::seen($a, $a->patient_id, 'print');

        return $this->pdf('discharge', ['a' => $a, 'd' => $a->discharge, 'by' => Member::findOrFail($a->discharge_by), 'operations' => $a->operations()->with('surgeon')->where('state', 'done')->get()], $a->no);
    }

    /** What a package has and has not, for the wall and for the hand of a relative. */
    public function package(int $id): Response
    {
        return $this->pdf('package', ['p' => Package::findOrFail($id)], 'প্যাকেজ', 'A5');
    }

    // ------------------------------------------------------------------ medicines of the ward

    /** The separate book of controlled medicines: what came, who got it, who gave it and who stood by, and what is left after each line. */
    public function controlled(Request $request): JsonResponse
    {
        return response()->json($this->book($request->validate(['from' => 'nullable|date_format:Y-m-d'])['from'] ?? now()->subMonth()->format('Y-m-d')));
    }

    /** @return array<string, mixed> */
    private function book(string $from): array
    {
        $rows = [];
        foreach (Item::where('controlled', true)->orderBy('name')->get() as $item) {
            $left = (int) StockMove::where('item_id', $item->id)->where('day', '<', $from)->sum('qty');
            $lines = [];
            $moves = StockMove::with(['lot', 'member'])->where('item_id', $item->id)->where('day', '>=', $from)->orderBy('id')->get();
            $logs = WardLog::with(['admission.patient'])->whereIn('id', $moves->where('ref_type', 'ward_logs')->pluck('ref_id'))->get()->keyBy('id');
            $cuts = Operation::with(['admission.patient'])->whereIn('id', $moves->where('ref_type', 'operations')->pluck('ref_id'))->get()->keyBy('id');
            foreach ($moves as $m) {
                $left += $m->qty;
                $log = $m->ref_type === 'ward_logs' ? $logs->get($m->ref_id) : null;
                $a = $log?->admission ?? ($m->ref_type === 'operations' ? $cuts->get($m->ref_id)?->admission : null);
                $lines[] = ['at' => $m->created_at->toIso8601String(), 'kind' => $m->kind, 'qty' => $m->qty, 'lot' => $m->lot->lot, 'ends' => $m->lot->expires_on?->format('Y-m-d'), 'for' => $a === null ? $m->note : "{$a->patient->name}, $a->no", 'by' => $m->member?->name, 'witness' => $log?->data['witness'] ?? null, 'left' => $left];
            }
            $rows[] = ['id' => $item->id, 'name' => $item->name, 'unit' => $item->unit, 'left' => $left, 'lines' => $lines];
        }

        return ['from' => $from, 'items' => $rows];
    }

    /** Files for the shop that sells medicines, which is another product: what is on the shelf and what went out. */
    public function export(Request $request): Response
    {
        $from = $request->validate(['from' => 'nullable|date_format:Y-m-d'])['from'] ?? now()->startOfMonth()->format('Y-m-d');
        $drugs = Item::where('kind', 'drug')->orderBy('name')->get();
        $shelf = [['name', 'lot', 'expires_on', 'left', 'unit', 'cost']];
        foreach ($drugs as $item) {
            foreach (app(StockDesk::class)->lots($item) as $l) {
                $shelf[] = [$item->name, $l->lot, $l->expires_on?->format('Y-m-d') ?? '', $l->left, $item->unit, number_format(intdiv($l->cost, max(1, $l->bought)) / 100, 2, '.', '')];
            }
        }
        $out = [['day', 'name', 'lot', 'qty', 'kind']];
        foreach (StockMove::with(['item', 'lot'])->whereIn('item_id', $drugs->modelKeys())->where('day', '>=', $from)->where('qty', '<', 0)->orderBy('id')->get() as $m) {
            $out[] = [$m->day->format('Y-m-d'), $m->item->name, $m->lot->lot, -$m->qty, $m->kind];
        }
        $book = [['time', 'name', 'lot', 'qty', 'patient', 'given by', 'witness', 'left']];
        foreach ($this->book($from)['items'] as $i) {
            foreach ($i['lines'] as $x) {
                $book[] = [substr($x['at'], 0, 16), $i['name'], $x['lot'], $x['qty'], $x['for'] ?? '', $x['by'] ?? '', $x['witness'] ?? '', $x['left']];
            }
        }
        Trail::note(Tenant::org(), 'export', ['kind' => 'medicines']);

        return Sheet::answer(Sheet::write(['Shelf' => $shelf, 'Used' => $out, 'Controlled' => $book]), 'ward-medicines.xlsx');
    }

    /** A delivery from a pharmacy: name, lot, expires_on, qty, cost of the line in taka. All lines or none. */
    public function import(Request $request): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'supplier_id' => 'required|integer', 'file' => 'required|file|max:2048']);
        $rows = Sheet::read($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalName());
        $head = array_map(fn ($c) => strtolower(trim((string) $c)), array_shift($rows) ?? []);
        array_diff(['name', 'lot', 'qty', 'cost'], $head) === [] || throw new Refused('প্রথম সারিতে name, lot, expires_on, qty, cost লেখা থাকবে।', 'COLUMNS');
        $lines = [];
        foreach ($rows as $n => $row) {
            $r = array_combine($head, array_pad(array_slice(array_map(fn ($v) => trim((string) $v), $row), 0, count($head)), count($head), ''));
            if (implode('', $r) === '') {
                continue;
            }
            $line = Digits::bn((string) ($n + 2)).' নম্বর সারি: ';
            ctype_digit($qty = Digits::en($r['qty'])) && (int) $qty > 0 || throw new Refused($line.'qty পূর্ণ সংখ্যা হবে।', 'ROW');
            try {
                $cost = Money::parse($r['cost']);
            } catch (\InvalidArgumentException) {
                throw new Refused($line.'cost টাকায় লিখুন।', 'ROW');
            }
            filled($r['expires_on'] ?? '') && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $r['expires_on']) && throw new Refused($line.'expires_on এভাবে লিখুন: 2027-06-30।', 'ROW');
            $r['name'] !== '' && $r['lot'] !== '' || throw new Refused($line.'name ও lot লাগবে।', 'ROW');
            $lines[] = ['name' => $r['name'], 'lot' => $r['lot'], 'expires_on' => ($r['expires_on'] ?? '') ?: null, 'qty' => (int) $qty, 'cost' => $cost];
        }
        $lines === [] && throw new Refused('ফাইলে কোনো সারি নেই।', 'EMPTY');
        Supplier::findOrFail($data['supplier_id']);
        $have = Item::where('kind', 'drug')->get()->keyBy(fn ($i) => mb_strtolower($i->name));
        $new = 0;
        foreach ($lines as &$l) {
            $l['item_id'] = ($have[mb_strtolower($l['name'])] ??= tap(Item::create(['name' => $l['name'], 'kind' => 'drug', 'unit' => 'pcs']), function () use (&$new) {
                $new++;
            }))->id;
        }
        app(StockDesk::class)->buy(['uuid' => $data['uuid'], 'supplier_id' => $data['supplier_id'], 'day' => now()->format('Y-m-d'), 'lines' => $lines]);

        return response()->json(['lines' => count($lines), 'new' => $new], 201);
    }
}
