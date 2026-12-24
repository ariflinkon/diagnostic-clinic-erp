<div style="font-size:15pt;font-weight:bold">{{ $title }}</div>
<div style="font-size:10.5pt;margin:2mm 0 4mm"><b>{{ $a->patient->name }}</b>, {{ $a->patient->age() }} · {{ $a->no }} · ডাক্তার: {{ $a->doctor->name }}</div>
<div style="font-size:11pt;line-height:1.7">{!! nl2br(e($text)) !!}</div>
<table width="100%" style="margin-top:20mm;font-size:10pt"><tr><td width="50%">_________________________<br>রোগী বা অভিভাবক: {{ $a->guardian }}<br>সম্পর্ক: ______________</td><td align="right">_________________________<br>সাক্ষী<br>তারিখ ও সময়: ______________</td></tr></table>
