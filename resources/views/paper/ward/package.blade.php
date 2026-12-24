<div style="font-size:16pt;font-weight:bold">{{ $p->name }}</div>
<div style="font-size:20pt;font-weight:bold;margin:2mm 0 4mm">{{ \App\Domain\Money::show($p->price) }}</div>
<div style="font-size:11pt"><b>যা আছে</b><br>{!! nl2br(e($p->includes)) !!}<br>থাকা: {{ $p->bed_days > 0 ? \App\Domain\Digits::bn((string) $p->bed_days).' রাত' : 'বেডের ভাড়া আলাদা' }}<br>ওষুধ: {{ $p->drugs ? 'ধরা আছে' : 'আলাদা' }}</div>
<div style="font-size:11pt;margin-top:5mm;border-top:0.3mm solid #221A1D;padding-top:3mm"><b>যা নেই, আলাদা দিতে হবে</b><br>{!! nl2br(e($p->excludes)) !!}</div>
<div style="font-size:8.5pt;margin-top:6mm">{{ \App\Domain\Digits::bn(now()->format('d/m/Y')) }} তারিখের দাম। অবস্থা বদলালে ডাক্তার আগে জানাবেন, খরচও আগে বলা হবে।</div>
