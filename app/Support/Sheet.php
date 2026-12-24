<?php

namespace App\Support;

use App\Exceptions\Refused;
use Illuminate\Http\Response;
use ZipArchive;

/** Excel files, read and written with what every PHP has. */
final class Sheet
{
    private const MOST = 20000;

    /** @return list<list<string>> the first sheet */
    public static function read(string $path, string $name): array
    {
        if (preg_match('/\.(csv|txt)$/i', $name)) {
            $rows = [];
            $file = fopen($path, 'r');
            $first = (string) fgets($file);
            rewind($file);
            $sign = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : (substr_count($first, ';') > substr_count($first, ',') ? ';' : ',');
            while (($row = fgetcsv($file, null, $sign, '"', '')) !== false && count($rows) < self::MOST) {
                $rows[] = array_map(fn ($v) => trim(preg_replace('/^\x{FEFF}/u', '', mb_check_encoding((string) $v, 'UTF-8') ? (string) $v : mb_convert_encoding((string) $v, 'UTF-8', 'Windows-1252'))), $row);
            }

            return array_values(array_filter($rows, fn ($r) => implode('', $r) !== ''));
        }
        $zip = new ZipArchive;
        $zip->open($path) === true || throw new Refused('ফাইলটি Excel (.xlsx) বা CSV নয়।', 'FILE_TYPE');
        $part = function (string $name) use ($zip): ?\SimpleXMLElement {
            $stat = $zip->statName($name);
            if ($stat === false) {
                return null;
            }
            $stat['size'] < 60_000_000 || throw new Refused('ফাইলটি বেশি বড়। ভাগ করে দিন।', 'FILE_SIZE');

            return simplexml_load_string($zip->getFromIndex($stat['index']), options: LIBXML_NONET) ?: null;
        };
        $words = [];
        foreach ($part('xl/sharedStrings.xml')?->si ?? [] as $si) {
            $words[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
        }
        $sheet = $part('xl/worksheets/sheet1.xml') ?? throw new Refused('ফাইলে কোনো পাতা পাওয়া গেল না।', 'FILE_TYPE');
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $line = [];
            foreach ($row->c as $c) {
                $col = 0;
                foreach (str_split(preg_replace('/\d/', '', (string) $c['r'])) as $ch) {
                    $col = $col * 26 + ord($ch) - 64;
                }
                $line[$col - 1] = trim(match ((string) $c['t']) {
                    's' => $words[(int) $c->v] ?? '', 'inlineStr' => (string) $c->is->t, default => (string) $c->v
                });
            }
            if (implode('', $line) !== '') {
                $rows[] = array_map(fn ($i) => $line[$i] ?? '', range(0, max(array_keys($line))));
            }
            if (count($rows) >= self::MOST) {
                break;
            }
        }
        $zip->close();

        return $rows;
    }

    /** @param array<string, iterable<list<string|int|null>>> $sheets name => rows, the first one being the heading. Whole numbers stay numbers. */
    public static function write(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xl');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $x = fn (string $v) => htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $v), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $types = $rels = $list = '';
        $n = 0;
        foreach ($sheets as $name => $rows) {
            $n++;
            $body = '';
            $r = 0;
            foreach ($rows as $row) {
                $r++;
                $body .= "<row r=\"$r\">";
                foreach (array_values($row) as $c => $v) {
                    if ($v === null || $v === '') {
                        continue;
                    }
                    $ref = ($c > 25 ? chr(64 + intdiv($c, 26)) : '').chr(65 + $c % 26).$r;
                    $body .= is_int($v) || (is_string($v) && preg_match('/^-?(0|[1-9]\d{0,14})(\.\d{1,2})?$/', $v)) ? "<c r=\"$ref\"><v>$v</v></c>" : "<c r=\"$ref\" t=\"inlineStr\"".($r === 1 ? ' s="1"' : '').'><is><t xml:space="preserve">'.$x((string) $v).'</t></is></c>';
                }
                $body .= '</row>';
            }
            $zip->addFromString("xl/worksheets/sheet$n.xml", '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultColWidth="16" defaultRowHeight="16"/><sheetData>'.$body.'</sheetData></worksheet>');
            $types .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $rels .= "<Relationship Id=\"rId$n\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
            $list .= '<sheet name="'.$x(mb_substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], ' ', (string) $name), 0, 31))."\" sheetId=\"$n\" r:id=\"rId$n\"/>";
        }
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->addFromString('[Content_Types].xml', $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>');
        $zip->addFromString('_rels/.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'<Relationship Id="rId999" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$list.'</sheets></workbook>');
        $zip->addFromString('xl/styles.xml', $head.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="1"><fill><patternFill patternType="none"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    public static function answer(string $bytes, string $name): Response
    {
        return response($bytes)->withHeaders(['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.$name.'.xlsx"', 'Cache-Control' => 'no-store']);
    }
}
