<?php

namespace App\Http\Controllers;

use App\Domain\Digits;
use App\Exceptions\Refused;
use App\Models\Control;
use App\Models\ControlRun;
use App\Models\Critical;
use App\Models\Machine;
use App\Models\MachineResult;
use App\Models\Order;
use App\Models\OutsideLab;
use App\Models\Result;
use App\Models\Sample;
use App\Services\CriticalDesk;
use App\Services\LabDesk;
use App\Services\MachineDesk;
use App\Services\QcDesk;
use App\Services\ReportDesk;
use App\Services\SampleDesk;
use App\Support\Path;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LabController extends Controller
{
    public function __construct(private readonly SampleDesk $samples, private readonly LabDesk $lab) {}

    // ------------------------------------------------------------------ samples

    /** Every sample that is on its way, the late ones first. */
    public function samples(Request $request): JsonResponse
    {
        $me = Tenant::member();
        $rows = Sample::with(['patient', 'bill', 'orders.test', 'taker'])->whereIn('state', ['waiting', 'taken', 'sent', 'received', 'testing'])->where('created_at', '>=', now()->subDays(14))
            ->when($request->query('state'), fn ($q, $s) => $q->whereIn('state', explode(',', $s)))->orderBy('id')->limit(400)->get()
            ->filter(fn (Sample $s) => $s->orders->contains(fn ($o) => ! in_array($o->state, ['cancelled', 'approved', 'delivered'], true)) && (! $me->isA('technologist') || $me->sees($s->dept)));

        return response()->json($rows->map(fn (Sample $s) => $this->sample($s))->sortBy(fn ($s) => [$s['late'] ? 0 : 1, $s['urgent'] ? 0 : 1, $s['promised_at'] ?? 'z'])->values());
    }

    public function sample(Sample $s): array
    {
        $orders = $s->orders->where('state', '!=', 'cancelled');
        $promised = $orders->min('promised_at');

        return ['id' => $s->id, 'barcode' => $s->barcode, 'state' => $s->state, 'tube' => $s->tube, 'specimen' => $s->specimen, 'dept' => $s->dept, 'bill' => $s->bill->no, 'bill_id' => $s->bill_id, 'practice' => $s->bill->practice, 'patient' => $s->patient->brief(), 'tests' => $orders->map(fn ($o) => $this->testCode($o->test))->values(),
            'orders' => $orders->pluck('id')->values(), 'prep' => $orders->map(fn ($o) => $o->test->prep)->filter()->unique()->values(), 'urgent' => $orders->contains('urgent', true), 'promised_at' => $promised?->toIso8601String(), 'late' => $promised !== null && $promised->isPast(), 'again' => $s->replaces_id !== null,
            'taken_at' => $s->taken_at?->toIso8601String(), 'received_at' => $s->received_at?->toIso8601String(), 'created_at' => $s->created_at->toIso8601String(), 'taker' => $s->taker?->name, 'rack' => $s->rack, 'slot' => $s->rack_slot, 'shelf' => $s->shelf];
    }

    public function scan(string $barcode): JsonResponse
    {
        $sample = $this->samples->find($barcode)->load(['patient', 'bill', 'orders.test', 'taker']);

        return response()->json($this->sample($sample) + ['story' => Path::story('samples', $sample->id)]);
    }

    public function step(Request $request, string $barcode, string $step): JsonResponse
    {
        $may = ['take' => 'sample.take', 'send' => 'sample.take', 'receive' => 'sample.receive', 'reject' => 'sample.receive', 'store' => 'sample.receive', 'discard' => 'sample.receive'];
        Tenant::member()->may($may[$step] ?? abort(404)) || throw new Refused('এই কাজের অনুমতি আপনার নেই।', 'FORBIDDEN', status: 403);
        $sample = $this->samples->find($barcode);
        $sample = match ($step) {
            'take' => $this->samples->take($sample, $request->boolean('identity'), $request->validate(['at' => 'nullable|date'])['at'] ?? null),
            'send' => $this->samples->send($sample),
            'receive' => $this->samples->receive($sample),
            'reject' => $this->samples->reject($sample, (string) $request->input('reason'), $request->input('note')),
            'store' => $this->samples->store($sample, (string) $request->validate(['shelf' => 'required|string|max:60'])['shelf'], $request->integer('days') ?: null),
            'discard' => $this->samples->discard($sample),
        };

        return response()->json($this->sample($sample->load(['patient', 'bill', 'orders.test', 'taker'])));
    }

    public function stored(): JsonResponse
    {
        return response()->json(Sample::with(['patient', 'bill', 'orders.test', 'taker'])->where('state', 'stored')->orderBy('keep_until')->limit(300)->get()->map(fn ($s) => $this->sample($s) + ['keep_until' => $s->keep_until?->format('Y-m-d')]));
    }

    public function outsideLabs(): JsonResponse
    {
        return response()->json(OutsideLab::where('active', true)->orderBy('name')->get());
    }

    public function sendOutside(Request $request, int $id): JsonResponse
    {
        $this->samples->sendOutside(Order::findOrFail($id), OutsideLab::findOrFail($request->integer('lab')));

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ results

    /** The rack of a department: a tube in its place, and empty places for tubes that did not arrive. */
    public function rack(Request $request): JsonResponse
    {
        $me = Tenant::member();
        $orders = Order::with(['test', 'sample', 'patient', 'bill'])->whereIn('state', ['billed', 'received', 'outside', 'entered', 'repeat', 'verified'])->whereNotNull('sample_id')->where('created_at', '>=', now()->subDays(14))
            ->whereHas('test', fn ($q) => $q->when($request->query('dept'), fn ($q, $d) => $q->where('dept', $d)))->orderBy('id')->limit(500)->get()->filter(fn (Order $o) => $me->sees($o->test->dept));

        return response()->json($orders->groupBy('sample_id')->map(function ($group) {
            $s = $group->first()->sample;

            return ['sample' => $s->id, 'barcode' => $s->barcode, 'tube' => $s->tube, 'specimen' => $s->specimen, 'dept' => $s->dept, 'here' => $s->received_at !== null, 'taken' => $s->taken_at !== null, 'slot' => $s->rack_slot, 'bill' => $group->first()->bill->no, 'practice' => $group->first()->bill->practice, 'patient' => $group->first()->patient->name, 'age' => $group->first()->patient->age($s->taken_at),
                'sex' => $group->first()->patient->sex, 'urgent' => $group->contains('urgent', true), 'late' => $group->contains(fn ($o) => $o->promised_at?->isPast()), 'promised_at' => $group->min('promised_at')?->toIso8601String(),
                'orders' => $group->map(fn (Order $o) => ['id' => $o->id, 'code' => $this->testCode($o->test), 'name' => $this->testName($o->test), 'state' => $o->state])->values()];
        })->sortBy(fn ($r) => [$r['urgent'] ? 0 : 1, $r['late'] ? 0 : 1, $r['here'] ? 0 : 1, $r['slot'] ?? 9999])->values());
    }

    public function order(int $id): JsonResponse
    {
        $order = Order::with(['test.fields', 'sample', 'patient', 'bill'])->findOrFail($id);
        $this->mayRead($order);
        $results = $order->results()->where('current', true)->with('machine')->get()->keyBy('field_id');
        Trail::seen($order, $order->patient_id, 'screen');

        return response()->json(['id' => $order->id, 'state' => $order->state, 'test' => $order->test->only(['id', 'code', 'name', 'dept', 'method', 'double_entry', 'kind']), 'run' => $order->run, 'comment' => $order->comment, 'urgent' => $order->urgent,
            'patient' => $order->patient->brief(), 'bill' => $order->bill->no, 'practice' => $order->bill->practice, 'pregnant' => $order->bill->pregnant, 'sample' => $order->sample?->only(['barcode', 'tube', 'state', 'taken_at', 'received_at']),
            'fields' => $order->test->fields->sortBy('sort')->values()->map(fn ($f) => ['id' => $f->id, 'code' => $f->code, 'name' => $f->name, 'unit' => $f->unit, 'kind' => $f->kind, 'choices' => $f->choices, 'decimals' => $f->decimals, 'formula' => $f->formula, 'heading' => $f->heading,
                'result' => ($r = $results[$f->id] ?? null) ? ['id' => $r->id, 'value' => $r->value, 'flag' => $r->flag, 'range' => $r->range, 'source' => $r->source, 'machine' => $r->machine?->name, 'note' => $r->note, 'delta' => $r->delta, 'delta_open' => $r->delta_open] : null,
                'before' => $order->sample === null ? [] : $this->lab->history($f, $order, 5)->map(fn (Result $b) => ['value' => $b->value, 'at' => $b->sample_at->format('Y-m-d'), 'flag' => $b->flag, 'same_method' => $b->method === $order->test->method && $b->unit === $f->unit])]),
            'runs' => $order->run > 1 ? $order->results()->where('current', false)->with('field')->orderBy('id')->get()->map(fn (Result $r) => ['run' => $r->run, 'field' => $r->field->name, 'value' => $r->value]) : [],
            'path' => Path::of($order), 'problems' => in_array($order->state, ['entered', 'verified'], true) ? app(ReportDesk::class)->problems($order) : []]);
    }

    /** Own department for a technologist, and special tests only for who may. */
    private function mayRead(Order $order): void
    {
        $me = Tenant::member();
        if ($order->test->secret && ! $this->seesSecret()) {
            throw new Refused('এই বিশেষ পরীক্ষা দেখার দায়িত্ব আপনাকে দেওয়া হয়নি।', 'SECRET', status: 403);
        }
        if (! $me->isA('signer') && ! $me->isA('owner') && ! $me->sees($order->test->dept)) {
            throw new Refused('এটি আপনার বিভাগের পরীক্ষা নয়।', 'DEPARTMENT', status: 403);
        }
    }

    public function enter(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['values' => 'required|array', 'values.*' => 'nullable|string|max:2000', 'comment' => 'nullable|string|max:2000', 'source' => 'in:hand,outside', 'machine_id' => 'nullable|integer']);
        $order = Order::with('test')->findOrFail($id);
        $this->mayRead($order);
        isset($data['machine_id']) && Machine::findOrFail($data['machine_id']);
        $this->lab->enter($order, array_map(fn ($v) => (string) $v, $data['values']), collect($data)->only(['comment', 'source', 'machine_id'])->filter(fn ($v) => $v !== null)->all());

        return $this->order($id);
    }

    public function verify(int $id): JsonResponse
    {
        $order = Order::with('test')->findOrFail($id);
        $this->mayRead($order);
        $this->lab->verify($order);

        return $this->order($id);
    }

    public function repeat(Request $request, int $id): JsonResponse
    {
        $order = Order::with('test')->findOrFail($id);
        $this->mayRead($order);
        $this->lab->repeat($order, $request->validate(['reason' => 'required|string|min:3|max:300'])['reason']);

        return $this->order($id);
    }

    public function acceptDelta(Request $request, int $id): JsonResponse
    {
        $result = Result::with('order.test')->findOrFail($id);
        $this->mayRead($result->order);
        $this->lab->acceptDelta($result, $request->validate(['note' => 'required|string|min:5|max:300'])['note']);

        return $this->order($result->order_id);
    }

    // ------------------------------------------------------------------ dangerous results

    public function criticals(): JsonResponse
    {
        return response()->json(Critical::with(['order.test', 'order.bill', 'result.field', 'patient', 'calls.member'])->where(fn ($q) => $q->where('state', '!=', 'told')->orWhere('told_at', '>=', now()->subDay()))->orderBy('found_at')->limit(100)->get()
            ->map(fn (Critical $c) => ['id' => $c->id, 'state' => $c->state, 'found_at' => $c->found_at->toIso8601String(), 'told_at' => $c->told_at?->toIso8601String(), 'late' => $c->escalated_at !== null, 'patient' => $c->patient->brief(), 'bill' => $c->order->bill->no, 'order' => $c->order_id, 'test' => $this->testName($c->order->test),
                'field' => $c->result->field->name, 'value' => $c->result->value, 'unit' => $c->result->unit, 'flag' => $c->result->flag, 'calls' => $c->calls->map(fn ($x) => ['to' => $x->told_to, 'phone' => $x->phone, 'reached' => $x->reached, 'read_back' => $x->read_back, 'by' => $x->member->name, 'at' => $x->created_at->toIso8601String()])]));
    }

    public function call(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['to' => 'required|string|max:120', 'phone' => 'nullable|string|max:20', 'reached' => 'required|boolean', 'read_back' => 'required|boolean']);

        return response()->json(['state' => app(CriticalDesk::class)->call(Critical::findOrFail($id), $data['to'], $data['phone'] ?? null, $data['reached'], $data['read_back'])->state]);
    }

    // ------------------------------------------------------------------ machines and controls

    public function machines(): JsonResponse
    {
        return response()->json(Machine::where('active', true)->orderBy('name')->get()->map(fn (Machine $m) => $m->only(['id', 'name', 'model', 'serial', 'dept', 'map']) + ['calibrate_by' => $m->calibrate_by?->format('Y-m-d'), 'calibrated_on' => $m->calibrated_on?->format('Y-m-d'), 'overdue' => $m->calibrate_by !== null && $m->calibrate_by->endOfDay()->isPast(),
            'down_since' => $m->down_since?->toIso8601String(), 'connected' => $m->connector_hash !== null, 'last_seen_at' => $m->last_seen_at?->toIso8601String()]));
    }

    public function machineResults(): JsonResponse
    {
        return response()->json(MachineResult::with(['machine', 'sample.patient'])->whereIn('state', ['waiting', 'unknown'])->orderBy('id')->limit(200)->get()->map(fn (MachineResult $r) => ['id' => $r->id, 'state' => $r->state, 'machine' => $r->machine->name, 'sample_no' => $r->sample_no, 'patient' => $r->sample?->patient->name,
            'results' => $r->results, 'at' => $r->created_at->toIso8601String()]));
    }

    public function handle(Request $request, int $id, string $what): JsonResponse
    {
        $row = MachineResult::findOrFail($id);
        $what === 'accept' ? app(MachineDesk::class)->accept($row, $request->input('checked')) : app(MachineDesk::class)->dismiss($row);

        return response()->json(['ok' => true]);
    }

    /** Text of a machine that this browser read from a serial port, or a file. */
    public function message(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['raw' => 'required|string|max:400000']);
        $raw = base64_decode($data['raw'], true) ?: throw new Refused('বার্তাটি পড়া গেল না।', 'RAW');
        $taken = app(MachineDesk::class)->take(Machine::findOrFail($id), $raw);

        return response()->json(['new' => $taken['new'], 'error' => $taken['message']->error]);
    }

    public function controls(int $machine): JsonResponse
    {
        $qc = app(QcDesk::class);

        return response()->json(Control::with('field')->where('machine_id', $machine)->where('active', true)->get()->groupBy('field_id')->map(fn ($controls, $field) => ['field_id' => $field, 'name' => $controls->first()->field->name, 'unit' => $controls->first()->field->unit, 'blocked' => QcDesk::blocked($machine, $field),
            'controls' => $controls->map(fn (Control $c) => $c->only(['id', 'level', 'lot', 'mean', 'sd', 'source']) + ['expires_on' => $c->expires_on?->format('Y-m-d')])->values(),
            'runs' => $qc->history($machine, $field)->load('member')->reverse()->values()->map(fn (ControlRun $r) => ['id' => $r->id, 'values' => $r->values, 'verdict' => $r->verdict, 'rule' => $r->rule, 'at' => $r->run_at->toIso8601String(), 'by' => $r->member->name, 'fix_note' => $r->fix_note])])->values());
    }

    public function runControl(Request $request, int $machine): JsonResponse
    {
        $data = $request->validate(['field_id' => 'required|integer', 'values' => 'required|array|min:1', 'values.*' => 'required|string|max:20']);

        return response()->json(app(QcDesk::class)->run(Machine::findOrFail($machine), $data['field_id'], array_map(Digits::en(...), $data['values']))->only(['id', 'verdict', 'rule']));
    }

    public function fixControl(Request $request, int $run): JsonResponse
    {
        app(QcDesk::class)->fix(ControlRun::findOrFail($run), $request->validate(['note' => 'required|string|min:5|max:1000'])['note']);

        return response()->json(['ok' => true]);
    }
}
