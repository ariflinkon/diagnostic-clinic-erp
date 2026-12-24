<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Org;
use App\Models\Report;
use App\Models\Sample;
use App\Support\Files;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Mpdf\Config\ConfigVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/** Everything that is printed. Works on shared hosting: no browser, only mPDF and the converted Anek Bangla. */
final class Paper
{
    /** @param array<string, mixed> $config */
    private function make(array $config): Mpdf
    {
        $temp = storage_path('framework/cache/mpdf');
        is_dir($temp) || mkdir($temp, 0750, true);
        $dirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $pdf = new Mpdf($config + ['mode' => 'utf-8', 'tempDir' => $temp, 'fontDir' => [...$dirs, resource_path('fonts')], 'default_font' => 'anek', 'margin_header' => 0, 'margin_footer' => 0, 'autoScriptToLang' => false, 'autoLangToFont' => false,
            'fontdata' => ['anek' => ['R' => 'AnekBanglaPDF-Regular.ttf', 'B' => 'AnekBanglaPDF-Bold.ttf', 'useOTL' => 0xFF], 'dejavusanscondensed' => ['R' => 'DejaVuSansCondensed.ttf', 'B' => 'DejaVuSansCondensed-Bold.ttf']]]);
        $pdf->SetCreator('');
        $pdf->shrink_tables_to_fit = 1;

        return $pdf;
    }

    /** Signs that Anek Bangla does not have come from another font. */
    public static function signs(string $html): string
    {
        return preg_replace('/[\x{2190}-\x{2193}\x{2264}\x{2265}\x{2260}\x{2248}\x{25B2}\x{25BC}\x{25CF}\x{25CB}]+/u', '<span style="font-family:dejavusanscondensed">$0</span>', $html);
    }

    private function out(Mpdf $pdf): string
    {
        return $pdf->Output('', Destination::STRING_RETURN);
    }

    /** The receipt for the patient, 80 mm wide and as long as it needs to be. */
    public function receipt(Bill $bill): string
    {
        $bill->loadMissing(['patient', 'lines', 'payments', 'orders.test', 'member', 'branch']);
        $copy = $bill->printed > 0;
        $html = self::signs(view('paper.receipt', ['bill' => $bill, 'org' => Tenant::org(), 'copy' => $copy, 'prep' => $bill->orders->map(fn ($o) => $o->test->prep)->filter()->unique()->values(), 'secret' => $bill->orders->filter(fn ($o) => $o->test->secret)->pluck('bill_line_id')->all()])->render());
        // Laid out once on a long page to learn the height.
        $long = $this->make(['format' => [80, 900], 'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 4]);
        $long->WriteHTML($html);
        $pdf = $this->make(['format' => [80, max(80, (int) ceil($long->y) + 8)], 'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 0]);
        $pdf->SetAutoPageBreak(false);
        $pdf->WriteHTML($html);
        $bill->increment('printed');

        return $this->out($pdf);
    }

    /** @param Collection<int, Sample> $samples 50 × 25 mm each */
    public function labels(Collection $samples): string
    {
        $pdf = $this->make(['format' => [50, 25], 'margin_left' => 2, 'margin_right' => 2, 'margin_top' => 1.5, 'margin_bottom' => 0]);
        $pdf->SetAutoPageBreak(false);
        foreach ($samples->values() as $i => $sample) {
            $i > 0 && $pdf->AddPage();
            $pdf->WriteHTML(self::signs(view('paper.label', ['s' => $sample])->render()));
        }

        return $this->out($pdf);
    }

    /** One or several reports in one file, each beginning on a new page with the patient on every page. @param Collection<int, Report> $reports */
    public function reports(Collection $reports, bool $copy = false): string
    {
        $paper = Tenant::org()->setting('paper') + Org::DEFAULTS['paper'];
        $printed = $paper['mode'] === 'pad';
        $small = $paper['size'] === 'A5';
        $side = ['margin_left' => (float) $paper['left'], 'margin_right' => (float) $paper['right']];
        $pdf = $this->make(['format' => $paper['size'], 'margin_top' => ($printed ? (float) $paper['top'] : 34) + 27, 'margin_bottom' => $printed ? (float) $paper['bottom'] + 8 : 22, 'margin_header' => $printed ? (float) $paper['top'] : 8, 'margin_footer' => $printed ? (float) $paper['bottom'] : 7] + $side);
        $pdf->SetTitle('Report');
        $pdf->use_kwt = true;
        $logo = Files::inline(Tenant::org()->setting('logo'));
        foreach ($reports->values() as $i => $report) {
            $data = ['r' => $report->snapshot, 'report' => $report, 'pad' => $printed, 'small' => $small, 'copy' => $copy || $report->printed > 0, 'logo' => $logo, 'check' => route('report.check', $report->check_code), 'pictures' => $this->pictures($report->snapshot)];
            $pdf->SetHTMLHeader(self::signs(view('paper.report-head', $data)->render()));
            $i === 0 ? $pdf->AddPage() : $pdf->AddPageByArray(['resetpagenum' => 1]);
            // Only now: a footer set before the new page would close the page of the report before, with the wrong QR on it.
            $pdf->SetHTMLFooter(self::signs(view('paper.report-foot', $data)->render()));
            $pdf->WriteHTML(self::signs(view('paper.report', $data)->render()));
            $report->increment('printed');
        }

        return $this->out($pdf);
    }

    /** @return list<string> */
    private function pictures(array $snapshot): array
    {
        return array_values(array_filter(array_map(fn ($p) => Files::inline($p), $snapshot['pictures'] ?? [])));
    }

    /** The same paper on the screen, before it is approved. */
    public function preview(array $snapshot): string
    {
        $data = ['r' => $snapshot, 'report' => null, 'pad' => false, 'small' => false, 'copy' => false, 'logo' => Files::inline(Tenant::org()->setting('logo')), 'check' => null, 'pictures' => $this->pictures($snapshot)];

        return view('paper.preview', ['head' => view('paper.report-head', $data)->render(), 'body' => view('paper.report', $data)->render()])->render();
    }

    /** Any other paper: price list, registers, discharge notes. @param array<string, mixed> $data */
    public function page(string $view, array $data, string $title, string $format = 'A4', bool $letterhead = true, array $margins = [], array $papers = []): string
    {
        $pdf = $this->make($margins + ['format' => $format, 'margin_left' => 14, 'margin_right' => 14, 'margin_top' => $letterhead ? 34 : 14, 'margin_bottom' => 18, 'margin_header' => 8, 'margin_footer' => 7]);
        $pdf->SetTitle($title);
        $org = Tenant::org();
        $letterhead && $pdf->SetHTMLHeader(self::signs(view('paper.letterhead', ['org' => $org->only(['name', 'name_en', 'address', 'phone']), 'demo' => $org->is_demo, 'logo' => Files::inline($org->setting('logo'))])->render()));
        $pdf->SetHTMLFooter('<table width="100%" style="font-size:7.5pt;color:#555"><tr><td>'.e($title).'</td><td align="right">পৃষ্ঠা {PAGENO}/{nbpg}</td></tr></table>');
        $pdf->use_kwt = true;
        $pdf->WriteHTML(self::signs(view($view, $data)->render()));

        $papers === [] || LawDesk::add($pdf, $papers);

        return $this->out($pdf);
    }

    /** A page with other papers behind it. @param list<array{0: string, 1: string, 2?: string}> $papers */
    public function bundle(string $view, array $data, string $title, array $papers): string
    {
        return $this->page($view, $data, $title, papers: $papers);
    }

    /**
     * The line beside a result: the normal part shaded, today's dot full, earlier ones hollow. Black, white and grey, so a copy keeps its meaning.
     *
     * @param  array<string, mixed>  $row
     */
    public static function line(array $row, int $w = 120): ?string
    {
        $num = fn ($v) => is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v) ? (float) $v : null;
        [$low, $high, $now] = [$num($row['range']['low'] ?? null), $num($row['range']['high'] ?? null), $num($row['value'])];
        if ($now === null || ($low === null && $high === null)) {
            return null;
        }
        $a = $low ?? 0;
        $b = $high ?? max($now, $a) * 1.4;
        $span = max($b - $a, 1e-9);
        [$from, $to] = [$a - $span * 0.6, $b + $span * 0.6];
        $x = fn (float $v) => round(4 + max(0, min(1, ($v - $from) / ($to - $from))) * ($w - 8), 1);
        [$xa, $xb] = [$low === null ? 4 : $x($a), $high === null ? $w - 4 : $x($b)];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="12" viewBox="0 0 '.$w.' 12"><rect x="'.$xa.'" y="3" width="'.max(1, $xb - $xa).'" height="6" fill="#D5D5D8"/><line x1="4" y1="6" x2="'.($w - 4).'" y2="6" stroke="#8A8488" stroke-width="0.8"/>';
        foreach (array_reverse($row['before'] ?? []) as $old) {
            if ($old['same_method'] && ($v = $num($old['value'])) !== null) {
                $svg .= '<circle cx="'.$x($v).'" cy="6" r="2.2" fill="#FFFFFF" stroke="#8A8488" stroke-width="0.9"/>';
            }
        }

        return $svg.'<circle cx="'.$x($now).'" cy="6" r="3.1" fill="#221A1D"/></svg>';
    }
}
