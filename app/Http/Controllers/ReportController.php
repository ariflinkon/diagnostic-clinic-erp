<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Critical;
use App\Models\Delivery;
use App\Models\Member;
use App\Models\Order;
use App\Models\Report;
use App\Models\Sample;
use App\Models\Study;
use App\Services\BillDesk;
use App\Services\Paper;
use App\Services\ReportDesk;
use App\Support\Files;
use App\Support\Path;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReportController extends Controller
{
    public function __construct(private readonly ReportDesk $desk, private readonly Paper $paper) {}

    // ------------------------------------------------------------------ verify and sign

    public function waiting(): JsonResponse
    {
        $me = Tenant::member();
        $two = (int) Tenant::org()->setting('steps') === 2;
        $orders = Order::with(['test', 'patient', 'bill', 'sample'])->whereIn('state', $two ? ['entered', 'verified'] : ['verified', 'entered'])->orderBy('id')->limit(300)->get()
            ->filter(fn (Order $o) => ($me->isA('radiologist') ? Study::where('order_id', $o->id)->where('reader_id', $me->id)->exists() : ($o->test->kind === 'imaging' || $me->sees($o->test->dept))) && (! $o->test->secret || $this->seesSecret()));
        $critical = Critical::whereIn('order_id', $orders->pluck('id'))->where('state', '!=', 'told')->pluck('order_id')->flip();

        return response()->json($orders->map(fn (Order $o) => ['id' => $o->id, 'state' => $o->state, 'test' => $o->test->name, 'code' => $o->test->code, 'dept' => $o->test->dept, 'patient' => $o->patient->name, 'age' => $o->patient->age(), 'sex' => $o->patient->sex, 'bill' => $o->bill->no, 'practice' => $o->bill->practice, 'urgent' => $o->urgent,
            'critical' => isset($critical[$o->id]), 'late' => $o->promised_at?->isPast() ?? false, 'promised_at' => $o->promised_at?->toIso8601String(), 'own' => $o->entered_by === $me->id])->sortBy(fn ($o) => [$o['critical'] ? 0 : 1, $o['urgent'] ? 0 : 1, $o['late'] ? 0 : 1, $o['id']])->values());
    }

    public function review(int $id): JsonResponse
    {
        $order = Order::with(['test', 'patient', 'bill', 'sample'])->findOrFail($id);
        $this->mayOpen($order);
        Trail::seen($order, $order->patient_id, 'screen');
        $report = Report::where('order_id', $order->id)->latest('version')->first();

        return response()->json(['id' => $order->id, 'state' => $order->state, 'comment' => $order->comment, 'problems' => $order->state === 'approved' || $order->state === 'delivered' ? [] : $this->desk->problems($order), 'own' => $order->entered_by === Tenant::member()->id, 'path' => Path::of($order), 'kind' => $order->test->kind,
            'report' => $report?->only(['id', 'no', 'version', 'state']), 'signers' => Member::where('active', true)->where('qualified', true)->orderBy('name')->get()->map(fn (Member $m) => ['id' => $m->id, 'name' => $m->name, 'title' => $m->title, 'registered' => $m->registered(), 'me' => $m->id === Tenant::member()->id])]);
    }

    /** The paper as it will be printed. */
    public function preview(int $id): Response
    {
        $order = Order::with(['test', 'patient', 'bill', 'sample'])->findOrFail($id);
        $this->mayOpen($order);
        $report = Report::where('order_id', $order->id)->latest('version')->first();

        return response($this->paper->preview($report !== null && in_array($order->state, ['approved', 'delivered'], true) ? $report->snapshot : $this->desk->snapshot($order)))
            ->withHeaders(['Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src 'self'; frame-ancestors 'self'", 'Cache-Control' => 'no-store']);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['pin' => 'nullable|string', 'signers' => 'array|max:4', 'signers.*' => 'integer', 'comment' => 'nullable|string|max:3000']);
        $order = Order::with('test')->findOrFail($id);
        $this->mayOpen($order);
        $report = $this->desk->approve($order, $data['pin'] ?? null, $data['signers'] ?? [], $data['comment'] ?? null);

        return response()->json($report->only(['id', 'no', 'version', 'state']), 201);
    }

    public function correct(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['pin' => 'nullable|string', 'values' => 'array', 'values.*' => 'nullable|string|max:2000', 'reason' => 'required|string|min:5|max:500', 'comment' => 'nullable|string|max:3000', 'signers' => 'array', 'signers.*' => 'integer']);
        $report = Report::findOrFail($id);
        $this->mayOpen($report->order);
        $written = $request->has('written') && $report->order->test->kind === 'imaging' ? ImagingController::written(new Request([], (array) $request->input('written'))) : null;

        return response()->json($this->desk->correct($report, array_filter(array_map(fn ($v) => (string) $v, $data['values'] ?? []), fn ($v) => $v !== ''), $data['reason'], $data['pin'] ?? null, $data['signers'] ?? [], $data['comment'] ?? null, $written)->only(['id', 'no', 'version', 'state']), 201);
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['pin' => 'nullable|string', 'reason' => 'required|string|min:5|max:500']);
        $report = Report::findOrFail($id);
        $this->mayOpen($report->order);

        return response()->json($this->desk->withdraw($report, $data['reason'], $data['pin'] ?? null)->only(['id', 'state']));
    }

    private function mayOpen(Order $order): void
    {
        $me = Tenant::member();
        if ($order->test->secret && ! $this->seesSecret()) {
            throw new Refused('এই বিশেষ পরীক্ষা দেখার দায়িত্ব আপনাকে দেওয়া হয়নি।', 'SECRET', status: 403);
        }
        if ($me->isA('radiologist') && ! $me->isA('signer') && ! Study::where('order_id', $order->id)->where('reader_id', $me->id)->exists()) {
            throw new Refused('এই কেস আপনাকে দেওয়া হয়নি।', 'NOT_YOURS', status: 403);
        }
    }

    // ------------------------------------------------------------------ delivery

    /** What can be handed over for a bill. Names of special tests stay hidden, and never a result. */
    public function delivery(int $bill): JsonResponse
    {
        $bill = Bill::with(['patient', 'orders.test', 'orders.sample'])->findOrFail($bill);
        $reports = Report::with('order.test')->where('bill_id', $bill->id)->orderBy('id')->get();
        $told = Critical::whereIn('order_id', $bill->orders->pluck('id'))->pluck('order_id')->unique();

        return response()->json(['id' => $bill->id, 'no' => $bill->no, 'patient' => $bill->patient->brief(), 'due' => $bill->due(), 'net' => $bill->net,
            // A dangerous result is never held back because money is owed.
            'hold' => $bill->due() > 0 && $told->isEmpty() && Tenant::org()->setting('hold_for_due') === true,
            'tests' => $bill->orders->where('state', '!=', 'cancelled')->map(function ($o) use ($reports) {
                $r = $reports->where('order_id', $o->id)->whereIn('state', ['approved', 'signed', 'scanned', 'delivered'])->last();

                return ['order' => $o->id, 'name' => $this->testName($o->test), 'secret' => $o->test->secret, 'state' => $o->state, 'path' => Path::of($o), 'report' => $r === null ? null : ['id' => $r->id, 'no' => $r->no, 'version' => $r->version, 'state' => $r->state, 'printed' => $r->printed, 'scan' => $r->scan_path !== null]];
            })->values()]);
    }

    /** Bills with a report that waits for somebody to fetch it. */
    public function ready(): JsonResponse
    {
        $rows = Report::with(['bill.patient', 'bill.orders'])->whereIn('state', ['approved', 'signed', 'scanned'])->where('approved_at', '>', now()->subDays(30))->latest('approved_at')->limit(200)->get()->groupBy('bill_id')->take(40);

        return response()->json($rows->map(fn ($g) => ['id' => $g[0]->bill_id, 'no' => $g[0]->bill->no, 'patient' => $g[0]->bill->patient->brief(), 'due' => $g[0]->bill->due(), 'ready' => $g->unique('order_id')->count(), 'of' => $g[0]->bill->orders->where('state', '!=', 'cancelled')->count(), 'at' => $g->max('approved_at')->toIso8601String()])->values());
    }

    public function print(Request $request): Response
    {
        $ids = array_slice(array_map('intval', explode(',', (string) $request->query('ids'))), 0, 40);
        $reports = Report::with(['order.test', 'order.patient'])->whereIn('id', $ids)->whereIn('state', ['approved', 'signed', 'scanned', 'delivered'])->orderBy('id')->get();
        abort_if($reports->isEmpty(), 404);
        foreach ($reports as $report) {
            Trail::seen($report, $report->patient_id, 'print', $request->query('why'));
        }

        return $this->pdf($this->paper->reports($reports), 'report-'.$reports->first()->no);
    }

    /** The scanned paper with the signature. */
    public function scan(int $id): Response
    {
        $report = Report::with('order.test')->findOrFail($id);
        $me = Tenant::member();
        ($me->may('result.view') && (! $report->order->test->secret || $this->seesSecret())) || $me->may('deliver') || abort(403);
        abort_if($report->scan_path === null, 404);
        Trail::seen($report, $report->patient_id, 'scan');

        return response(Files::read($report->scan_path))->withHeaders(['Content-Type' => Files::type($report->scan_path), 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The QR of the paper says which report this is; nobody picks a patient by hand. */
    public function addScan(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:300', 'file' => 'required|file']);
        preg_match('/([0-9a-f]{24})$/', trim($data['code']), $m) || throw new Refused('কাগজের QR পড়া যায়নি। সোজা করে আবার স্ক্যান করুন।', 'QR');
        $report = Report::where('check_code', $m[1])->first() ?? throw new Refused('এই QR এই প্রতিষ্ঠানের কোনো রিপোর্টের নয়।', 'QR', status: 404);
        if (in_array($report->state, ['corrected', 'withdrawn'], true)) {
            throw new Refused('এই কাগজটি পুরোনো সংস্করণ। নতুন সংস্করণে সই নিয়ে স্ক্যান করুন।', 'OLD_VERSION', status: 409);
        }
        $report = $this->desk->scanned($report, Files::keep($request->file('file'), 'scans'));

        return response()->json(['no' => $report->no, 'patient' => $report->patient->name, 'state' => $report->state]);
    }

    public function signed(int $id): JsonResponse
    {
        return response()->json(['state' => $this->desk->signed(Report::findOrFail($id))->state]);
    }

    public function deliver(Request $request): JsonResponse
    {
        $data = $request->validate(['reports' => 'required|array|min:1', 'reports.*' => 'integer', 'taken_by' => 'required|string|max:120', 'identity' => 'boolean']);
        $reports = Report::with('order.test')->whereIn('id', $data['reports'])->get();
        if ($reports->contains(fn ($r) => $r->order->test->secret) && ! ($data['identity'] ?? false)) {
            throw new Refused('বিশেষ পরীক্ষার রিপোর্ট: রোগীর পরিচয় মিলিয়ে তবেই দিন।', 'IDENTITY');
        }
        foreach ($reports as $report) {
            $this->desk->deliver($report, $data['taken_by']);
        }

        return response()->json(['ok' => true]);
    }

    /** Who still has an old version in hand. */
    public function toTell(): JsonResponse
    {
        return response()->json(Delivery::with(['report.patient', 'report.order.test'])->whereNull('told_correction_at')->whereHas('report', fn ($q) => $q->whereIn('state', ['corrected', 'withdrawn']))->orderBy('id')->limit(100)->get()
            ->map(fn (Delivery $d) => ['id' => $d->id, 'taken_by' => $d->taken_by, 'patient' => $d->report->patient->name, 'phone' => $d->report->patient->phone, 'report' => $d->report->no, 'test' => $this->testName($d->report->order->test), 'state' => $d->report->state, 'at' => $d->created_at->toIso8601String()]));
    }

    public function told(int $id): JsonResponse
    {
        Delivery::findOrFail($id)->update(['told_correction_at' => now()]);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ papers of the counter

    public function receipt(int $bill): Response
    {
        return $this->pdf($this->paper->receipt(Bill::findOrFail($bill)), 'receipt');
    }

    public function labels(Request $request, int $bill): Response
    {
        $samples = Sample::with(['patient', 'bill', 'orders.test'])->where('bill_id', $bill)->whereNotIn('state', ['cancelled', 'retaken', 'rejected'])->when($request->integer('sample'), fn ($q, $s) => $q->whereKey($s))->get();
        abort_if($samples->isEmpty(), 404);

        return $this->pdf($this->paper->labels($samples), 'labels');
    }

    /** A new link for the patient. The old one stops at once. */
    public function newLink(Request $request, int $bill): JsonResponse
    {
        $bill = Bill::findOrFail($bill);
        if ($request->boolean('close')) {
            $bill->update(['link_revoked_at' => now()]);
            Trail::note($bill, 'link_closed');

            return response()->json(['ok' => true]);
        }
        app(BillDesk::class)->newLink($bill);

        return response()->json(['ok' => true, 'code' => $bill->receipt_code]);
    }

    private function pdf(string $bytes, string $name): Response
    {
        return response($bytes)->withHeaders(['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'.pdf"', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
