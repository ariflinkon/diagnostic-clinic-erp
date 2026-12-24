<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\ControlRun;
use App\Models\Licence;
use App\Models\Machine;
use App\Models\MachineNote;
use App\Models\Member;
use App\Models\Notice;
use App\Models\Order;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Rule;
use App\Models\Waste;
use App\Models\Wish;
use App\Support\Files;
use App\Support\Tenant;
use App\Support\Things;
use App\Support\Trail;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use setasign\Fpdi\PdfParser\StreamReader;

/** What an inspector asks for and what a patient may ask for. None of it is legal advice, and no rule is written into the code. */
final class LawDesk
{
    public const WASTE = ['infectious' => 'সংক্রামক', 'sharp' => 'ধারালো', 'chemical' => 'রাসায়নিক', 'plastic' => 'প্লাস্টিক', 'general' => 'সাধারণ'];

    /** Values that mean a disease was found. Anything else is left to a person. */
    private const FOUND = ['positive', 'reactive', 'detected'];

    /** Everything that ends soon: 90, 60, 30 days before, and once it is over. @return list<array{kind: string, name: string, on: string, days: int, step: int}> */
    public static function ending(): array
    {
        $kinds = Things::ALL['licences'][4]['kind'][4];
        $rows = Licence::all()->sortByDesc('ends_on')->unique('kind')->map(fn ($l) => ['licence', $kinds[$l->kind] ?? $l->kind, $l->ends_on]);
        $rows = $rows->concat(Member::where('active', true)->whereNotNull('bmdc_until')->get()->map(fn ($m) => ['bmdc', $m->name, $m->bmdc_until]));
        $rows = $rows->concat(Machine::where('active', true)->whereNotNull('calibrate_by')->get()->map(fn ($m) => ['calibration', $m->name, $m->calibrate_by]));

        // A rule of the country that starts soon, so that nobody is surprised on the day.
        $rows = $rows->concat(Rule::where('starts_on', '>', now()->format('Y-m-d'))->orderBy('starts_on')->get()->map(fn ($r) => ['rule', $r->note, $r->starts_on]));

        return $rows->map(function ($r) {
            $days = (int) floor(now()->startOfDay()->diffInDays($r[2]->copy()->startOfDay(), false));

            return ['kind' => $r[0], 'name' => $r[1], 'on' => $r[2]->format('Y-m-d'), 'days' => $days, 'step' => match (true) {
                $days < 0 => 0, $days <= 30 => 30, $days <= 60 => 60, default => 90
            }];
        })->filter(fn ($r) => $r['days'] <= 90)->sortBy('days')->values()->all();
    }

    /** The papers for an inspection in one file. Patients are counted, never named. */
    public function inspection(): string
    {
        $from = now()->subDays(90)->format('Y-m-d');
        $licences = Licence::orderBy('kind')->orderByDesc('ends_on')->get();
        $qc = ControlRun::where('run_at', '>=', $from)->with(['machine', 'field'])->get()->groupBy(fn ($r) => $r->machine_id.'-'.$r->field_id)->map(fn ($g) => ['machine' => $g[0]->machine->name, 'field' => $g[0]->field->name, 'runs' => $g->count(), 'bad' => $g->where('verdict', 'rejected')->count(), 'fixed' => $g->where('verdict', 'rejected')->whereNotNull('fixed_at')->count(), 'last' => $g->max('run_at')])->values();
        $register = Order::whereNotNull('entered_at')->where('state', '!=', 'cancelled')->where('orders.created_at', '>=', now()->subMonths(3))->join('tests', 'tests.id', '=', 'orders.test_id')->where('tests.secret', false)->groupBy('tests.dept')->selectRaw('tests.dept, count(*) as n, count(distinct orders.patient_id) as p')->get();
        $data = ['licences' => $licences, 'kinds' => Things::ALL['licences'][4]['kind'][4], 'people' => Member::where('active', true)->where(fn ($q) => $q->whereNotNull('degrees')->orWhereNotNull('bmdc_no'))->orderBy('name')->get(), 'qc' => $qc, 'machines' => Machine::where('active', true)->orderBy('name')->get(),
            'notes' => MachineNote::where('created_at', '>=', $from)->with('machine')->latest('id')->limit(80)->get(), 'waste' => Waste::where('day', '>=', $from)->orderBy('day')->get(), 'wasteKinds' => self::WASTE, 'register' => $register, 'from' => $from];
        [$papers, $lost] = [[], []];
        foreach ($licences->whereNotNull('file_path') as $l) {
            $bytes = Files::read($l->file_path);
            if (Files::type($l->file_path) !== 'application/pdf') {
                $papers[] = ['image', 'data:'.Files::type($l->file_path).';base64,'.base64_encode($bytes)];
            } else {
                $papers[] = ['pdf', $bytes, $data['kinds'][$l->kind] ?? $l->kind];
            }
        }

        return app(Paper::class)->bundle('paper.inspection', $data, 'পরিদর্শনের ফাইল', $papers);
    }

    // ------------------------------------------------------------------ diseases that are reported

    /** @return list<array{disease: string, test_ids: list<int>}> chosen by the centre */
    public static function diseases(): array
    {
        return array_values(array_filter(Tenant::org()->setting('notifiable') ?? [], 'is_array'));
    }

    /** What the approved reports of a day say. A person looks at it and sends it; nothing leaves by itself. */
    public function found(string $day): array
    {
        $sent = Notice::with('member')->where('day', $day)->get()->keyBy('disease');

        return array_map(function ($d) use ($day, $sent) {
            $cases = Result::with(['order.patient', 'field', 'order.bill'])->where('current', true)->whereHas('order', fn ($q) => $q->whereIn('test_id', $d['test_ids'])->whereIn('state', ['approved', 'delivered'])->whereDate('approved_at', $day)->whereHas('bill', fn ($b) => $b->where('practice', false)))->get()
                ->filter(fn (Result $r) => in_array(mb_strtolower(trim((string) $r->value)), self::FOUND, true))->unique('patient_id')->values();
            $s = $sent[$d['disease']] ?? null;

            return ['disease' => $d['disease'], 'cases' => $cases->map(fn (Result $r) => ['bill' => $r->order->bill->no, 'name' => $r->order->patient->name, 'age' => $r->order->patient->age(), 'sex' => $r->order->patient->sex, 'phone' => $r->order->patient->phone, 'address' => $r->order->patient->address, 'test' => $r->field->name, 'value' => $r->value])->all(),
                'sent' => $s === null ? null : ['cases' => $s->cases, 'by' => $s->member->name, 'at' => $s->sent_at->toIso8601String()]];
        }, self::diseases());
    }

    public function sent(string $day, string $disease, int $cases): Notice
    {
        return Notice::updateOrCreate(['day' => $day, 'disease' => $disease], ['cases' => $cases, 'member_id' => Tenant::member()->id, 'sent_at' => now()]);
    }

    // ------------------------------------------------------------------ what a patient asks

    /** Takes away what the law does not oblige the centre to keep. @return list<string> what stays, and why */
    public function erase(Patient $patient): array
    {
        return DB::transaction(function () use ($patient) {
            Order::where('patient_id', $patient->id)->whereNotIn('state', ['delivered', 'cancelled', 'approved'])->exists() && throw new Refused('এই রোগীর টেস্ট এখনো চলছে। শেষ হলে আবার করুন।', 'OPEN', status: 409);
            $patient->update(['phone' => null, 'phone_hash' => null, 'nid' => null, 'address' => null, 'allergies' => null, 'conditions' => null, 'consent_at' => null]);
            Bill::where('patient_id', $patient->id)->update(['link_revoked_at' => now(), 'link_token' => null]);
            Trail::note($patient, 'erased');

            return ['বিল ও রসিদ: হিসাবের বইয়ের অংশ', 'অনুমোদিত রিপোর্ট ও নমুনার খাতা: চিকিৎসা ও পরিদর্শনের জন্য রাখতে হয়', 'রিপোর্টে ছাপা নাম ও বয়স: রিপোর্ট অনুমোদনের পরে বদলানো যায় না'];
        });
    }

    public function answer(Wish $wish, string $state, string $answer): void
    {
        $wish->state === 'open' || throw new Refused('এই অনুরোধের উত্তর দেওয়া হয়েছে।', 'DONE', status: 409);
        $wish->update(['state' => $state, 'answer' => $answer, 'answered_at' => now()]);
    }

    /** @return array{location: string, copy: ?string, last: ?string} */
    public static function place(): array
    {
        return ['location' => (string) config('clinic.location'), 'copy' => config('clinic.copy.disk'), 'last' => cache('copy.matched')];
    }

    /** @param list<array{0: string, 1: string, 2?: string}> $papers */
    public static function add(Mpdf $pdf, array $papers): void
    {
        foreach ($papers as $p) {
            if ($p[0] === 'image') {
                $pdf->AddPage();
                $pdf->WriteHTML('<div style="text-align:center"><img src="'.$p[1].'" style="max-width:180mm;max-height:235mm"></div>');

                continue;
            }
            try {
                $pages = $pdf->setSourceFile(StreamReader::createByString($p[1]));
                for ($i = 1; $i <= min($pages, 20); $i++) {
                    $pdf->AddPage();
                    $pdf->useTemplate($pdf->importPage($i), 10, 20, 190);
                }
            } catch (\Throwable) {
                $pdf->AddPage();
                $pdf->WriteHTML('<p>'.e($p[2]).': এই PDF এখানে জোড়া গেল না। আলাদা করে ছেপে সঙ্গে রাখুন।</p>');
            }
        }
    }
}
