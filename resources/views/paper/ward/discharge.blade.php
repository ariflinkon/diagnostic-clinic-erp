@php($bn = fn ($t) => \App\Domain\Digits::bn($t))
@php($row = fn ($t, $x) => '<tr><td width="34mm" style="vertical-align:top;padding:2mm 0;font-weight:bold">'.$t.'</td><td style="padding:2mm 0">'.nl2br(e($x)).'</td></tr>')
<div style="font-size:15pt;font-weight:bold">ছাড়পত্র @if($d['way'] !== 'home')<span style="font-size:11pt">({{ \App\Services\WardDesk::WAYS[$d['way']] }})</span>@endif</div>
<table width="100%" style="font-size:10pt;border-bottom:0.15mm solid #888;border-top:0.15mm solid #888"><tr><td style="padding:1.5mm 0"><b>{{ $a->patient->name }}</b><br>{{ $a->patient->age() }} · {{ $a->patient->code }}</td><td>{{ $a->no }}<br>{{ $a->bed?->ward }} {{ $a->bed?->label }}</td><td align="right">ভর্তি {{ $bn($a->admitted_at->format('d/m/Y')) }}<br>ছাড় {{ $bn($a->discharge_at->format('d/m/Y')) }}</td></tr></table>
<table width="100%" style="font-size:10.5pt;margin-top:2mm">
{!! $row('রোগ নির্ণয়', $d['diagnosis']) !!}
{!! $row('চিকিৎসা', $d['treatment']) !!}
@foreach($operations as $o){!! $row('অপারেশন', $o->name.', '.$bn($o->starts_at->format('d/m/Y')).', '.$o->surgeon->name) !!}@endforeach
@if($a->patient->allergies){!! $row('অ্যালার্জি', $a->patient->allergies) !!}@endif
</table>
@if($d['medicines'] ?? [])<div style="font-size:12pt;font-weight:bold;margin-top:3mm">ওষুধ</div><table width="100%" style="font-size:10.5pt">@foreach($d['medicines'] as $i => $m)<tr><td width="8mm" style="padding:1.2mm 0">{{ $bn((string) ($i + 1)) }}.</td><td style="padding:1.2mm 0">{{ $m }}</td></tr>@endforeach</table>@endif
<table width="100%" style="font-size:10.5pt;margin-top:2mm">@if($d['advice'] ?? null){!! $row('পরামর্শ', $d['advice']) !!}@endif @if($d['return_on'] ?? null){!! $row('আবার আসবেন', $bn(date('d/m/Y', strtotime($d['return_on'])))) !!}@endif</table>
<div style="margin-top:18mm;text-align:right;font-size:9.5pt">_________________________<br><b>{{ $by->name }}</b><br>{{ $by->degrees }}<br>BMDC Reg. No. {{ $by->bmdc_no }}<br>{{ $bn($a->discharge_at->format('d/m/Y H:i')) }}</div>
