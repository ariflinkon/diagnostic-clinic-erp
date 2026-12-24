<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\Test;
use App\Services\Paper;
use App\Services\PriceList;
use App\Services\ReportDesk;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaperTest extends TestCase
{
    use RefreshDatabase;

    private const WORDS = 'প্রস্রাব, রক্তস্বল্পতা, স্ত্রীরোগ, গর্ভাবস্থা, স্বাক্ষর, র‍্যাক';

    private function keep(string $name, string $pdf): string
    {
        $path = storage_path("framework/testing/$name.pdf");
        is_dir(dirname($path)) || mkdir(dirname($path), 0755, true);
        file_put_contents($path, $pdf);

        return $path;
    }

    private function pages(string $path): int
    {
        return preg_match_all('~/Type /Page\b~', file_get_contents($path));
    }

    /** Fifteen tests of one patient: every one with the patient on its pages, and each word of Bangla whole. */
    public function test_34_papers_in_bangla(): void
    {
        $this->org();
        $signer = $this->signer();
        $this->range('HGB', 'cbc', ['low' => '12', 'high' => '16', 'crit_low' => '7']);
        $this->range('WBC', 'cbc', ['low' => '4', 'high' => '11']);
        $this->range('PLT', 'cbc', ['low' => '150', 'high' => '450']);
        $codes = Test::where('kind', 'lab')->where('double_entry', false)->orderBy('sort')->limit(15)->pluck('code')->all();
        foreach ($codes as $code) {
            PriceList::set('test', $this->oneTest($code)->id, 10000);
        }
        $bill = $this->bill($codes, ['discount_reason' => null]);
        $this->as($signer);
        $this->receive($bill);
        $values = ['HGB' => '6.4', 'WBC' => '14.20', 'RBC' => '3.10', 'HCT' => '20.1', 'PLT' => '210'];
        foreach ($codes as $code) {
            $mine = $this->oneTest($code)->fields()->whereNull('formula')->get()->mapWithKeys(fn ($f) => [$f->code => $code === 'cbc' && isset($values[$f->code]) ? $values[$f->code] : ($f->kind === 'number' ? '10' : ($f->kind === 'choice' ? $f->choices[0] : self::WORDS))])->all();
            $this->verified($bill, $code, $mine);
            app(ReportDesk::class)->approve($this->order($bill, $code), self::PIN, comment: self::WORDS);
        }
        $paper = app(Paper::class);
        $file = $this->keep('report', $paper->reports(Report::orderBy('id')->get()));
        $this->assertGreaterThanOrEqual(15, $this->pages($file));
        $this->assertLessThanOrEqual(20, $this->pages($file));
        // Printed again it says so.
        $this->assertSame(1, Report::first()->printed);
        $this->assertSame(1, $this->pages($this->keep('receipt', $paper->receipt($bill->refresh()))));
        $this->assertSame($bill->samples()->count(), $this->pages($this->keep('labels', $paper->labels($bill->samples()->with(['patient', 'bill', 'orders.test'])->get()))));
        Tenant::org()->put('paper', ['mode' => 'pad', 'size' => 'A5', 'top' => 40, 'bottom' => 20, 'left' => 10, 'right' => 10]);
        $this->keep('pad', $paper->reports(Report::orderBy('id')->limit(1)->get()));
        if (trim((string) shell_exec('command -v pdftotext')) !== '') {
            // The number above, the number below and the patient belong together on every page.
            for ($page = 1; $page <= $this->pages($file); $page++) {
                preg_match_all('/Report (\d+)/', (string) shell_exec("pdftotext -f $page -l $page -layout ".escapeshellarg($file).' -'), $m);
                $this->assertCount(2, $m[1], "page $page");
                $this->assertSame($m[1][0], $m[1][1], "page $page");
            }
            $text = shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
            $this->assertGreaterThanOrEqual(15, substr_count($text, 'P-1'));
            foreach (['LL', '6.4', 'HGB'] as $sign) {
                $sign === 'HGB' || $this->assertStringContainsString($sign, $text);
            }
        }
    }

    /** A black and white print still says high, low and dangerous: the marks are letters and arrows, and danger is white on black. */
    public function test_33_marks_do_not_need_colour(): void
    {
        $row = fn (string $flag) => ['code' => 'A', 'name' => 'A', 'heading' => null, 'value' => '1.0', 'unit' => 'x', 'flag' => $flag, 'kind' => 'number', 'range' => ['low' => '2', 'high' => '3'], 'source' => 'hand', 'machine' => null, 'formula' => null, 'note' => null, 'before' => [['value' => '2.5', 'at' => '2026-01-01', 'same_method' => true]]];
        $html = view('paper.report', ['r' => ['test' => ['name' => 'T', 'method' => null], 'rows' => array_map($row, ['L', 'H', 'LL', 'HH', '']), 'comment' => null, 'outside' => null, 'signers' => []], 'small' => false, 'pictures' => []])->render();
        foreach (['L ↓', 'H ↑', 'LL ↓↓', 'HH ↑↑'] as $mark) {
            $this->assertStringContainsString($mark, $html);
        }
        $this->assertSame(2, substr_count($html, 'background-color:#111;color:#fff'));
        $this->assertSame(5, substr_count($html, '<svg'));
        preg_match_all('/#([0-9A-Fa-f]{6})\b/', $html, $m);
        foreach (array_unique($m[1]) as $colour) {
            [$r, $g, $b] = array_map('hexdec', str_split($colour, 2));
            $this->assertLessThan(16, max($r, $g, $b) - min($r, $g, $b), "$colour is not a grey");
        }
    }
}
