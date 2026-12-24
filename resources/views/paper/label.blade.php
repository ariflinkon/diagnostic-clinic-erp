@php($p = $s->patient)
<div style="font-size:7pt;line-height:1.05"><b style="font-size:8pt">{{ mb_strimwidth($p->name, 0, 26, '…') }}</b><br>{{ $p->age($s->taken_at ?? now(), 'en') }} {{ $p->sex ? strtoupper($p->sex[0]) : '' }} &nbsp; {{ $p->code }} &nbsp; {{ $s->bill->no }}</div>
<div style="text-align:center;margin-top:0.6mm"><barcode code="{{ $s->barcode }}" type="C128C" size="0.86" height="0.62" /></div>
<table width="100%" style="font-size:6.4pt;line-height:1"><tr><td><b>{{ $s->barcode }}</b></td><td align="right">{{ now()->format('d/m H:i') }}</td></tr>
<tr><td colspan="2">{{ $s->tube ? (\App\Support\Catalogue::TUBES[$s->tube][0] ?? $s->tube) : ucfirst($s->specimen) }}: {{ mb_strimwidth($s->orders->where('state', '!=', 'cancelled')->map(fn ($o) => $o->test->secret ? 'SP' : strtoupper($o->test->code))->implode(' '), 0, 34, '…') }}{{ $s->orders->contains('urgent', true) ? '  URGENT' : '' }}</td></tr></table>
