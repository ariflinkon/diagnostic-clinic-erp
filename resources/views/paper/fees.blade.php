<div style="font-size:18pt;font-weight:bold;text-align:center">পরীক্ষার ফি</div>
<div style="font-size:9pt;text-align:center;margin-bottom:4mm">{{ \App\Domain\Digits::bn($day->format('d/m/Y')) }} তারিখের দর</div>
@foreach($groups as $name => $rows)
<table width="100%" style="border-collapse:collapse;font-size:11pt;margin-bottom:5mm" autosize="1"><thead><tr><th align="left" style="font-size:13pt;border-bottom:0.4mm solid #221A1D;padding:1.5mm 0">{{ $name }}</th><th align="right" style="border-bottom:0.4mm solid #221A1D">টাকা</th></tr></thead><tbody>@foreach($rows as $r)<tr><td style="border-bottom:0.1mm solid #C9C5C7;padding:1.3mm 0">{{ $r['name'] }}</td><td align="right" style="border-bottom:0.1mm solid #C9C5C7">{{ \App\Domain\Money::show($r['price']) }}</td></tr>@endforeach</tbody></table>
@endforeach
