<?php

namespace Tests\Unit;

use App\Domain\Analyzer\Csv;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Files of machines that write tables (F041). */
class CsvTest extends TestCase
{
    public function test_a_row_for_each_sample(): void
    {
        $got = Csv::parse("\xEF\xBB\xBFSample ID,Date,HGB,WBC\r\n0100001,24/12/2026,12.5,7.8\r\n0100002,24/12/2026,,6.1\r\n");
        $this->assertSame(['0100001', '0100002'], array_column($got, 'sample'));
        $this->assertSame([['HGB', '12.5'], ['WBC', '7.8']], array_map(fn ($r) => [$r['code'], $r['value']], $got[0]['results']));
        $this->assertCount(1, $got[1]['results']);
    }

    public function test_a_row_for_each_result(): void
    {
        $got = Csv::parse("Barcode;Test;Result;Unit\n100001;CREA;1.1;mg/dL\n100001;GLU;5.6;mmol/L\n100002;CREA;0.9;mg/dL\n");
        $this->assertSame([2, 1], array_map(fn ($o) => count($o['results']), $got));
        $this->assertSame(['code' => 'CREA', 'value' => '1.1', 'unit' => 'mg/dL', 'flag' => null, 'at' => null], $got[0]['results'][0]);
    }

    public function test_a_number_that_excel_spoiled_belongs_to_nobody_and_a_guess_is_never_made(): void
    {
        $this->assertNull(Csv::parse("Barcode,HGB\n1.00001E+11,12.5\n")[0]['sample']);
        $this->assertFalse(Csv::looks("A,HGB\n100001,12.5\n"));
        $this->assertFalse(Csv::looks("H|\\^&|||x\rO|1|100001\r"));
        $this->expectException(InvalidArgumentException::class);
        Csv::parse("Barcode,HGB,WBC\n100001,12.5\n");
    }
}
