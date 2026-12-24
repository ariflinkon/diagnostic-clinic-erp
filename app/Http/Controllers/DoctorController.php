<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Models\Doctor;
use App\Models\Order;
use App\Models\Patient;
use App\Models\Report;
use App\Models\Result;
use App\Models\Serial;
use App\Models\Test;
use App\Models\Visit;
use App\Services\DoctorDesk;
use App\Services\Paper;
use App\Services\PatientDesk;
use App\Support\Path;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DoctorController extends Controller
{
    public function __construct(private readonly DoctorDesk $desk) {}

    // ------------------------------------------------------------------ the counter

    /** Doctors with their day, and the line of one of them. */
    public function board(Request $request): JsonResponse
    {
        $day = $request->validate(['day' => 'nullable|date_format:Y-m-d'])['day'] ?? now()->format('Y-m-d');
        $doctors = Doctor::with('member')->where('active', true)->get();
        $me = $doctors->firstWhere('member_id', Tenant::member()->id);
        $desk = Tenant::member()->may('bill.create') || Tenant::member()->isA('owner');
        $desk || $doctors = $doctors->where('id', $me?->id);
        $pick = $doctors->firstWhere('id', $request->integer('doctor')) ?? $me ?? $doctors->first();

        return response()->json(['day' => $day, 'pick' => $pick?->id, 'doctors' => $doctors->map(fn (Doctor $d) => ['id' => $d->id, 'name' => $d->member->name, 'speciality' => $d->speciality, 'fees' => ['new' => $d->fee_new, 'old' => $d->fee_old, 'report' => $d->fee_report, 'free' => 0], 'old_days' => $d->old_days,
            'late' => $d->late_on?->format('Y-m-d') === $day ? $d->late_minutes : 0, 'online' => $d->online] + $this->desk->day($d, $day))->values(), 'rows' => $pick === null ? [] : $this->desk->line($pick, $day)->map(fn (Serial $s) => $this->row($s))]);
    }

    private function row(Serial $s): array
    {
        return ['id' => $s->id, 'no' => $s->no, 'kind' => $s->kind, 'fee' => $s->fee, 'paid' => $s->bill_id === null ? ($s->fee === 0) : $s->bill->due() === 0, 'bill' => $s->bill?->only(['id', 'no']), 'state' => $s->state, 'priority' => $s->priority, 'via' => $s->via, 'patient' => $s->patient->brief(), 'expected' => $s->getAttribute('expected'), 'arrived_at' => $s->arrived_at?->toIso8601String()];
    }

    public function book(Request $request): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'doctor_id' => 'required|integer', 'patient_id' => 'nullable|integer', 'patient' => 'required_without:patient_id|array', 'day' => 'required|date_format:Y-m-d', 'kind' => 'nullable|in:new,old,report,free', 'over' => 'boolean',
            'patient.name' => 'required_with:patient|string|max:120', 'patient.phone' => 'nullable|string|max:20', 'patient.sex' => 'nullable|in:male,female,other', 'patient.age' => 'nullable|string|max:12', 'patient.new_for_sure' => 'boolean']);
        $patient = isset($data['patient_id']) ? Patient::whereNull('merged_into')->findOrFail($data['patient_id']) : app(PatientDesk::class)->create($data['patient']);

        return response()->json($this->row($this->desk->book(Doctor::findOrFail($data['doctor_id']), $patient, $data)->load(['patient', 'bill'])), 201);
    }

    public function step(Request $request, int $id): JsonResponse
    {
        $serial = Serial::findOrFail($id);
        $this->ownOrDesk($serial);
        $to = $request->validate(['to' => 'required|in:arrived,absent,cancelled,inside,done'])['to'];

        return response()->json($this->row($this->desk->step($serial, $to)->load(['patient', 'bill'])));
    }

    /** "The doctor comes 30 minutes later" or "does not come today". */
    public function late(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['minutes' => 'nullable|integer|min:0|max:600', 'away' => 'nullable|date_format:Y-m-d']);
        $doctor = Doctor::findOrFail($id);
        if (isset($data['away'])) {
            $doctor->update(['away' => array_values(array_unique([...array_filter($doctor->away ?? [], fn ($d) => $d >= now()->subMonth()->format('Y-m-d')), $data['away']]))]);
        } else {
            $doctor->update(['late_minutes' => $data['minutes'] ?? 0, 'late_on' => now()->format('Y-m-d')]);
        }
        Trail::note($doctor, isset($data['away']) ? 'away' : 'late', $data);
        // Whom to ring, because messages may be switched off.
        $rows = Serial::with('patient')->where('doctor_id', $id)->where('day', $data['away'] ?? now()->format('Y-m-d'))->where('state', 'taken')->orderBy('no')->get();

        return response()->json(['tell' => $rows->map(fn ($s) => ['no' => $s->no, 'name' => $s->patient->name, 'phone' => $s->patient->phone])]);
    }

    private function ownOrDesk(Serial $serial): void
    {
        $me = Tenant::member();
        $me->may('bill.create') || $serial->doctor->member_id === $me->id || throw new Refused('এই রোগী আপনার তালিকায় নেই।', 'NOT_YOURS', status: 403);
    }

    /** What the desk still has to do for the doctors: tests to bill, people to remind. */
    public function todo(): JsonResponse
    {
        $tests = Test::pluck('name', 'id');
        $due = Visit::with(['patient', 'doctor.member'])->whereNotNull('follow_up')->whereNull('follow_told_at')->whereBetween('follow_up', [now()->subDays(2)->format('Y-m-d'), now()->addDays(2)->format('Y-m-d')])->orderBy('follow_up')->limit(100)->get();

        return response()->json(['tests' => DoctorDesk::requests()->map(fn (Visit $v) => ['id' => $v->id, 'patient' => $v->patient->brief(), 'doctor' => $v->doctor->member->name, 'items' => collect($v->test_ids)->map(fn ($id) => ['id' => $id, 'name' => $tests[$id] ?? ''])->values(), 'at' => $v->updated_at->toIso8601String()]),
            'follow' => $due->map(fn (Visit $v) => ['id' => $v->id, 'name' => $v->patient->name, 'phone' => $v->patient->phone, 'doctor' => $v->doctor->member->name, 'on' => $v->follow_up->format('Y-m-d')])]);
    }

    public function told(int $id): JsonResponse
    {
        Visit::findOrFail($id)->update(['follow_told_at' => now()]);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ the doctor

    /** Names only: a doctor writes a test, the desk knows the price. */
    public function tests(): JsonResponse
    {
        return response()->json(['items' => Test::where('active', true)->where('secret', false)->orderBy('code')->get()->map(fn (Test $t) => ['type' => 'test', 'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'dept' => $t->dept, 'price' => null, 'tests' => [$t->id]])]);
    }

    private function me(): Doctor
    {
        return Doctor::where('member_id', Tenant::member()->id)->where('active', true)->first() ?? throw new Refused('আপনার নামে বসার সময় ও ফি বসানো নেই। মালিককে "সেটিংস → ডাক্তার" থেকে বসাতে বলুন।', 'NO_DOCTOR');
    }

    /** A doctor opens somebody who has a serial with them, or is in their care on the ward. */
    public function open(int $serial): JsonResponse
    {
        $serial = Serial::with(['patient', 'doctor'])->findOrFail($serial);
        $serial->doctor_id === $this->me()->id || throw new Refused('এই রোগী আপনার তালিকায় নেই।', 'NOT_YOURS', status: 403);
        $visit = $this->desk->visit($serial);
        Trail::seen($visit, $serial->patient_id, 'screen');

        return response()->json($this->sheet($visit->load(['patient', 'doctor.member', 'serial'])));
    }

    private function sheet(Visit $v): array
    {
        $old = Visit::with('doctor.member')->where('patient_id', $v->patient_id)->where('id', '!=', $v->id)->whereNotNull('finished_at')->latest('id')->limit(8)->get();
        $tests = Test::whereIn('id', collect($v->test_ids)->merge($old->flatMap->test_ids)->unique())->pluck('name', 'id');

        return ['id' => $v->id, 'serial' => ['id' => $v->serial_id, 'no' => $v->serial?->no, 'kind' => $v->serial?->kind, 'state' => $v->serial?->state], 'patient' => $v->patient->brief(), 'complaints' => $v->complaints, 'examination' => $v->examination, 'vitals' => (object) ($v->vitals ?? []), 'diagnosis' => $v->diagnosis, 'advice' => $v->advice,
            'medicines' => $v->medicines ?? [], 'test_ids' => $v->test_ids ?? [], 'follow_up' => $v->follow_up?->format('Y-m-d'), 'finished' => $v->finished_at !== null, 'billed' => $v->bill_id !== null, 'warnings' => DoctorDesk::warnings($v), 'names' => (object) $tests->all(),
            'before' => $old->map(fn (Visit $o) => ['id' => $o->id, 'at' => $o->finished_at->toIso8601String(), 'doctor' => $o->doctor->member->name, 'complaints' => $o->complaints, 'diagnosis' => $o->diagnosis, 'advice' => $o->advice, 'medicines' => $o->medicines ?? [], 'vitals' => (object) ($o->vitals ?? []), 'tests' => collect($o->test_ids)->map(fn ($id) => $tests[$id] ?? '')->filter()->values()]),
            'trends' => $this->trends($v->patient_id), 'reports' => $this->reports($v->patient_id), 'own' => $this->own($v->doctor)];
    }

    /** Results of approved reports only, one line for each measurement. */
    private function trends(int $patient): array
    {
        $rows = Result::with(['field.test'])->where('patient_id', $patient)->where('current', true)->whereHas('order', fn ($q) => $q->whereIn('state', ['approved', 'delivered'])->whereHas('test', fn ($q) => $q->where('secret', false)))->orderBy('sample_at')->limit(600)->get()->filter(fn ($r) => $r->field->kind === 'number');

        return $rows->groupBy(fn ($r) => $r->field_id.$r->unit)->map(fn ($g) => ['name' => $g[0]->field->name, 'test' => $g[0]->field->test->name, 'unit' => $g[0]->unit, 'low' => $g->last()->range['low'] ?? null, 'high' => $g->last()->range['high'] ?? null, 'flag' => $g->last()->flag,
            'points' => $g->map(fn ($r) => ['at' => $r->sample_at->format('Y-m-d'), 'value' => $r->value])->values()->take(-12)->values()])->sortBy(fn ($t) => [in_array($t['flag'], [null, 'N'], true) ? 1 : 0, $t['name']])->values()->take(60)->all();
    }

    private function reports(int $patient): array
    {
        return Order::with(['test', 'sample', 'bill'])->where('patient_id', $patient)->where('state', '!=', 'cancelled')->whereHas('test', fn ($q) => $q->where('secret', false))->latest('id')->limit(12)->get()->map(function (Order $o) {
            $r = in_array($o->state, ['approved', 'delivered'], true) ? Report::where('order_id', $o->id)->latest('version')->first() : null;

            return ['order' => $o->id, 'test' => $o->test->name, 'at' => $o->created_at->toIso8601String(), 'path' => Path::of($o), 'report' => $r?->id];
        })->all();
    }

    /** The report of a patient of this doctor, as it was approved. */
    public function report(int $id): Response
    {
        $r = Report::with('order.test')->whereIn('state', ['approved', 'signed', 'scanned', 'delivered'])->findOrFail($id);
        Serial::where('doctor_id', $this->me()->id)->where('patient_id', $r->patient_id)->exists() || throw new Refused('এই রোগী আপনার তালিকায় নেই।', 'NOT_YOURS', status: 403);
        abort_if($r->order->test->secret, 403);
        Trail::seen($r, $r->patient_id, 'screen');

        return response(app(Paper::class)->preview($r->snapshot))->withHeaders(['Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src 'self'; frame-ancestors 'self'", 'Cache-Control' => 'no-store']);
    }

    public function save(Request $request, int $id): JsonResponse
    {
        $visit = Visit::with('doctor')->findOrFail($id);
        $visit->doctor_id === $this->me()->id || throw new Refused('এই ব্যবস্থাপত্র আপনার নয়।', 'NOT_YOURS', status: 403);
        $data = $request->validate(['complaints' => 'nullable|string|max:3000', 'examination' => 'nullable|string|max:3000', 'diagnosis' => 'nullable|string|max:1000', 'advice' => 'nullable|string|max:3000', 'vitals' => 'array', 'vitals.*' => 'nullable|string|max:20', 'medicines' => 'array|max:30',
            'medicines.*.name' => 'nullable|string|max:120', 'medicines.*.generic' => 'nullable|string|max:120', 'medicines.*.dose' => 'nullable|string|max:120', 'medicines.*.when' => 'nullable|string|max:120', 'medicines.*.days' => 'nullable|string|max:30', 'medicines.*.note' => 'nullable|string|max:200', 'test_ids' => 'array|max:40', 'test_ids.*' => 'integer',
            'follow_up' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'allergies' => 'nullable|string|max:500', 'conditions' => 'nullable|string|max:500', 'finish' => 'boolean']);
        $done = $this->desk->save($visit, $data, $request->boolean('finish'));

        return response()->json($this->sheet($done['visit']->refresh()->load(['patient', 'doctor.member', 'serial'])));
    }

    public function prescription(int $id): Response
    {
        $visit = Visit::with(['patient', 'doctor.member', 'serial'])->findOrFail($id);
        $visit->doctor_id === $this->me()->id || abort(403);
        $visit->increment('printed');
        $own = $this->own($visit->doctor);
        $pad = $own['pad'];
        $pdf = app(Paper::class)->page('paper.prescription', ['v' => $visit, 'own' => $own, 'pad' => $pad, 'tests' => Test::whereIn('id', $visit->test_ids ?? [])->pluck('name'), 'org' => Tenant::org()], 'Rx', $pad['size'], false, $pad['mode'] === 'pad' ? ['margin_top' => $pad['top'], 'margin_bottom' => $pad['bottom'], 'margin_left' => $pad['left'], 'margin_right' => $pad['right']] : ['margin_top' => 10]);

        return response($pdf)->withHeaders(['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="rx-'.$visit->id.'.pdf"', 'Cache-Control' => 'no-store']);
    }

    /** What a doctor prepared: medicines they use, words for taking them, templates, and the pad. */
    private function own(Doctor $doctor): array
    {
        $own = $doctor->own ?? [];

        return ['medicines' => $own['medicines'] ?? [], 'templates' => $own['templates'] ?? [], 'pad' => ($own['pad'] ?? []) + ['mode' => 'plain', 'size' => 'A4', 'top' => 45, 'bottom' => 20, 'left' => 12, 'right' => 12, 'head' => '', 'chamber' => ''],
            'when' => ['১+০+১', '১+১+১', '০+০+১', '১+০+০', '১+১+১+১', 'প্রয়োজনে'], 'meal' => ['খাওয়ার পরে', 'খাওয়ার আগে', 'খালি পেটে', 'ভরা পেটে', 'ঘুমানোর আগে']];
    }

    public function saveOwn(Request $request): JsonResponse
    {
        $data = $request->validate(['medicines' => 'array|max:600', 'medicines.*.name' => 'required|string|max:120', 'medicines.*.generic' => 'nullable|string|max:120', 'medicines.*.dose' => 'nullable|string|max:120', 'medicines.*.when' => 'nullable|string|max:120', 'medicines.*.days' => 'nullable|string|max:30', 'medicines.*.note' => 'nullable|string|max:200',
            'templates' => 'array|max:100', 'templates.*.name' => 'required|string|max:80', 'templates.*.medicines' => 'array|max:30', 'templates.*.advice' => 'nullable|string|max:3000', 'templates.*.test_ids' => 'array|max:40',
            'pad' => 'array', 'pad.mode' => 'in:plain,pad', 'pad.size' => 'in:A4,A5', 'pad.top' => 'numeric|min:0|max:120', 'pad.bottom' => 'numeric|min:0|max:80', 'pad.left' => 'numeric|min:0|max:50', 'pad.right' => 'numeric|min:0|max:50', 'pad.head' => 'nullable|string|max:400', 'pad.chamber' => 'nullable|string|max:400']);
        $me = $this->me();
        $me->update(['own' => $data + ($me->own ?? [])]);

        return response()->json($this->own($me));
    }

    /** Where the doctor starts: hours and a word on today. */
    public function mine(): JsonResponse
    {
        $me = $this->me();

        return response()->json(['id' => $me->id, 'own' => $this->own($me), 'today' => $this->desk->day($me, CarbonImmutable::now()->format('Y-m-d'))]);
    }
}
