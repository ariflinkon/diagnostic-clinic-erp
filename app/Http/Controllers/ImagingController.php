<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Models\Earning;
use App\Models\Member;
use App\Models\Order;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Study;
use App\Services\ImagingDesk;
use App\Services\ReportDesk;
use App\Support\Files;
use App\Support\Path;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class ImagingController extends Controller
{
    public function __construct(private readonly ImagingDesk $desk) {}

    /** Today's list of the rooms, and what was not written yet. Somebody who reads from far away sees only their own cases. */
    public function index(Request $request): JsonResponse
    {
        $all = Tenant::member()->may('imaging.view');
        $rows = Study::with(['order.test', 'order.patient', 'order.bill', 'reader'])->when(! $all, fn ($q) => $q->where('reader_id', Tenant::member()->id))
            ->whereHas('order', fn ($q) => $q->whereIn('state', ['billed', 'received', 'entered', 'repeat', 'verified'])->when($request->query('dept'), fn ($q, $d) => $q->whereHas('test', fn ($q) => $q->where('dept', $d))))->orderBy('id')->limit(300)->get();

        return response()->json(['licence' => $rows->contains(fn ($s) => in_array($s->order->test->dept, ImagingDesk::RADIATION, true)) ? ImagingDesk::licence() : null, 'rows' => $rows->map(fn (Study $s) => [
            'id' => $s->id, 'order' => $s->order_id, 'state' => $s->order->state, 'dept' => $s->order->test->dept, 'test' => $s->order->test->name, 'code' => $s->order->test->code, 'bill' => $s->order->bill->no, 'patient' => $all ? $s->order->patient->brief() : ['phone' => null] + $s->order->patient->brief(), 'prep' => $s->order->test->prep,
            'urgent' => $s->order->urgent, 'promised_at' => $s->order->promised_at?->toIso8601String(), 'late' => $s->order->promised_at?->isPast() ?? false, 'scheduled_at' => $s->scheduled_at?->toIso8601String(), 'taken_at' => $s->taken_at?->toIso8601String(), 'reader' => $s->reader?->name, 'reader_id' => $s->reader_id, 'ask' => ImagingDesk::mustAsk($s->order),
        ])->sortBy(fn ($s) => [$s['urgent'] ? 0 : 1, $s['scheduled_at'] ?? $s['promised_at'] ?? 'z'])->values(),
            'readers' => $all ? Member::where('active', true)->where('qualified', true)->orderBy('name')->get()->filter(fn ($m) => $m->may('report.approve') && $m->may('imaging.write'))->map->only(['id', 'name', 'title'])->values() : []]);
    }

    private function mine(int $id): Study
    {
        $study = Study::with(['order.test', 'order.patient', 'order.bill', 'order.sample'])->findOrFail($id);
        $me = Tenant::member();
        $me->may('imaging.view') || ($me->may('imaging.own') && $study->reader_id === $me->id) || throw new Refused('এই কেস আপনাকে দেওয়া হয়নি।', 'NOT_YOURS', status: 403);

        return $study;
    }

    public function show(int $id): JsonResponse
    {
        $s = $this->mine($id);
        $o = $s->order;
        Trail::seen($o, $o->patient_id, 'screen');
        $report = Report::where('order_id', $o->id)->latest('version')->first();
        $me = Tenant::member()->id;
        $before = Order::with('test')->where('patient_id', $o->patient_id)->where('id', '!=', $o->id)->whereIn('state', ['approved', 'delivered'])->whereHas('test', fn ($q) => $q->where('kind', 'imaging'))->latest('id')->limit(5)->get();

        return response()->json(['id' => $s->id, 'order' => $o->id, 'state' => $o->state, 'test' => $o->test->name, 'code' => $o->test->code, 'dept' => $o->test->dept, 'patient' => $o->patient->brief(), 'bill' => $o->bill->no, 'pregnant' => $o->bill->pregnant, 'path' => Path::of($o), 'taken_at' => $s->taken_at?->toIso8601String(), 'films' => $s->films ?? [], 'dose' => $s->dose,
            'sections' => $s->sections, 'headings' => ImagingDesk::headings($o), 'measures' => (object) ($s->measures ?? []), 'template_id' => $s->template_id, 'seen_all' => $s->seen_all, 'pregnancy' => $s->pregnancy, 'comment' => $o->comment, 'pictures' => array_keys($s->pictures ?? []), 'pacs_id' => $s->pacs_id, 'pacs' => $this->pacs($s),
            'problems' => in_array($o->state, ['approved', 'delivered'], true) ? [] : app(ReportDesk::class)->problems($o), 'report' => $report?->only(['id', 'no', 'version', 'state']), 'ask' => ImagingDesk::mustAsk($o),
            'templates' => ReportTemplate::where('active', true)->where('dept', $o->test->dept)->where(fn ($q) => $q->whereNull('test_id')->orWhere('test_id', $o->test_id))->where(fn ($q) => $q->whereNull('member_id')->orWhere('member_id', $me))->orderBy('name')->get(['id', 'name', 'sections', 'phrases', 'is_normal']),
            'before' => $before->map(fn ($b) => ['test' => $b->test->name, 'at' => $b->approved_at->toIso8601String(), 'sections' => ImagingDesk::sections(Study::where('order_id', $b->id)->first())])]);
    }

    /** The viewer of the picture server of the organisation. Full pictures are never kept here. */
    private function pacs(Study $s): ?string
    {
        $url = Tenant::org()->setting('pacs');

        return blank($url) || blank($s->pacs_id) ? null : str_replace('{id}', rawurlencode($s->pacs_id), $url);
    }

    public function schedule(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['at' => 'nullable|date', 'reader' => 'nullable|integer']);
        $this->desk->schedule($this->mine($id), $data['at'] ?? null, $data['reader'] ?? null);

        return response()->json(['ok' => true]);
    }

    public function take(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['films' => 'array|max:6', 'films.*.size' => 'required|string|max:20', 'films.*.count' => 'required|integer|min:1|max:50', 'films.*.spoiled' => 'nullable|integer|min:0|max:50', 'dose' => 'nullable|string|max:60', 'pregnancy_asked' => 'boolean', 'pregnant' => 'nullable|boolean', 'sure' => 'boolean']);
        $this->desk->take($this->mine($id), $data);

        return $this->show($id);
    }

    public static function written(Request $request): array
    {
        return Validator::validate($request->post(), ['sections' => 'required|array|max:30', 'sections.*.title' => 'nullable|string|max:120', 'sections.*.text' => 'nullable|string|max:5000', 'measures' => 'array|max:40', 'measures.*' => 'nullable|string|max:30', 'template_id' => 'nullable|integer', 'seen_all' => 'boolean', 'comment' => 'nullable|string|max:3000', 'pacs_id' => 'nullable|string|max:120',
            'pregnancy' => 'nullable|array', 'pregnancy.basis' => 'required_with:pregnancy|in:lmp,scan', 'pregnancy.lmp' => 'nullable|date|before_or_equal:today', 'pregnancy.scan_on' => 'nullable|date|before_or_equal:today', 'pregnancy.weeks' => 'nullable|integer', 'pregnancy.days' => 'nullable|integer|min:0|max:6']);
    }

    public function write(Request $request, int $id): JsonResponse
    {
        $done = $this->desk->write($this->mine($id), self::written($request));

        return response()->json(['words' => $done['words']] + $this->show($id)->getData(true));
    }

    public function addPicture(Request $request, int $id): JsonResponse
    {
        $s = $this->mine($id);
        in_array($s->order->state, ['approved', 'delivered', 'cancelled'], true) && throw new Refused('অনুমোদিত রিপোর্টে ছবি যোগ হয় না। সংশোধন করুন।', 'STATE', status: 409);
        count($s->pictures ?? []) < 6 || throw new Refused('এক রিপোর্টে ৬টির বেশি ছবি নেওয়া হয় না।', 'PICTURES');
        $s->update(['pictures' => [...($s->pictures ?? []), Files::keep($request->file('file'), 'pictures', Files::PICTURE, 4)]]);

        return response()->json(['pictures' => array_keys($s->pictures)]);
    }

    public function dropPicture(int $id, int $no): JsonResponse
    {
        $s = $this->mine($id);
        in_array($s->order->state, ['approved', 'delivered'], true) && throw new Refused('অনুমোদিত রিপোর্ট বদলায় না।', 'STATE', status: 409);
        $pictures = $s->pictures ?? [];
        isset($pictures[$no]) || abort(404);
        Files::drop($pictures[$no]);
        unset($pictures[$no]);
        $s->update(['pictures' => array_values($pictures)]);

        return response()->json(['pictures' => array_keys($s->pictures)]);
    }

    public function picture(int $id, int $no): Response
    {
        $path = $this->mine($id)->pictures[$no] ?? abort(404);

        return response(Files::read($path))->withHeaders(['Content-Type' => Files::type($path), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function earnings(): JsonResponse
    {
        $rows = Earning::where('member_id', Tenant::member()->id)->latest('id')->limit(300)->get();

        return response()->json(['open' => (int) Earning::where('member_id', Tenant::member()->id)->whereNull('paid_entry_id')->sum('amount'), 'today' => (int) $rows->filter(fn ($e) => $e->day->isToday())->sum('amount'), 'rows' => $rows->map(fn ($e) => ['id' => $e->id, 'day' => $e->day->format('Y-m-d'), 'kind' => $e->kind, 'gross' => $e->gross, 'centre' => $e->centre, 'tax' => $e->tax, 'amount' => $e->amount, 'paid' => $e->paid_entry_id !== null])]);
    }
}
