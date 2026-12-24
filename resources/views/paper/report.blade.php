@php
    $limits = function ($g) {
        if ($g === null) { return null; }
        [$l, $h] = [$g['low'] ?? null, $g['high'] ?? null];
        return $l !== null && $h !== null ? "$l – $h" : ($h !== null ? "≤ $h" : ($l !== null ? "≥ $l" : null));
    };
    $marks = ['L' => 'L ↓', 'H' => 'H ↑', 'LL' => 'LL ↓↓', 'HH' => 'HH ↑↑', 'A' => 'A'];
    $numbers = collect($r['rows'])->contains(fn ($x) => $x['kind'] === 'number');
    $heading = null;
@endphp
<style>.res td{padding:1.35mm 1mm;border-bottom:0.1mm solid #C9C5C7;vertical-align:middle} .res th{font-size:8pt;font-weight:normal;color:#444;text-align:left;padding:1mm;border-bottom:0.3mm solid #221A1D}</style>
@if($r['practice'] ?? false)<div style="text-align:center;font-weight:bold;font-size:12pt;border:0.5mm solid #000;padding:1.5mm;margin:1mm 0">অনুশীলন · PRACTICE ONLY, NOT A REPORT</div>@endif
<div style="font-size:14pt;font-weight:bold;margin:2mm 0 1mm">{{ $r['test']['name'] }}</div>
@if($r['test']['method'])<div style="font-size:8.5pt;color:#444">Method: {{ $r['test']['method'] }}</div>@endif
@if($r['rows'] !== [])
<table class="res" width="100%" style="border-collapse:collapse;font-size:{{ $small ? '9' : '10' }}pt;page-break-inside:auto"><thead><tr><th>Test</th><th style="text-align:right">Result</th><th></th><th>Unit</th>@if($numbers)<th>Reference</th><th></th>@endif</tr></thead><tbody>
@foreach($r['rows'] as $row)
@if($row['heading'] && $row['heading'] !== $heading)<tr><td colspan="6" style="font-size:8.5pt;font-weight:bold;color:#444;padding-top:2.5mm">{{ $heading = $row['heading'] }}</td></tr>@endif
@php($crit = in_array($row['flag'], ['LL', 'HH'], true))
@if($row['kind'] === 'text')<tr><td style="vertical-align:top">{{ $row['name'] }}</td><td colspan="5"><b>{!! nl2br(e($row['value'])) !!}</b> {{ $row['unit'] }}</td></tr>
@else<tr @if($loop->remaining < 2) style="page-break-inside:avoid" @endif><td>{{ $row['name'] }}@if($row['source'] === 'hand' && $numbers) @endif @if($row['formula'])<span style="font-size:7pt;color:#555"> ({{ $row['formula'] }})</span>@endif</td>
<td align="right" style="white-space:nowrap;{{ $crit ? 'background-color:#111;color:#fff;' : '' }}"><b style="font-size:{{ $small ? '11.5' : '13' }}pt">{{ $row['value'] }}</b></td><td style="white-space:nowrap;font-size:9pt"><b>{{ $marks[$row['flag']] ?? '' }}</b></td><td style="font-size:8.5pt">{{ $row['unit'] }}</td>
@if($numbers)<td style="font-size:8.5pt;white-space:nowrap">{{ $limits($row['range']) ?? 'মাত্রা বসানো নেই' }}</td><td width="32mm">{!! \App\Services\Paper::line($row) !!}</td>@endif</tr>
@if($row['note'])<tr><td colspan="6" style="font-size:8pt;color:#444">{{ $row['name'] }}: {{ $row['note'] }}</td></tr>@endif @endif
@endforeach</tbody></table>
@endif
@isset($r['pregnancy'])<div style="margin-top:2mm;font-size:10pt"><b>Gestational age</b> {{ $r['pregnancy']['weeks_now'] }} weeks {{ $r['pregnancy']['days_now'] }} days · <b>EDD</b> {{ $r['pregnancy']['due'] }} · by {{ $r['pregnancy']['basis'] === 'lmp' ? 'LMP '.$r['pregnancy']['from'] : 'ultrasound measurement'.(isset($r['pregnancy']['scan_on']) ? ' of '.$r['pregnancy']['scan_on'] : '') }}</div>@endisset
@isset($r['tissue'])<div style="margin-top:2mm;font-size:9.5pt">Lab no. <b>{{ $r['tissue']['lab_no'] }}</b>@if($r['tissue']['blocks']) · Blocks {{ collect($r['tissue']['blocks'])->map(fn ($b) => $b['name'].' ('.($b['slides'] ?? 1).')')->implode(', ') }}@endif</div>@endisset
@foreach($r['sections'] ?? [] as $s)<div style="margin-top:2.5mm;font-size:10.5pt"><b>{{ $s['title'] }}</b><br>{!! nl2br(e($s['text'])) !!}</div>@endforeach
@isset($r['culture'])<div style="margin-top:2mm;font-size:10pt"><b>{{ $r['culture']['final'] ? 'Final report' : 'Interim report' }}</b> · Guideline: {{ $r['culture']['guideline'] ?: '…' }}
@foreach($r['culture']['organisms'] as $o)<div style="margin-top:2mm"><b>{{ $o['name'] }}</b> {{ $o['count'] ?? '' }}</div><table class="res" width="70%" style="border-collapse:collapse;font-size:9.5pt"><tr><th>Antibiotic</th><th>S / I / R</th></tr>@foreach($o['drugs'] as $d)<tr><td>{{ $d['name'] }}</td><td><b>{{ $d['sir'] }}</b></td></tr>@endforeach</table>@endforeach</div>@endisset
@if($r['comment'])<div style="margin-top:3mm;font-size:10pt"><b>Comment</b><br>{!! nl2br(e($r['comment'])) !!}</div>@endif
@if($pictures)<table width="100%" style="margin-top:3mm"><tr>@foreach($pictures as $i => $src)@if($i && $i % 2 === 0)</tr><tr>@endif<td width="50%" align="center"><img src="{{ $src }}" style="max-width:80mm;max-height:65mm"></td>@endforeach</tr></table>@endif
@if($r['outside'])<div style="font-size:8.5pt;margin-top:2mm">Examined at: {{ $r['outside'] }}</div>@endif
@if(collect($r['rows'])->contains(fn ($x) => in_array($x['flag'], ['LL', 'HH'], true)))<div style="font-size:8.5pt;margin-top:2mm">LL / HH: critical value.</div>@endif
@if($r['reason'] ?? null)<div style="font-size:8.5pt;margin-top:2mm">Corrected because: {{ $r['reason'] }}</div>@endif
<table width="100%" style="page-break-inside:avoid;margin-top:14mm;font-size:9pt;border-collapse:collapse"><tr>
@forelse($r['signers'] as $s)<td width="{{ count($r['signers']) > 2 ? 28 : 40 }}%" style="vertical-align:top;border-top:0.25mm solid #221A1D;padding-top:1mm"><b>{{ $s['name'] }}</b><br>{{ $s['degrees'] }}<br>{{ $s['title'] }}@if($s['bmdc'])<br>BMDC Reg. No. {{ $s['bmdc'] }}@endif</td><td></td>
@empty<td style="color:#666">সই অনুমোদনের পরে বসবে</td>@endforelse</tr></table>
