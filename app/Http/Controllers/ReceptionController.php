<?php

namespace App\Http\Controllers;

use App\Domain\Digits;
use App\Domain\Money;
use App\Exceptions\Refused;
use App\Http\Middleware\Shell;
use App\Models\Ask;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Card;
use App\Models\Corporate;
use App\Models\CorporatePerson;
use App\Models\Order;
use App\Models\Patient;
use App\Models\Referrer;
use App\Models\Sample;
use App\Models\Shift;
use App\Services\Access;
use App\Services\BillDesk;
use App\Services\Channels;
use App\Services\Messenger;
use App\Services\PatientDesk;
use App\Services\PriceList;
use App\Services\Queue;
use App\Services\ShiftDesk;
use App\Support\Path;
use App\Support\Search;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as Valid;

class ReceptionController extends Controller
{
    public function __construct(private readonly BillDesk $bills) {}

    public function catalogue(Request $request): JsonResponse
    {
        $counter = Shell::counter($request);
        $company = $request->integer('corporate') ?: null;

        return response()->json(['items' => PriceList::catalogue($counter?->branch_id, $company ? 'corporate' : $request->input('list', 'general'), $company), 'corporates' => Corporate::where('active', true)->orderBy('name')->get()->map(fn (Corporate $c) => ['id' => $c->id, 'name' => $c->name, 'today' => (bool) $c->check_on?->isToday()])->sortByDesc('today')->values(),
            'people' => $company ? CorporatePerson::where('corporate_id', $company)->orderBy('staff_no')->get(['staff_no', 'name']) : [],
            'referrers' => Referrer::where('active', true)->orderBy('name')->get(['id', 'name']), 'busy' => $this->busy()]);
    }

    /** How much longer than written the laboratory needs now: work that waits against a usual day. */
    private function busy(): float
    {
        $rows = Order::whereIn('state', ['received', 'entered', 'verified'])->where('created_at', '>=', now()->subDays(14));
        $open = (clone $rows)->count();
        $late = $open >= 20 ? $rows->where('promised_at', '<', now())->count() : 0;

        return Tenant::org()->setting('busy_factor') && $open >= 20 ? round(1 + min(1, $late / $open), 2) : 1;
    }

    public function patients(Request $request): JsonResponse
    {
        return response()->json(Search::patients((string) $request->query('q'))->map->brief()->values());
    }

    public function savePatient(Request $request, ?int $id = null): JsonResponse
    {
        $data = $this->patientData($request);
        if ($id === null) {
            return response()->json(app(PatientDesk::class)->create($data)->brief(), 201);
        }
        $patient = Patient::findOrFail($id);
        $set = collect($data)->only(['name', 'phone', 'sex', 'address', 'nid', 'allergies', 'conditions'])->all();
        if (filled($data['born_on'] ?? null) || filled($data['age'] ?? null)) {
            [$set['born_at'], $set['born_kind']] = PatientDesk::born($data['born_on'] ?? null, $data['age'] ?? null);
        }
        $patient->update($set);
        Trail::note($patient, 'patient_changed', ['fields' => array_keys($set)]);

        return response()->json($patient->brief());
    }

    private function patientData(Request $request, string $in = ''): array
    {
        return $request->validate([$in.'name' => 'required|string|max:120', $in.'phone' => 'nullable|string|max:20', $in.'sex' => 'nullable|in:male,female,other', $in.'age' => 'nullable|string|max:12', $in.'born_on' => 'nullable|string|max:20', $in.'address' => 'nullable|string|max:300',
            $in.'nid' => 'nullable|string|max:20', $in.'allergies' => 'nullable|string|max:500', $in.'conditions' => 'nullable|string|max:500', $in.'new_for_sure' => 'nullable|boolean', $in.'consent' => 'nullable|boolean']);
    }

    public function merge(Request $request): JsonResponse
    {
        app(PatientDesk::class)->merge(Patient::findOrFail($request->integer('keep')), Patient::findOrFail($request->integer('away')));

        return response()->json(['ok' => true]);
    }

    public function separate(int $id): JsonResponse
    {
        app(PatientDesk::class)->separate(Patient::findOrFail($id));

        return response()->json(['ok' => true]);
    }

    /** The referral fee of these tests, to give it to the patient as a discount. */
    public function gift(Request $request): JsonResponse
    {
        $data = $request->validate(['referrer_id' => 'required|integer', 'items' => 'required|array|min:1|max:60', 'items.*.type' => 'required|in:test,panel', 'items.*.id' => 'required|integer', 'price_list' => 'nullable|string', 'corporate_id' => 'nullable|integer']);

        return response()->json(['amount' => app(BillDesk::class)->giftFor(array_filter($data, fn ($v) => $v !== null), Shell::counter($request)?->branch_id ?? Branch::value('id'))]);
    }

    /** The percentage of a card, so the sum on the screen is the one the server will reach. */
    public function card(string $code): JsonResponse
    {
        $card = Card::where('code', strtoupper(trim($code)))->where('active', true)->first() ?? throw new Refused('এই নম্বরের কার্ড নেই বা বন্ধ করা হয়েছে।', 'CARD', status: 404);
        $card->until->endOfDay()->isPast() && throw new Refused('কার্ডের মেয়াদ শেষ।', 'CARD_ENDED');

        return response()->json(['percent' => rtrim(rtrim((string) $card->percent, '0'), '.'), 'name' => $card->name]);
    }

    public function store(Request $request): JsonResponse
    {
        $practice = $request->boolean('practice');
        $practice || Access::mustBeOpen(Tenant::org());
        $counter = Shell::counter($request) ?? throw new Refused('এই কম্পিউটার কোনো কাউন্টারে যুক্ত নয়। মালিক বা ম্যানেজার একবার যুক্ত করে দিলেই চলবে।', 'NO_COUNTER');
        $data = $request->validate([
            'uuid' => 'required|uuid', 'patient_id' => 'nullable|integer', 'patient' => 'required_without:patient_id|array', 'items' => 'required|array|min:1|max:60', 'items.*.type' => 'required|in:test,panel,fee', 'items.*.id' => 'required|integer',
            'fee_to_patient' => 'boolean', 'discounts' => 'array|max:5', 'discounts.*.kind' => 'required|in:percent,amount', 'discounts.*.value' => 'required', 'discounts.*.dept' => 'nullable|in:pathology,imaging', 'discount_reason' => 'nullable|string|max:300',
            'payments' => 'array|max:4', 'payments.*.uuid' => 'required|uuid', 'payments.*.method' => 'required|in:cash,bkash,nagad,card,bank', 'payments.*.amount' => 'required|integer|min:1', 'payments.*.ref' => 'nullable|string|max:60',
            'card' => 'nullable|string|max:12', 'visit_id' => 'nullable|integer', 'urgent' => 'boolean', 'source' => 'in:self,doctor,old,online', 'referrer_id' => ['nullable', Valid::exists('referrers', 'id')->where('org_id', Tenant::id())], 'corporate_id' => ['nullable', Valid::exists('corporates', 'id')->where('org_id', Tenant::id())],
            'staff_no' => 'nullable|string|max:40', 'price_list' => 'in:general,corporate,night', 'pregnant' => 'nullable|boolean', 'expected_net' => 'nullable|integer', 'practice' => 'boolean', 'receipt_code' => 'nullable|digits:6', 'offline' => 'nullable|array', 'offline.seq' => 'required_with:offline|integer', 'offline.at' => 'required_with:offline|date',
        ]);
        if (isset($data['patient'])) {
            $data['patient'] = $this->patientData($request, 'patient.')['patient'];
        }
        foreach ($data['discounts'] ?? [] as $i => $d) {
            if ($d['kind'] === 'percent') {
                preg_match('/^\d{1,3}(\.\d{1,2})?$/', (string) $d['value']) && (float) $d['value'] <= 100 || throw new Refused('ছাড়ের শতাংশ ঠিক নয়।', 'DISCOUNT');
            } else {
                $data['discounts'][$i]['value'] = max(0, (int) $d['value']);
            }
        }

        return response()->json($this->show($this->bills->create($counter, $data)), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $bills = Bill::with('patient')->where('day', $request->input('day', now()->format('Y-m-d')))->when($request->query('since'), fn ($q, $since) => $q->where('updated_at', '>=', $since))->orderByDesc('id')->limit(200)->get();
        $states = Order::whereIn('bill_id', $bills->pluck('id'))->get(['bill_id', 'state'])->groupBy('bill_id');

        return response()->json(['at' => now()->subSeconds(2)->toDateTimeString(), 'bills' => $bills->map(fn (Bill $b) => ['id' => $b->id, 'no' => $b->no, 'patient' => $b->patient->name, 'net' => $b->net, 'due' => $b->due(), 'state' => $b->state, 'urgent' => $b->urgent,
            'promised_at' => $b->promised_at?->toIso8601String(), 'ready' => ($states[$b->id] ?? collect())->whereIn('state', ['approved', 'delivered'])->count(), 'tests' => ($states[$b->id] ?? collect())->where('state', '!=', 'cancelled')->count(), 'fee' => ! $states->has($b->id) && $b->net > 0, 'at' => $b->created_at->toIso8601String()])]);
    }

    public function get(int $id): JsonResponse
    {
        return response()->json($this->show(Bill::findOrFail($id)));
    }

    /** Never a result: only whether it is ready. */
    public function show(Bill $bill): array
    {
        $bill->load(['patient', 'lines', 'payments', 'samples', 'orders.test', 'member']);

        return [
            'id' => $bill->id, 'no' => $bill->no, 'state' => $bill->state, 'day' => $bill->day->format('Y-m-d'), 'at' => $bill->created_at->toIso8601String(), 'by' => $bill->member->name, 'patient' => $bill->patient->brief(), 'gross' => $bill->gross, 'discount' => $bill->discount, 'discount_reason' => $bill->discount_reason,
            'net' => $bill->net, 'paid' => $bill->paid, 'due' => $bill->due(), 'back' => max(0, $bill->paid - $bill->net), 'urgent' => $bill->urgent, 'promised_at' => $bill->promised_at?->toIso8601String(), 'practice' => $bill->practice,
            'lines' => $bill->lines->map(fn ($l) => ['id' => $l->id, 'name' => $l->item_type === 'test' && ($t = $bill->orders->firstWhere('bill_line_id', $l->id)?->test) ? $this->testName($t) : $l->name, 'price' => $l->price, 'discount' => $l->discount, 'cancelled' => $l->cancelled_at !== null]),
            'payments' => $bill->payments->map->only(['method', 'amount', 'ref']), 'samples' => $bill->samples->map(fn (Sample $s) => $s->only(['id', 'barcode', 'tube', 'specimen', 'state'])),
            'orders' => $bill->orders->map(fn (Order $o) => ['id' => $o->id, 'name' => $this->testName($o->test), 'ready' => in_array($o->state, ['approved', 'delivered'], true), 'state' => $o->state, 'prep' => $o->test->prep]),
            'share' => $this->share($bill),
        ];
    }

    /** What goes to WhatsApp: the name of the centre, the number of the bill and a link. Never a test, a result or an illness. */
    private function share(Bill $bill): ?array
    {
        $org = Tenant::org();
        if (! Channels::open($org, Channels::SHARE) || ! $org->setting('whatsapp_share') || $bill->patient->phone === null || $bill->practice) {
            return null;
        }

        return Messenger::words($bill);
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'method' => 'required|in:cash,bkash,nagad,card,bank', 'amount' => 'required|integer|min:1', 'ref' => 'nullable|string|max:60']);
        $bill = Bill::findOrFail($id);
        $this->bills->pay($bill, $data);

        return response()->json($this->show($bill->refresh()));
    }

    public function askCancel(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['lines' => 'required|array|min:1', 'lines.*' => 'integer', 'reason' => 'required|string|min:3|max:300']);
        $bill = Bill::findOrFail($id);
        $ask = $this->bills->askCancel($bill, $data['lines'], $data['reason']);
        Tenant::member()->may('bill.approve') && $this->bills->decide($ask, true);

        return response()->json(['asked' => $ask->refresh()->state === 'open', 'bill' => $this->show($bill->refresh())]);
    }

    public function asks(): JsonResponse
    {
        return response()->json(Ask::with(['bill', 'asker'])->where('state', 'open')->orderBy('id')->get()->map(fn (Ask $a) => ['id' => $a->id, 'bill' => $a->bill->no, 'bill_id' => $a->bill_id, 'amount' => $a->bill->lines()->whereIn('id', $a->data['lines'])->get()->sum(fn ($l) => $l->price - $l->discount),
            'reason' => $a->reason, 'by' => $a->asker->name, 'after_sample' => $a->data['after_sample'], 'at' => $a->created_at->toIso8601String()]));
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        return response()->json(['state' => $this->bills->decide(Ask::findOrFail($id), $request->boolean('yes'))->state]);
    }

    public function refund(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['uuid' => 'required|uuid', 'method' => 'required|in:cash,bkash,nagad,card,bank']);
        $bill = Bill::findOrFail($id);
        $this->bills->refund($bill, $data['method'], $data['uuid']);

        return response()->json($this->show($bill->refresh()));
    }

    // ------------------------------------------------------------------ "where is my report?"

    public function find(Request $request): JsonResponse
    {
        $q = trim(Digits::en((string) $request->query('q')));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        // P- is the code of a patient, unless a counter carries that letter.
        $no = preg_match('/^([A-Za-z]{1,2})-?(\d{1,7})$/', $q, $m) ? strtoupper($m[1]).'-'.str_pad($m[2], 6, '0', STR_PAD_LEFT) : null;
        $bills = $no !== null && (strtoupper($m[1]) !== 'P' || Bill::where('no', $no)->exists()) ? Bill::where('no', $no) : (preg_match('/^\d{11}$/', $q) && ($s = Sample::where('barcode', $q)->first()) ? Bill::whereKey($s->bill_id)
            : Bill::whereIn('patient_id', Search::patients($q)->pluck('id')));

        return response()->json($bills->with(['patient', 'orders.test', 'orders.sample'])->orderByDesc('id')->limit(8)->get()->map(fn (Bill $b) => ['id' => $b->id, 'no' => $b->no, 'patient' => $b->patient->brief(), 'due' => $b->due(), 'day' => $b->day->format('Y-m-d'), 'promised_at' => $b->promised_at?->toIso8601String(),
            'tests' => $b->orders->where('state', '!=', 'cancelled')->map(fn (Order $o) => ['id' => $o->id, 'name' => $this->testName($o->test)] + Path::of($o))->values()]));
    }

    // ------------------------------------------------------------------ the shift

    public function shift(Request $request): JsonResponse
    {
        $counter = Shell::counter($request);
        $shift = $this->bills->shift($counter);

        return response()->json(['counter' => $counter?->name, 'open' => $shift === null ? null : ['id' => $shift->id, 'at' => $shift->opened_at->toIso8601String(), 'by' => $shift->member->name, 'float' => $shift->float_amount]]);
    }

    public function openShift(Request $request): JsonResponse
    {
        return response()->json(['id' => app(ShiftDesk::class)->open(Shell::counter($request) ?? throw new Refused('এই কম্পিউটার কোনো কাউন্টারে যুক্ত নয়।', 'NO_COUNTER'), (int) $request->validate(['float' => 'required|integer|min:0'])['float'])->id], 201);
    }

    /** The money is counted first; what should be there is only shown afterwards. */
    public function closeShift(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['counted' => 'required|array', 'counted.*' => 'integer|min:0', 'reason' => 'nullable|string|max:500']);

        return response()->json(app(ShiftDesk::class)->close(Shift::findOrFail($id), $data['counted'], $data['reason'] ?? null));
    }

    // ------------------------------------------------------------------ lines with numbers

    private function place(Request $request): int
    {
        return Shell::counter($request)?->branch_id ?? Tenant::member()->branch_id ?? Branch::orderBy('id')->firstOrFail()->id;
    }

    public function queue(Request $request): JsonResponse
    {
        return response()->json(app(Queue::class)->board($this->place($request)));
    }

    public function token(Request $request, string $line): JsonResponse
    {
        return response()->json(['no' => app(Queue::class)->give($line, $this->place($request), min(2, max(0, $request->integer('priority'))))->no], 201);
    }

    public function nextToken(Request $request, string $line): JsonResponse
    {
        $token = app(Queue::class)->next($line, $this->place($request));

        return response()->json(['no' => $token?->no, 'bill' => $token?->bill?->no]);
    }
}
