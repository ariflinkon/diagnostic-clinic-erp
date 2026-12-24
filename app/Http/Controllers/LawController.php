<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Licence;
use App\Models\Patient;
use App\Models\Report;
use App\Models\Result;
use App\Models\View;
use App\Models\Visit;
use App\Models\Wish;
use App\Services\Exports;
use App\Services\LawDesk;
use App\Services\Paper;
use App\Services\PriceList;
use App\Support\Files;
use App\Support\Sheet;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ZipArchive;

class LawController extends Controller
{
    public function __construct(private readonly LawDesk $desk) {}

    private function file(string $bytes, string $name, string $type = 'application/pdf'): Response
    {
        return response($bytes)->withHeaders(['Content-Type' => $type, 'Content-Disposition' => ($type === 'application/pdf' ? 'inline' : 'attachment').'; filename="'.$name.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function index(): JsonResponse
    {
        return response()->json(['ending' => LawDesk::ending(), 'place' => LawDesk::place(), 'diseases' => LawDesk::diseases(), 'wishes' => Wish::where('state', 'open')->count(), 'licences' => Licence::count()]);
    }

    public function licencePaper(Request $request, int $id): JsonResponse
    {
        $l = Licence::findOrFail($id);
        $old = $l->file_path;
        $l->update(['file_path' => Files::keep($request->file('file'), 'licences')]);
        Files::drop($old);

        return response()->json(['ok' => true]);
    }

    public function showLicence(int $id): Response
    {
        $l = Licence::whereNotNull('file_path')->findOrFail($id);

        return response(Files::read($l->file_path))->withHeaders(['Content-Type' => Files::type($l->file_path), 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'"]);
    }

    public function inspection(): Response
    {
        Trail::note(Tenant::org(), 'inspection_file');

        return $this->file($this->desk->inspection(), 'inspection-'.now()->format('Y-m-d').'.pdf');
    }

    public function fees(Request $request): Response
    {
        $branch = $request->integer('branch') ?: Branch::orderBy('id')->value('id');

        return $this->file(app(Paper::class)->page('paper.fees', ['groups' => PriceList::board($branch), 'day' => now()], 'পরীক্ষার ফি'), 'fees.pdf');
    }

    // ------------------------------------------------------------------ diseases

    public function found(Request $request): JsonResponse
    {
        $day = $request->validate(['day' => 'nullable|date_format:Y-m-d'])['day'] ?? now()->format('Y-m-d');

        return response()->json(['day' => $day, 'rows' => $this->desk->found($day), 'chosen' => LawDesk::diseases()]);
    }

    public function sent(Request $request): JsonResponse
    {
        $d = $request->validate(['day' => 'required|date_format:Y-m-d|before_or_equal:today', 'disease' => 'required|string|max:60', 'cases' => 'required|integer|min:0|max:9999']);
        $this->desk->sent($d['day'], $d['disease'], $d['cases']);

        return $this->found($request);
    }

    public function foundSheet(Request $request): Response
    {
        $day = $request->validate(['day' => 'required|date_format:Y-m-d'])['day'];
        $rows = [['Date', 'Centre', 'Disease', 'Bill', 'Name', 'Age', 'Sex', 'Phone', 'Address', 'Test', 'Result']];
        foreach ($this->desk->found($day) as $d) {
            foreach ($d['cases'] as $c) {
                $rows[] = [$day, Tenant::org()->name, $d['disease'], $c['bill'], $c['name'], $c['age'], $c['sex'], $c['phone'], $c['address'], $c['test'], $c['value']];
            }
        }
        Trail::note(Tenant::org(), 'disease_list', ['day' => $day]);

        return $this->file(Sheet::write(['Daily list' => $rows]), "diseases-$day.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    // ------------------------------------------------------------------ the patient's own rights

    public function wishes(): JsonResponse
    {
        return response()->json(Wish::with(['patient', 'member'])->orderByRaw("state = 'open' desc")->latest('id')->limit(200)->get()->map(fn (Wish $w) => ['id' => $w->id, 'patient' => $w->patient->brief(), 'kind' => $w->kind, 'what' => $w->what, 'state' => $w->state, 'answer' => $w->answer, 'by' => $w->member->name, 'at' => $w->created_at->toIso8601String(), 'answered_at' => $w->answered_at?->toIso8601String()]));
    }

    public function wish(Request $request): JsonResponse
    {
        $d = $request->validate(['patient_id' => 'required|integer', 'kind' => 'required|in:copy,correct,erase', 'what' => 'required|string|max:1000']);
        Patient::findOrFail($d['patient_id']);
        Wish::create($d + ['member_id' => Tenant::member()->id]);

        return $this->wishes();
    }

    public function answer(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['state' => 'required|in:done,refused', 'answer' => 'nullable|string|max:1000', 'erase' => 'boolean']);
        $wish = Wish::with('patient')->findOrFail($id);
        $kept = ($d['erase'] ?? false) && $wish->kind === 'erase' && $wish->state === 'open' ? $this->desk->erase($wish->patient) : [];
        $answer = trim(($d['answer'] ?? '').($kept === [] ? '' : "\nযা রাখা হলো: ".implode('; ', $kept)));
        $answer !== '' || throw new Refused('রোগীকে কী জানালেন লিখুন।', 'ANSWER');
        $this->desk->answer($wish, $d['state'], $answer);

        return $this->wishes();
    }

    /** All that is kept about one patient, for that patient. */
    public function patientFile(int $id): Response
    {
        $p = Patient::findOrFail($id);
        Trail::seen($p, $p->id, 'export', 'রোগীর অনুরোধ');
        $bills = Bill::with('lines')->where('patient_id', $id)->orderBy('id')->get();
        $sheet = Sheet::write([
            'You' => [['What', 'Value'], ...collect($p->brief())->except('id')->map(fn ($v, $k) => [$k, $v])->values()->all(), ['address', $p->address], ['consent', $p->consent_at?->format('Y-m-d H:i')]],
            'Bills' => [['Bill', 'Day', 'Item', 'Price', 'Discount'], ...$bills->flatMap(fn ($b) => $b->lines->map(fn ($l) => [$b->no, $b->day->format('Y-m-d'), $l->name, $l->price / 100, $l->discount / 100]))->all()],
            'Results' => [['Day', 'Test', 'Value', 'Unit'], ...Result::with(['field', 'order'])->where('patient_id', $id)->where('current', true)->whereHas('order', fn ($q) => $q->whereIn('state', ['approved', 'delivered']))->orderBy('id')->get()->map(fn ($r) => [$r->sample_at?->format('Y-m-d'), $r->field->name, $r->value, $r->unit])->all()],
            'Prescriptions' => [['Day', 'Diagnosis', 'Medicines', 'Advice'], ...Visit::where('patient_id', $id)->whereNotNull('finished_at')->get()->map(fn ($v) => [$v->finished_at->format('Y-m-d'), $v->diagnosis, implode("\n", array_map(fn ($m) => implode(' ', array_filter($m)), $v->medicines ?? [])), $v->advice])->all()],
            'Who looked' => [['Time', 'Who', 'How'], ...View::with('member')->where('patient_id', $id)->orderBy('id')->get()->map(fn ($v) => [$v->created_at->format('Y-m-d H:i'), $v->member?->name ?? 'link', $v->way])->all()],
        ]);

        return $this->file($sheet, "patient-$p->code.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    // ------------------------------------------------------------------ who looked at what

    public function views(Request $request): JsonResponse
    {
        $d = $request->validate(['known' => 'boolean', 'member' => 'nullable|integer', 'patient' => 'nullable|integer', 'before' => 'nullable|integer']);
        $rows = View::with(['member', 'patient'])->when($d['known'] ?? false, fn ($q) => $q->whereNotNull('member_id')->whereHas('patient', fn ($q) => $q->where('is_known', true)))->when($d['member'] ?? null, fn ($q, $m) => $q->where('member_id', $m))->when($d['patient'] ?? null, fn ($q, $p) => $q->where('patient_id', $p))->when($d['before'] ?? null, fn ($q, $b) => $q->where('id', '<', $b))->latest('id')->limit(100)->get();

        return response()->json(['known' => Patient::where('is_known', true)->count(), 'rows' => $rows->map(fn (View $v) => ['id' => $v->id, 'at' => $v->created_at->toIso8601String(), 'by' => $v->member?->name, 'patient' => $v->patient->name, 'code' => $v->patient->code, 'patient_id' => $v->patient_id, 'known' => $v->patient->is_known, 'way' => $v->way, 'reason' => $v->reason])]);
    }

    public function known(Request $request, int $id): JsonResponse
    {
        $p = Patient::findOrFail($id);
        $p->update(['is_known' => $request->validate(['known' => 'required|boolean'])['known']]);
        Trail::note($p, 'known');

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ everything to take away

    public function export(Request $request, string $kind): Response
    {
        isset(Exports::KINDS[$kind]) || abort(404);
        $d = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'page' => 'nullable|integer|min:1']);
        [$from, $to] = [$d['from'] ?? '2000-01-01', $d['to'] ?? now()->format('Y-m-d')];
        set_time_limit(300);
        if ($kind === 'reports') {
            return $this->reports($from, $to, $d['page'] ?? 1);
        }

        return $this->file(app(Exports::class)->make($kind, $from, $to), "$kind-$from-$to.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** Fifty reports in one file, so it also works where a page may run for a short time only. */
    private function reports(string $from, string $to, int $page): Response
    {
        $list = Report::with(['order.test', 'order.patient'])->whereIn('state', ['approved', 'signed', 'scanned', 'delivered'])->whereBetween('approved_at', [$from.' 00:00:00', $to.' 23:59:59'])->when(! Tenant::member()->sees_secret, fn ($q) => $q->whereHas('order.test', fn ($q) => $q->where('secret', false)))->orderBy('id')->forPage($page, 50)->get();
        $list->isEmpty() && throw new Refused('এই তারিখে আর কোনো রিপোর্ট নেই।', 'EMPTY', status: 404);
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($list as $r) {
            $zip->addFromString("report-$r->no-v$r->version.pdf", app(Paper::class)->reports(collect([$r]), true));
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);
        Trail::note(Tenant::org(), 'exported', ['kind' => 'reports', 'from' => $from, 'to' => $to]);

        return $this->file($bytes, "reports-$from-$page.zip", 'application/zip');
    }
}
