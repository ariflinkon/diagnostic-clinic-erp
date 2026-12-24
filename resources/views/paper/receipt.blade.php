@php
    $m = fn ($v) => \App\Domain\Money::show($v);
    $bn = fn ($v) => \App\Domain\Digits::bn((string) $v);
    $ways = ['cash' => 'নগদ', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'card' => 'কার্ড', 'bank' => 'ব্যাংক'];
@endphp
<style>body{font-size:8.6pt;color:#000} td{vertical-align:top;padding:0.6mm 0} .r{text-align:right} .line td{border-top:0.2mm dashed #000}</style>
<div style="text-align:center"><b style="font-size:12pt">{{ $org->name }}</b><br>{{ $bill->branch->address ?? $org->address }}@if($org->phone)<br>{{ $bn($org->phone) }}@endif</div>
@if($copy)<div style="text-align:center;font-weight:bold;border:0.3mm solid #000;margin:1mm 0">প্রতিলিপি</div>@endif
@if($bill->practice)<div style="text-align:center;font-weight:bold;border:0.3mm solid #000;margin:1mm 0">অনুশীলন, আসল রসিদ নয়</div>@endif
@if($org->is_demo)<div style="text-align:center">নমুনা, রোগীর কাজে নয়</div>@endif
<table width="100%" style="margin-top:1.5mm"><tr><td><b style="font-size:12pt">{{ $bill->no }}</b></td><td class="r">{{ $bn($bill->created_at->format('d/m/Y H:i')) }}</td></tr>
<tr><td colspan="2"><b>{{ $bill->patient->name }}</b>, {{ $bill->patient->age() }}{{ ['male' => ', পুরুষ', 'female' => ', নারী'][$bill->patient->sex] ?? '' }}<br>আইডি {{ $bill->patient->code }}</td></tr></table>
<table width="100%" style="border-collapse:collapse;margin-top:1mm">
@foreach($bill->lines as $l)
<tr @if($loop->first) class="line" @endif><td>{{ in_array($l->id, $secret, true) ? 'বিশেষ পরীক্ষা' : $l->name }}{{ $l->cancelled_at ? ' (বাতিল)' : '' }}</td><td class="r" style="white-space:nowrap">{{ $m($l->cancelled_at ? 0 : $l->price) }}</td></tr>
@endforeach
<tr class="line"><td>মোট</td><td class="r">{{ $m($bill->gross) }}</td></tr>
@if($bill->discount)<tr><td>ছাড় ({{ $bill->discount_reason }})</td><td class="r">−{{ $m($bill->discount) }}</td></tr>@endif
@foreach($bill->payments as $p)<tr><td>{{ $p->amount > 0 ? 'নেওয়া হয়েছে' : 'ফেরত' }}, {{ $ways[$p->method] ?? $p->method }}</td><td class="r">{{ $m(abs($p->amount)) }}</td></tr>@endforeach
<tr class="line"><td><b style="font-size:11pt">বাকি</b></td><td class="r"><b style="font-size:11pt">{{ $m($bill->due()) }}</b></td></tr>
</table>
@if($bill->promised_at)<div style="margin-top:1.5mm;border:0.3mm solid #000;padding:1mm;text-align:center">রিপোর্ট পাবেন<br><b style="font-size:11pt">{{ $bn($bill->promised_at->format('d/m/Y')) }}, {{ $bn($bill->promised_at->format('g:i')) }} {{ $bill->promised_at->hour < 12 ? 'সকাল' : ($bill->promised_at->hour < 16 ? 'দুপুর' : ($bill->promised_at->hour < 19 ? 'বিকেল' : 'রাত')) }}</b></div>@endif
@foreach($prep as $line)<div style="margin-top:1mm">• {{ $line }}</div>@endforeach
@if($org->setting('link') && ! $bill->practice)
<table width="100%" style="margin-top:1.5mm"><tr><td width="24mm"><barcode code="{{ route('patient.link', $bill->link_token) }}" type="QR" size="0.72" error="M" disableborder="1" /></td>
<td style="padding-left:2mm">রিপোর্ট ফোনে দেখতে QR স্ক্যান করুন। লাগবে ফোনের শেষ ৪ সংখ্যা ও এই কোড:<br><b style="font-size:13pt">{{ $bn($bill->receipt_code) }}</b></td></tr></table>@endif
<div style="margin-top:1mm;font-size:7.5pt">নিয়েছেন: {{ $bill->member->name }}। রিপোর্ট নিতে এই রসিদ আনুন।</div>
