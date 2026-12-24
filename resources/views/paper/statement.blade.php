@php($tk = fn ($p) => \App\Domain\Money::show($p))
<div style="font-size:15pt;font-weight:bold">মাসিক বিল: {{ $company->name }}</div>
<div style="font-size:10pt;margin-bottom:4mm">মাস {{ \App\Domain\Digits::bn(date('m/Y', strtotime("$month-01"))) }}@if($company->contact) · {{ $company->contact }}@endif</div>
<table width="100%" style="border-collapse:collapse;font-size:9.5pt"><thead><tr>@foreach(['তারিখ', 'বিল', 'নাম', 'টেস্ট', 'মোট', 'ছাড়', 'দিতে হবে', 'বাকি'] as $i => $h)<th style="border-bottom:0.3mm solid #221A1D;padding:1.2mm;text-align:{{ $i > 2 ? 'right' : 'left' }};font-weight:normal;color:#444">{{ $h }}</th>@endforeach</tr></thead><tbody>
@foreach($bills as $b)<tr>@foreach([\App\Domain\Digits::bn($b->day->format('d/m')), $b->no, $b->patient->name.($b->staff_no ? " ($b->staff_no)" : ''), \App\Domain\Digits::bn((string) $b->tests), $tk($b->gross), $tk($b->discount), $tk($b->net), $tk($b->due())] as $i => $x)<td style="border-bottom:0.1mm solid #C9C5C7;padding:1.2mm;text-align:{{ $i > 2 ? 'right' : 'left' }}">{{ $x }}</td>@endforeach</tr>@endforeach
</tbody></table>
<table width="100%" style="margin-top:5mm;font-size:11pt"><tr><td>এই মাসের বিল</td><td align="right"><b>{{ $tk($bills->sum('net')) }}</b></td></tr><tr><td>আজ পর্যন্ত মোট বাকি</td><td align="right"><b style="font-size:14pt">{{ $tk($due) }}</b></td></tr></table>
<div style="margin-top:22mm;font-size:9.5pt">_________________________<br>কর্তৃপক্ষের সই</div>
