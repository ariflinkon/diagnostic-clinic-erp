<?php

namespace App\Services;

use App\Domain\FetalSex;
use App\Domain\Flow;
use App\Domain\ResultValue;
use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Culture;
use App\Models\Delivery;
use App\Models\Member;
use App\Models\Order;
use App\Models\OutsideJob;
use App\Models\Report;
use App\Models\Result;
use App\Models\Rule;
use App\Models\Study;
use App\Models\Tissue;
use App\Support\Series;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Approving, correcting and handing over. What was approved never changes: everything that is printed is kept in it. */
final class ReportDesk
{
    /**
     * Why this test cannot be approved now. The same list stands on the screen and in front of the approval.
     *
     * @return list<array{reason: string, message: string}>
     */
    public function problems(Order $order): array
    {
        $no = [];
        $add = function (string $reason, string $message) use (&$no) {
            $no[] = compact('reason', 'message');
        };
        if ($order->test->kind === 'lab') {
            $sample = $order->sample;
            if ($sample?->received_at === null || $sample->taken_at === null) {
                $add('NO_SAMPLE', 'নমুনা ল্যাবে গ্রহণ হয়নি।');
            }
            $results = $order->results()->where('current', true)->with('field')->get();
            if ($results->isEmpty()) {
                $add('NO_RESULT', 'ফল লেখা হয়নি।');
            }
            foreach ($results as $result) {
                if ($result->source === null || $result->sample_id !== $order->sample_id) {
                    $add('NO_SOURCE', "{$result->field->name}: ফলের উৎস বা নমুনা মেলে না।");
                }
                if ($result->delta_open) {
                    $add('DELTA', "{$result->field->name}: আগের ফল থেকে বড় পার্থক্য ({$result->delta})। নমুনা মিলিয়ে দেখুন।");
                }
                $machine = $result->machine_id ?? $order->machine_id;
                if ($machine !== null && QcDesk::blocked($machine, $result->field_id)) {
                    $add('QC', "{$result->field->name}: এই যন্ত্রের কন্ট্রোল বাতিল হয়েছে।");
                }
                if ($order->test->double_entry && $result->second_by === null) {
                    $add('DOUBLE', 'দ্বিতীয় জনের লেখা বাকি।');
                }
            }
            if ($order->state === 'outside') {
                $add('OUTSIDE', 'বাইরের ল্যাবের রিপোর্ট আসেনি।');
            }
        }
        if ($order->test->kind === 'imaging') {
            foreach (ImagingDesk::problems($order) as [$reason, $message]) {
                $add($reason, $message);
            }
        }
        $words = FetalSex::find($order->test->dept === 'usg' ? $this->written($order) : ($order->patient->sex === 'female' && $order->bill->pregnant ? (string) $order->comment : ''));
        if ($words !== []) {
            $add('FETAL_SEX', 'গর্ভের শিশুর লিঙ্গ প্রকাশ করা যায় না। এই শব্দ বা চিহ্ন সরান: '.implode(', ', $words));
        }

        return $no;
    }

    /** All free text of an imaging report. */
    private function written(Order $order): string
    {
        return trim($order->comment."\n".ImagingDesk::text(Study::where('order_id', $order->id)->first()));
    }

    /** @param list<int> $signers */
    public function approve(Order $order, ?string $pin, array $signers = [], ?string $comment = null): Report
    {
        $me = $this->identify($pin);

        return DB::transaction(function () use ($order, $me, $signers, $comment) {
            $order = Order::whereKey($order->id)->lockForUpdate()->with(['test', 'sample', 'patient', 'bill'])->firstOrFail();
            if ($comment !== null) {
                $order->comment = $comment;
            }
            if ($order->state === 'entered' && ($order->test->kind === 'imaging' || (int) Tenant::org()->setting('steps') === 2)) {
                $order->state = 'verified';
                $order->fill(['verified_by' => $me->id, 'verified_at' => now()]);
            }
            Flow::can('test', $order->state, 'approved') && $order->state === 'verified' || throw new Refused('আগে টেকনিক্যাল যাচাই করুন।', 'STATE', ['state' => $order->state], 409);
            if ($problems = $this->problems($order)) {
                throw new Refused($problems[0]['message'], $problems[0]['reason'], ['problems' => $problems]);
            }
            $signing = $this->signers($signers === [] ? [$me->id] : $signers);
            $order->fill(['state' => 'approved', 'approved_by' => $me->id, 'approved_at' => now()])->save();
            $report = $this->write($order, $signing, $me, Series::next('next_report'), 1);
            app(DoctorDesk::class)->earnReading($order, $me);
            Trail::note($order, 'approved', ['report' => $report->id]);
            self::tell($report);

            return $report;
        });
    }

    /**
     * A new version. The old one stays, says "corrected" when somebody checks it, and whoever has it is put on a list.
     *
     * @param  array<string, string>  $values
     * @param  list<int>  $signers
     */
    public function correct(Report $report, array $values, string $reason, ?string $pin, array $signers = [], ?string $comment = null, ?array $written = null): Report
    {
        $me = $this->identify($pin);
        if (mb_strlen(trim($reason)) < 5) {
            throw new Refused('কেন সংশোধন করছেন তা লিখুন।', 'REASON');
        }

        return DB::transaction(function () use ($report, $values, $reason, $me, $signers, $comment, $written) {
            $report = Report::whereKey($report->id)->lockForUpdate()->firstOrFail();
            Flow::can('report', $report->state, 'corrected') || throw new Refused('এই সংস্করণ আর চালু নেই। নতুনটি খুলুন।', 'STATE', status: 409);
            $order = Order::whereKey($report->order_id)->lockForUpdate()->with(['test', 'sample', 'patient', 'bill'])->firstOrFail();
            if ($values !== []) {
                app(LabDesk::class)->write($order, $values, ['delta_checked' => $reason]);
            }
            $written !== null && app(ImagingDesk::class)->fill(Study::where('order_id', $order->id)->firstOrFail(), $written);
            $order->fill(['comment' => $comment ?? $order->comment, 'state' => 'approved', 'approved_by' => $me->id, 'approved_at' => now()])->save();
            if ($problems = $this->problems($order->refresh())) {
                throw new Refused($problems[0]['message'], $problems[0]['reason'], ['problems' => $problems]);
            }
            $new = $this->write($order, $this->signers($signers === [] ? [$me->id] : $signers), $me, $report->no, $report->version + 1, $report, $reason);
            $report->update(['state' => 'corrected']);
            Trail::note($order, 'corrected', ['report' => $new->id, 'reason' => $reason]);

            return $new;
        });
    }

    public function withdraw(Report $report, string $reason, ?string $pin): Report
    {
        $this->identify($pin);
        Flow::can('report', $report->state, 'withdrawn') || throw new Refused('এই সংস্করণ আর চালু নেই।', 'STATE', status: 409);
        $report->update(['state' => 'withdrawn', 'reason' => $reason]);
        Trail::note($report->order, 'withdrawn', ['reason' => $reason]);

        return $report;
    }

    /** The approver shows again who they are. */
    private function identify(?string $pin): Member
    {
        $me = Tenant::member();
        $me?->may('report.approve') || throw new Refused('রিপোর্ট অনুমোদনের যোগ্যতা আপনার নামে বসানো নেই।', 'FORBIDDEN', status: 403);
        Pins::check($me, $pin);

        return $me;
    }

    /** @param list<int> $ids @return Collection<int, Member> as many registered people as today's rule wants */
    private function signers(array $ids): Collection
    {
        $rule = Rule::at('signature');
        $signers = Member::whereIn('id', $ids)->where('active', true)->where('qualified', true)->get()->sortBy(fn ($m) => array_search($m->id, $ids, true))->values();
        if ($signers->count() < max(1, $rule['signers']) || $signers->count() !== count(array_unique($ids))) {
            throw new Refused('নিয়ম অনুযায়ী '.$rule['signers'].' জন স্বাক্ষরকারী বাছুন।', 'SIGNERS');
        }
        if ($expired = $signers->first(fn (Member $m) => filled($m->bmdc_no) && ! $m->registered())) {
            throw new Refused("{$expired->name}-এর বিএমডিসি সনদের মেয়াদ শেষ। তাঁর নামে রিপোর্ট বের হবে না।", 'BMDC_EXPIRED');
        }
        if ($signers->filter(fn (Member $m) => $m->registered())->count() < $rule['registered']) {
            throw new Refused('কমপক্ষে '.$rule['registered'].' জন বিএমডিসি-নিবন্ধিত স্বাক্ষরকারী লাগবে।', 'BMDC');
        }
        if ($rule['on_licence'] && $signers->contains(fn (Member $m) => ! $m->on_licence)) {
            throw new Refused('স্বাক্ষরকারীর নাম প্রতিষ্ঠানের লাইসেন্সে নেই।', 'ON_LICENCE');
        }

        return $signers;
    }

    /** @param Collection<int, Member> $signers */
    private function write(Order $order, Collection $signers, Member $me, int $no, int $version, ?Report $previous = null, ?string $reason = null): Report
    {
        // The final report after an interim one is no correction of a mistake.
        $interim = $previous !== null && ($previous->snapshot['culture']['final'] ?? null) === false;
        $snapshot = $this->snapshot($order, $signers) + ['after_interim' => $interim, 'no' => $no, 'version' => $version, 'reason' => $reason];

        return Report::create(['order_id' => $order->id, 'bill_id' => $order->bill_id, 'patient_id' => $order->patient_id, 'no' => $no, 'version' => $version, 'state' => 'approved', 'snapshot' => $snapshot, 'hash' => self::hash($snapshot),
            'check_code' => bin2hex(random_bytes(12)), 'previous_id' => $previous?->id, 'reason' => $reason, 'own_entry' => $order->entered_by === $me->id, 'approved_by' => $me->id, 'approved_at' => now()]);
    }

    public static function hash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Everything that stands on the paper, as it is now. */
    public function snapshot(Order $order, ?Collection $signers = null): array
    {
        $org = Tenant::org();
        $patient = $order->patient;
        $at = $order->sample?->taken_at ?? $order->bill->created_at;
        $rows = [];
        $results = $order->results()->where('current', true)->with(['field', 'machine'])->get()->sortBy('field.sort');
        foreach ($results as $r) {
            $rows[] = ['code' => $r->field->code, 'name' => $r->field->name, 'heading' => $r->field->heading, 'value' => ResultValue::show($r->value, $r->field->decimals), 'unit' => $r->unit, 'flag' => $r->flag, 'kind' => $r->field->kind,
                'range' => $r->range === null ? null : array_intersect_key($r->range, array_flip(['low', 'high', 'crit_low', 'crit_high', 'source'])), 'source' => $r->source, 'machine' => $r->machine?->name, 'formula' => $r->formula === null ? null : $r->formula, 'note' => $r->formula !== null ? $r->note : null,
                'before' => app(LabDesk::class)->history($r->field, $order, 4)->filter(fn (Result $b) => $b->unit === $r->unit)->map(fn (Result $b) => ['value' => $b->value, 'at' => $b->sample_at->format('Y-m-d'), 'same_method' => $b->method === $r->method])->values()->all()];
        }

        $study = $order->test->kind === 'imaging' ? Study::where('order_id', $order->id)->first() : null;
        $culture = Culture::where('order_id', $order->id)->first();
        $tissue = Tissue::where('order_id', $order->id)->first();

        return array_filter(['sections' => ImagingDesk::sections($study), 'pregnancy' => $study?->pregnancy, 'pictures' => $study?->pictures ?? $tissue?->pictures, 'culture' => $culture?->only(['final', 'guideline', 'organisms']), 'tissue' => $tissue?->only(['lab_no', 'blocks'])]) + [
            'kind' => $order->test->kind, 'org' => ['name' => $org->name, 'name_en' => $org->name_en, 'address' => $org->address, 'phone' => $org->phone], 'demo' => $org->is_demo, 'practice' => $order->bill->practice,
            'patient' => ['name' => $patient->name, 'code' => $patient->code, 'age' => $patient->age($at, 'en'), 'sex' => $patient->sex], 'bill' => $order->bill->no,
            'sample' => $order->sample === null ? null : ['barcode' => $order->sample->barcode, 'specimen' => $order->sample->specimen, 'taken_at' => $order->sample->taken_at?->format('Y-m-d H:i'), 'received_at' => $order->sample->received_at?->format('Y-m-d H:i')],
            'test' => ['code' => $order->test->code, 'name' => $order->test->name, 'dept' => $order->test->dept, 'method' => $order->test->method, 'secret' => $order->test->secret],
            'outside' => $order->outside_id === null ? null : OutsideJob::with('lab')->find($order->outside_id)?->lab->name,
            'rows' => $rows, 'comment' => $order->comment, 'approved_at' => now()->format('Y-m-d H:i'), 'rule' => Rule::at('signature'),
            'signers' => ($signers ?? new Collection)->map(fn (Member $m) => ['name' => $m->name, 'title' => $m->title, 'degrees' => $m->degrees, 'bmdc' => $m->bmdc_no])->values()->all(),
        ];
    }

    /** Signed with a pen. */
    public function signed(Report $report): Report
    {
        return $this->step($report, 'signed', ['signed_at' => now()]);
    }

    public function scanned(Report $report, string $path): Report
    {
        if ($report->state === 'approved') {
            $report = $this->signed($report);
        }

        return $this->step($report, 'scanned', ['scan_path' => $path, 'scanned_at' => now()]);
    }

    public function deliver(Report $report, string $takenBy, string $way = 'desk'): Report
    {
        if ($report->state === 'approved' && ! ($report->snapshot['rule']['electronic'] ?? false)) {
            throw new Refused('রিপোর্টে এখনো হাতে সই হয়নি। সই নিয়ে "সই হয়েছে" চাপুন।', 'NOT_SIGNED');
        }
        if ($report->snapshot['test']['secret'] && $way !== 'desk') {
            throw new Refused('বিশেষ পরীক্ষার রিপোর্ট শুধু হাতে, পরিচয় মিলিয়ে দেওয়া যায়।', 'SECRET');
        }

        return DB::transaction(function () use ($report, $takenBy, $way) {
            $report->state === 'delivered' || $report = $this->step($report, 'delivered', ['delivered_at' => now()]);
            Delivery::create(['report_id' => $report->id, 'way' => $way, 'taken_by' => $takenBy, 'member_id' => Tenant::member()?->id]);
            $report->order->state === 'approved' && $report->order->update(['state' => 'delivered', 'delivered_at' => now()]);

            return $report;
        });
    }

    /** Once the last report of a bill can be read or collected, and never before. */
    private static function tell(Report $report): void
    {
        $bill = Bill::with(['orders', 'patient'])->findOrFail($report->bill_id);
        $done = Report::where('bill_id', $bill->id)->get()->filter(fn (Report $r) => $r->state !== 'approved' || ($r->snapshot['rule']['electronic'] ?? false))->pluck('order_id');
        $bill->orders->where('state', '!=', 'cancelled')->every(fn ($o) => $done->contains($o->id)) && Messenger::about($bill, 'ready');
    }

    private function step(Report $report, string $to, array $set): Report
    {
        return DB::transaction(function () use ($report, $to, $set) {
            $report = Report::whereKey($report->id)->lockForUpdate()->firstOrFail();
            Flow::can('report', $report->state, $to) || throw new Refused('এই রিপোর্ট এখন এই ধাপে যেতে পারে না।', 'STATE', ['state' => $report->state], 409);
            $report->update($set + ['state' => $to]);
            Trail::note($report->order, "report_$to");
            in_array($to, ['signed', 'scanned'], true) && self::tell($report);

            return $report;
        });
    }
}
