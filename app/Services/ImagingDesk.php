<?php

namespace App\Services;

use App\Domain\FetalSex;
use App\Domain\Flow;
use App\Domain\Pregnancy;
use App\Exceptions\Refused;
use App\Models\Licence;
use App\Models\Member;
use App\Models\Order;
use App\Models\ReportTemplate;
use App\Models\Study;
use App\Support\Tenant;
use App\Support\Trail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Rooms, films and the written report of a picture. */
final class ImagingDesk
{
    /** Departments that work with radiation. */
    public const RADIATION = ['xray', 'ct'];

    /** Headings only. What stands under them is written by the doctor, or comes from a template of the doctor. */
    public const HEADINGS = [
        'usg' => ['Liver', 'Gallbladder & biliary tree', 'Pancreas', 'Spleen', 'Kidneys', 'Urinary bladder', 'Uterus / Prostate', 'Adnexa', 'Others', 'Impression'],
        'xray' => ['Findings', 'Impression'], 'ecg' => ['Rate', 'Rhythm', 'Axis', 'PR, QRS, QT', 'ST-T', 'Impression'], 'echo' => ['Chambers', 'Valves', 'LV function', 'Pericardium', 'Doppler', 'Impression'],
        'ct' => ['Technique', 'Findings', 'Impression'], 'mri' => ['Technique', 'Findings', 'Impression'], 'endoscopy' => ['Oesophagus', 'Stomach', 'Duodenum', 'Procedure', 'Impression'], 'pft' => ['Findings', 'Impression'],
    ];

    public static function headings(Order $order): array
    {
        return $order->test->code === 'usg-preg' ? ['Number and lie', 'Cardiac activity', 'Placenta', 'Liquor', 'Biometry', 'Others', 'Impression'] : (self::HEADINGS[$order->test->dept] ?? ['Findings', 'Impression']);
    }

    /** Was the question about a pregnancy needed? Asked of everybody who could be. */
    public static function mustAsk(Order $order): bool
    {
        $years = intdiv($order->patient->ageDays(now()) ?? 10950, 365);

        return in_array($order->test->dept, self::RADIATION, true) && $order->patient->sex !== 'male' && $years >= 10 && $years <= 55;
    }

    /** @return ?string what is wrong with the paper of the radiation authority */
    public static function licence(): ?string
    {
        $last = Licence::where('kind', 'radiation')->orderByDesc('ends_on')->first();

        return match (true) {
            $last === null => 'বিকিরণ বিভাগের লাইসেন্স লেখা নেই।', $last->ends_on->endOfDay()->isPast() => 'বিকিরণ বিভাগের লাইসেন্সের মেয়াদ শেষ।', default => null
        };
    }

    public function schedule(Study $study, ?string $at, ?int $reader): Study
    {
        if ($reader !== null) {
            $who = Member::where('active', true)->where('qualified', true)->findOrFail($reader);
            $who->may('report.approve') || throw new Refused('রিপোর্ট অনুমোদনের যোগ্যতা আছে এমন কাউকে বাছুন।', 'READER');
        }
        $study->update(['scheduled_at' => $at === null ? $study->scheduled_at : CarbonImmutable::parse($at)->setTimezone(config('app.timezone')), 'reader_id' => $reader ?? $study->reader_id]);
        Trail::note($study->order, 'assigned', ['reader' => $reader]);

        return $study;
    }

    /** @param array{films?: list<array{size: string, count: int, spoiled?: int}>, dose?: ?string, pregnancy_asked?: bool, pregnant?: ?bool, sure?: bool} $data */
    public function take(Study $study, array $data): Study
    {
        return DB::transaction(function () use ($study, $data) {
            $order = Order::whereKey($study->order_id)->lockForUpdate()->with(['test', 'patient', 'bill'])->firstOrFail();
            Flow::can('test', $order->state, 'received') || throw new Refused('এই পরীক্ষার ছবি আগেই নেওয়া হয়েছে, বা বাতিল হয়েছে।', 'STATE', status: 409);
            if (self::mustAsk($order)) {
                ($data['pregnancy_asked'] ?? false) || throw new Refused('ছবি নেওয়ার আগে গর্ভবতী কি না জিজ্ঞেস করুন, তারপর টিক দিন।', 'ASK_PREGNANCY');
                ($data['pregnant'] ?? false) && ! ($data['sure'] ?? false) && throw new Refused('রোগী গর্ভবতী বলেছেন। ডাক্তারের সঙ্গে কথা বলে তবেই নিন।', 'PREGNANT', status: 409);
            }
            $study->update(['state' => 'taken', 'taken_at' => now(), 'taken_by' => Tenant::member()->id, 'films' => $data['films'] ?? [], 'dose' => $data['dose'] ?? null, 'pregnancy_asked' => $data['pregnancy_asked'] ?? false]);
            $order->update(['state' => 'received']);
            Trail::note($order, 'picture_taken');
            app(ReferralDesk::class)->earn($order);
            app(StockDesk::class)->test($order);

            return $study;
        });
    }

    /** @param array<string, mixed> $data @return array{study: Study, words: list<string>} */
    public function write(Study $study, array $data): array
    {
        return DB::transaction(function () use ($study, $data) {
            $order = Order::whereKey($study->order_id)->lockForUpdate()->with(['test', 'patient'])->firstOrFail();
            in_array($order->state, ['received', 'entered', 'repeat', 'verified'], true) || throw new Refused($order->state === 'billed' ? 'আগে ছবি নেওয়া হয়েছে লিখুন।' : 'অনুমোদিত রিপোর্ট বদলায় না। সংশোধন করুন।', 'STATE', status: 409);
            $this->fill($study, $data);
            $order->update(['state' => 'entered', 'comment' => $data['comment'] ?? null, 'entered_by' => Tenant::member()->id, 'entered_at' => now()]);
            Trail::note($order, 'written');

            return ['study' => $study, 'words' => $order->test->dept === 'usg' ? FetalSex::find(self::text($study)."\n".$order->comment) : []];
        });
    }

    /** @param array<string, mixed> $data */
    public function fill(Study $study, array $data): void
    {
        $template = isset($data['template_id']) ? ReportTemplate::findOrFail($data['template_id']) : null;
        $preg = $data['pregnancy'] ?? null;
        $study->fill(['state' => 'written', 'sections' => array_values(array_filter($data['sections'], fn ($s) => filled($s['text'] ?? null))), 'measures' => array_filter($data['measures'] ?? [], fn ($v) => filled($v)), 'template_id' => $template?->id,
            'seen_all' => (bool) ($data['seen_all'] ?? false), 'pregnancy' => $preg === null ? null : self::pregnancy($preg), 'pacs_id' => $data['pacs_id'] ?? $study->pacs_id, 'reader_id' => $study->reader_id ?? (Tenant::member()->may('report.approve') ? Tenant::member()->id : null)])->save();
    }

    /** @param array{basis: string, lmp?: string, scan_on?: string, weeks?: int, days?: int} $data @return array<string, mixed> */
    public static function pregnancy(array $data, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::now();
        if ($data['basis'] === 'lmp') {
            blank($data['lmp'] ?? null) && throw new Refused('শেষ মাসিকের প্রথম দিন লিখুন।', 'LMP');
            $lmp = CarbonImmutable::parse($data['lmp']);
        } else {
            $weeks = (int) ($data['weeks'] ?? 0);
            $weeks >= 3 && $weeks <= 44 || throw new Refused('মাপ অনুযায়ী সপ্তাহ লিখুন (৩ থেকে ৪৪)।', 'WEEKS');
            $lmp = CarbonImmutable::parse(Pregnancy::lmpFromScan(CarbonImmutable::parse($data['scan_on'] ?? $on->format('Y-m-d')), $weeks, (int) ($data['days'] ?? 0))->format('Y-m-d'));
        }
        $age = Pregnancy::age($lmp, $on) ?? throw new Refused('এই তারিখ থেকে সপ্তাহ বের হয় না। তারিখটি আবার দেখুন।', 'LMP');

        return $data + ['weeks_now' => $age[0], 'days_now' => $age[1], 'due' => Pregnancy::due($lmp)->format('Y-m-d'), 'from' => $lmp->format('Y-m-d')];
    }

    /** The sections with the measurements in their places. @return list<array{title: string, text: string}> */
    public static function sections(?Study $study): array
    {
        $in = [];
        foreach ($study?->measures ?? [] as $key => $value) {
            $in['{'.$key.'}'] = (string) $value;
        }

        return array_map(fn ($s) => ['title' => (string) ($s['title'] ?? ''), 'text' => strtr((string) $s['text'], $in)], $study?->sections ?? []);
    }

    public static function text(?Study $study): string
    {
        return implode("\n", array_map(fn ($s) => $s['title'].".\n".$s['text'], self::sections($study)))."\n".json_encode($study?->measures ?? [], JSON_UNESCAPED_UNICODE);
    }

    /** @return list<array{0: string, 1: string}> why this report cannot be approved yet */
    public static function problems(Order $order): array
    {
        $study = Study::where('order_id', $order->id)->first();
        $no = [];
        $study?->taken_at === null && $no[] = ['NOT_TAKEN', 'ছবি নেওয়া হয়নি।'];
        ($study === null || $study->sections === null || $study->sections === []) && $no[] = ['NO_TEXT', 'রিপোর্ট লেখা হয়নি।'];
        $study?->template_id !== null && ! $study->seen_all && ReportTemplate::whereKey($study->template_id)->value('is_normal') && $no[] = ['NOT_SEEN', '"স্বাভাবিক" template বাছা হয়েছে। প্রতিটি অংশ দেখেছেন বলে নিশ্চিত করুন।'];
        preg_match_all('/\{([^{}\s]{1,30})\}/u', implode(' ', array_column(self::sections($study), 'text')), $m) && $no[] = ['MEASURE', 'এই মাপগুলো বসানো হয়নি: '.implode(', ', array_unique($m[1]))];

        return $no;
    }
}
