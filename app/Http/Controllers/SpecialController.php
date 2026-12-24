<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Models\Admission;
use App\Models\Bill;
use App\Models\Corporate;
use App\Models\Culture;
use App\Models\HomeVisit;
use App\Models\Member;
use App\Models\Order;
use App\Models\OutsideJob;
use App\Models\PaperFile;
use App\Models\Payment;
use App\Models\Tissue;
use App\Services\BillDesk;
use App\Services\Ledger;
use App\Services\Paper;
use App\Services\SampleDesk;
use App\Support\Files;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Work that has its own form: cultures, tissue, papers of other laboratories, samples taken at home, and companies that pay by the month. */
class SpecialController extends Controller
{
    private function open(int $id, bool $interim = false): Order
    {
        $order = Order::with('test')->findOrFail($id);
        $order->test->secret && ! Tenant::member()->sees_secret && throw new Refused('এই বিশেষ পরীক্ষা দেখার দায়িত্ব আপনাকে দেওয়া হয়নি।', 'SECRET', status: 403);
        $done = in_array($order->state, ['approved', 'delivered', 'cancelled'], true);
        $done && ! ($interim && $order->state !== 'cancelled') && throw new Refused('অনুমোদিত রিপোর্ট বদলায় না।', 'STATE', status: 409);

        return $order;
    }

    public function special(int $id): JsonResponse
    {
        $order = Order::with('test')->findOrFail($id);
        $culture = Culture::where('order_id', $id)->first();
        $tissue = Tissue::where('order_id', $id)->first();

        return response()->json(['culture' => $culture?->only(['guideline', 'final', 'organisms']), 'tissue' => $tissue === null ? null : ['lab_no' => $tissue->lab_no, 'blocks' => $tissue->blocks, 'pictures' => array_keys($tissue->pictures ?? [])], 'guideline' => Tenant::org()->setting('guideline'), 'drugs' => Tenant::org()->setting('drugs') ?? [],
            'papers' => PaperFile::where('subject_type', 'orders')->where('subject_id', $id)->get(['id', 'name', 'created_at']), 'state' => $order->state]);
    }

    /** Organisms and their drugs. S, I and R are read by the laboratory after the guideline it chose; nothing is worked out here. */
    public function culture(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['guideline' => 'nullable|string|max:120', 'final' => 'boolean', 'organisms' => 'array|max:6', 'organisms.*.name' => 'required|string|max:120', 'organisms.*.count' => 'nullable|string|max:80', 'organisms.*.drugs' => 'array|max:40', 'organisms.*.drugs.*.name' => 'required|string|max:80', 'organisms.*.drugs.*.sir' => 'required|in:S,I,R']);
        $order = $this->open($id, true);
        $old = Culture::where('order_id', $id)->first();
        in_array($order->state, ['approved', 'delivered'], true) && $old?->final !== false && throw new Refused('চূড়ান্ত রিপোর্ট বদলায় না। সংশোধন করুন।', 'STATE', status: 409);
        collect($data['organisms'] ?? [])->contains(fn ($o) => ($o['drugs'] ?? []) !== []) && blank($data['guideline'] ?? null) && throw new Refused('কোন গাইডলাইনের কোন version ধরে S/I/R পড়েছেন লিখুন।', 'GUIDELINE');
        Culture::updateOrCreate(['order_id' => $id], ['guideline' => $data['guideline'] ?? null, 'final' => $data['final'] ?? false, 'organisms' => $data['organisms'] ?? []]);
        filled($data['guideline'] ?? null) && Tenant::org()->setting('guideline') !== $data['guideline'] && Tenant::org()->put('guideline', $data['guideline']);
        $drugs = collect(Tenant::org()->setting('drugs') ?? [])->merge(collect($data['organisms'] ?? [])->flatMap(fn ($o) => array_column($o['drugs'] ?? [], 'name')))->unique()->sort()->values()->take(120)->all();
        Tenant::org()->put('drugs', $drugs);
        Trail::note($order, 'culture', ['final' => $data['final'] ?? false]);

        return $this->special($id);
    }

    public function tissue(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['blocks' => 'array|max:60', 'blocks.*.name' => 'required|string|max:20', 'blocks.*.part' => 'nullable|string|max:120', 'blocks.*.slides' => 'nullable|integer|min:0|max:50']);
        $order = $this->open($id);
        DB::transaction(function () use ($id, $data) {
            DB::table('org_locks')->where('org_id', Tenant::id())->lockForUpdate()->first();
            $row = Tissue::firstOrNew(['order_id' => $id]);
            $year = now()->format('y');
            $row->lab_no ??= 'H'.$year.'-'.str_pad((string) (Tissue::where('lab_no', 'like', "H$year-%")->count() + 1), 5, '0', STR_PAD_LEFT);
            $row->fill(['blocks' => $data['blocks'] ?? []])->save();
        });
        Trail::note($order, 'tissue');

        return $this->special($id);
    }

    public function tissuePicture(Request $request, int $id): JsonResponse
    {
        $this->open($id);
        $row = Tissue::where('order_id', $id)->firstOrFail();
        count($row->pictures ?? []) < 6 || throw new Refused('এক রিপোর্টে ৬টির বেশি ছবি নেওয়া হয় না।', 'PICTURES');
        $row->update(['pictures' => [...($row->pictures ?? []), Files::keep($request->file('file'), 'pictures', Files::PICTURE, 4)]]);

        return $this->special($id);
    }

    /** The report of the other laboratory. */
    public function addPaper(Request $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $order->outside_id === null && throw new Refused('এই টেস্ট বাইরের ল্যাবে পাঠানো হয়নি।', 'OUTSIDE');
        PaperFile::create(['subject_type' => 'orders', 'subject_id' => $id, 'name' => Str::limit($request->file('file')?->getClientOriginalName() ?? 'report', 100, ''), 'file_path' => Files::keep($request->file('file'), 'papers'), 'member_id' => Tenant::member()->id]);
        OutsideJob::whereKey($order->outside_id)->whereNull('back_at')->update(['back_at' => now()]);

        return $this->special($id);
    }

    public function paper(int $id): Response
    {
        $row = PaperFile::findOrFail($id);
        $may = ['orders' => ['result.view', 'report.approve'], 'admissions' => ['ward.view'], 'licences' => ['licence'], 'incidents' => ['licence', 'audit']][$row->subject_type] ?? ['settings'];
        $mine = $row->subject_type === 'admissions' && Admission::whereKey($row->subject_id)->where('doctor_id', Tenant::member()->id)->exists();
        $mine || array_filter($may, fn ($a) => Tenant::member()->may($a)) !== [] || abort(403);
        if ($row->subject_type === 'orders') {
            Trail::seen($order = Order::findOrFail($row->subject_id), $order->patient_id, 'screen');
        }

        return response(Files::read($row->file_path))->withHeaders(['Content-Type' => Files::type($row->file_path), 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox']);
    }

    // ------------------------------------------------------------------ samples at home

    public function homes(): JsonResponse
    {
        $me = Tenant::member();
        $rows = HomeVisit::with(['bill.patient', 'bill.samples', 'member'])->where('state', 'planned')->when(! $me->may('bill.create'), fn ($q) => $q->where(fn ($q) => $q->whereNull('member_id')->orWhere('member_id', $me->id)))->orderBy('at')->limit(100)->get();

        return response()->json(['on' => SampleDesk::homeAllowed(), 'rows' => $rows->map(fn (HomeVisit $h) => ['id' => $h->id, 'at' => $h->at->toIso8601String(), 'address' => $h->address, 'by' => $h->member?->name, 'bill' => $h->bill->no, 'bill_id' => $h->bill_id, 'due' => $h->bill->due(), 'patient' => $h->bill->patient->brief(), 'samples' => $h->bill->samples->where('state', 'waiting')->map->only(['barcode', 'tube', 'specimen'])->values()])]);
    }

    public function planHome(Request $request, int $id): JsonResponse
    {
        SampleDesk::homeAllowed() || throw new Refused('বাড়ি থেকে নমুনা নেওয়া বন্ধ আছে। লাইসেন্সের ঠিকানার বাইরে নমুনা নেওয়ার নিয়ম দেখে মালিক সেটিংস থেকে চালু করতে পারেন।', 'HOME_OFF');
        $data = $request->validate(['address' => 'required|string|max:300', 'at' => 'required|date', 'member_id' => 'nullable|integer']);
        $bill = Bill::findOrFail($id);
        isset($data['member_id']) && Member::where('active', true)->findOrFail($data['member_id']);
        HomeVisit::updateOrCreate(['bill_id' => $bill->id, 'state' => 'planned'], $data);
        Trail::note($bill, 'home_planned');

        return response()->json(['ok' => true]);
    }

    public function endHome(Request $request, int $id): JsonResponse
    {
        $row = HomeVisit::where('state', 'planned')->findOrFail($id);
        $row->update(['state' => $request->validate(['state' => 'required|in:done,cancelled'])['state']]);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ companies

    public function companies(Request $request): JsonResponse
    {
        return response()->json(Corporate::orderBy('name')->get()->map(fn (Corporate $c) => ['id' => $c->id, 'name' => $c->name, 'due' => Ledger::balance('1110', party: ['corporates', $c->id]), 'limit' => $c->credit_limit, 'until' => $c->valid_until?->format('Y-m-d'), 'active' => $c->active]));
    }

    /** One bill for the month: what for whom, without a single test name on it. */
    public function statement(Request $request, int $id): Response
    {
        $month = $request->validate(['month' => 'required|date_format:Y-m'])['month'];
        $company = Corporate::findOrFail($id);
        $bills = Bill::with('patient')->withCount(['orders as tests' => fn ($q) => $q->where('state', '!=', 'cancelled')])->where('corporate_id', $id)->where('practice', false)->whereBetween('day', ["$month-01", date('Y-m-t', strtotime("$month-01"))])->orderBy('id')->get();
        $pdf = app(Paper::class)->page('paper.statement', ['company' => $company, 'month' => $month, 'bills' => $bills, 'due' => Ledger::balance('1110', party: ['corporates', $id])], $company->name.' '.$month);

        return response($pdf)->withHeaders(['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="statement-'.$month.'.pdf"', 'Cache-Control' => 'no-store']);
    }

    /** Money from a company goes to its oldest bills first. */
    public function receive(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['amount' => 'required|integer|min:1', 'method' => 'required|in:cash,bkash,nagad,card,bank', 'ref' => 'nullable|string|max:60', 'uuid' => 'required|uuid']);

        return DB::transaction(function () use ($data, $id) {
            Corporate::whereKey($id)->lockForUpdate()->firstOrFail();
            $left = $data['amount'];
            $first = true;
            foreach (Bill::where('corporate_id', $id)->where('practice', false)->whereColumn('paid', '<', 'net')->orderBy('day')->orderBy('id')->get() as $bill) {
                if ($left === 0) {
                    break;
                }
                // The first part carries the number of the form, so sending it again changes nothing.
                $first && Payment::where('uuid', $data['uuid'])->exists() && $left = 0;
                if ($left > 0) {
                    app(BillDesk::class)->pay($bill, ['uuid' => $first ? $data['uuid'] : (string) Str::uuid(), 'method' => $data['method'], 'amount' => $part = min($left, $bill->due()), 'ref' => $data['ref'] ?? null]);
                    $left -= $part;
                }
                $first = false;
            }
            $left > 0 && throw new Refused('টাকাটি এই প্রতিষ্ঠানের মোট বাকির চেয়ে বেশি।', 'TOO_MUCH');

            return response()->json(['due' => Ledger::balance('1110', party: ['corporates', $id])]);
        });
    }
}
