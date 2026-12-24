<?php

namespace Tests\Unit;

use App\Domain\Analyzer\Astm;
use App\Domain\Analyzer\Hl7;
use App\Domain\Expression;
use App\Domain\FetalSex;
use App\Domain\Flow;
use App\Domain\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SafetyTest extends TestCase
{
    /** @return list<array{string}> */
    public static function sexes(): array
    {
        return array_map(fn ($t) => [$t], ['Single live fetus, male.', 'গর্ভের শিশু ছেলে', 'বাচ্চা মেয়ে', 'বাচ্চা মেয়ে', 'Sex: Female', 'XY', '♂', 'It is a b o y', 'fe-male fetus', 'M A L E',
            'Baby girl seen', 'পুত্র সন্তান', "ma\u{200B}le", 'Mother is fine. Fetus female.', 'Female fetus of the patient', '♀']);
    }

    #[DataProvider('sexes')]
    public function test_23_the_sex_of_an_unborn_child_is_found(string $text): void
    {
        $this->assertNotSame([], FetalSex::find($text), $text);
    }

    public function test_23_the_mother_and_ordinary_words_pass(): void
    {
        foreach (["Mother's sex: Female", 'Patient: female, 28 years', 'রোগীর লিঙ্গ: মহিলা', 'মায়ের লিঙ্গ: Female', 'Normal placenta, liquor adequate. FHR 146/min.', 'BPD 48 mm, anomalies not seen'] as $text) {
            $this->assertSame([], FetalSex::find($text), $text);
        }
    }

    public function test_only_the_written_changes_of_state_are_possible(): void
    {
        $this->assertTrue(Flow::can('sample', 'waiting', 'taken'));
        $this->assertFalse(Flow::can('sample', 'waiting', 'received'));
        $this->assertFalse(Flow::can('test', 'entered', 'approved'));
        $this->assertTrue(Flow::can('test', 'verified', 'approved'));
        $this->assertFalse(Flow::can('bill', 'paid', 'draft'));
        $this->assertFalse(Flow::can('report', 'approved', 'draft'));
    }

    public function test_astm_message(): void
    {
        $body = "H|\\^&|||Demo^1|||||||P|1\rP|1\rO|1|2700000123||^^^WBC\\^^^HGB|R\rR|1|^^^WBC|7.20|10*3/uL||N||F\rR|2|^^^HGB|.50|g/dL||L||F\rL|1|N\r";
        $framed = "\x05\x02".'1'.$body."\x03".Astm::checksum('1'.$body."\x03")."\r\n\x04";
        foreach ([$body, $framed] as $raw) {
            $read = Astm::parse($raw);
            $this->assertSame('2700000123', $read[0]['sample']);
            $this->assertSame([['WBC', '7.20', '10*3/uL'], ['HGB', '.50', 'g/dL']], array_map(fn ($r) => [$r['code'], $r['value'], $r['unit']], $read[0]['results']));
        }
        $this->expectException(\InvalidArgumentException::class);
        Astm::parse(str_replace('7.20', '9.20', $framed));
    }

    public function test_hl7_message(): void
    {
        $raw = "\x0bMSH|^~\\&|DEMO|LAB|||20270105091500||ORU^R01|77|P|2.3.1\rPID|1\rOBR|1||2700000124|CBC\rOBX|1|NM|HGB^Hemoglobin||12.10|g/dL|||||F\rOBX|2|ST|NOTE||a\\T\\b||||||F\r\x1c\r";
        $read = Hl7::parse($raw);
        $this->assertSame('2700000124', $read[0]['sample']);
        $this->assertSame(['HGB', '12.10', 'g/dL'], [$read[0]['results'][0]['code'], $read[0]['results'][0]['value'], $read[0]['results'][0]['unit']]);
        $this->assertSame('a&b', $read[0]['results'][1]['value']);
        $this->assertStringContainsString('MSA|AA|77', Hl7::acknowledge($raw));
    }

    public function test_a_formula_of_the_laboratory(): void
    {
        $this->assertSame('5.0', Expression::evaluate('[TC] / [HDL]', ['TC' => '200', 'HDL' => '40'], 1));
        $this->assertSame('-4', Expression::evaluate('2 - (1 + [A]) * 2', ['A' => '2'], 0));
        $this->assertNull(Expression::evaluate('[TC] / [HDL]', ['TC' => '200'], 1));
        $this->assertNull(Expression::evaluate('[TC] / [HDL]', ['TC' => '200', 'HDL' => '0'], 1));
        $this->expectException(\InvalidArgumentException::class);
        Expression::check('system("x")');
    }

    public function test_phone_numbers(): void
    {
        foreach (['01712-345678', '+880 1712 345678', '8801712345678', '০১৭১২৩৪৫৬৭৮', '1712345678'] as $typed) {
            $this->assertSame('01712345678', Phone::normal($typed));
        }
        $this->assertNull(Phone::normal('01212345678'));
    }
}
