@php($p = $r['patient'])
@unless($pad)<div style="height:26mm">@include('paper.letterhead', ['org' => $r['org'], 'demo' => $r['demo'], 'logo' => $logo])</div>@endunless
<table width="100%" style="font-size:9pt;border-collapse:collapse;border-bottom:0.2mm solid #888"><tr>
<td width="46%" style="padding:1mm 0"><b style="font-size:12pt">{{ $p['name'] }}</b><br>{{ $p['age'] }}{{ $p['sex'] ? ' · '.ucfirst($p['sex']) : '' }}<br>Patient ID <b>{{ $p['code'] }}</b> · Bill {{ $r['bill'] }}</td>
<td width="36%" style="padding:1mm 0">@if($r['sample'])Specimen: {{ ucfirst($r['sample']['specimen']) }} ({{ $r['sample']['barcode'] }})<br>Collected: {{ $r['sample']['taken_at'] }}<br>Received: {{ $r['sample']['received_at'] }}<br>@endif Reported: {{ $r['approved_at'] }}</td>
<td align="right" style="padding:1mm 0">Report <b>{{ $r['no'] ?? '…' }}</b>@if(($r['version'] ?? 1) > 1)<br><b>{{ ($r['after_interim'] ?? false) ? 'FINAL' : 'CORRECTED' }}<br>version {{ $r['version'] }}</b>@endif @if($copy)<br><b>প্রতিলিপি</b>@endif</td></tr></table>
