@extends('open.frame')
@php
    $bn = fn ($v) => \App\Domain\Digits::bn((string) $v);
    $say = ['L' => '↓ L কম', 'H' => '↑ H বেশি', 'LL' => '↓↓ খুব কম', 'HH' => '↑↑ খুব বেশি', 'A' => 'মাত্রার বাইরে'];
@endphp
@section('body')<header><b>{{ $org->name }}</b><span>বিল {{ $bill->no }} · {{ $bill->patient->name }}@if($org->phone) · {{ $bn($org->phone) }}@endif</span></header><main>
<h1>{{ collect($rows)->every(fn ($r) => $r['state'] !== 'waiting') ? 'আপনার রিপোর্ট' : 'কিছু রিপোর্ট এখনো তৈরি হচ্ছে' }}</h1>
<p class="note">রিপোর্টটি আপনার ডাক্তারকে দেখান। মাত্রার বাইরে মানেই অসুখ নয়, আবার ভেতরে মানেই সব ঠিক, তা-ও নয়। সিদ্ধান্ত ডাক্তার নেবেন।</p>
@if($bill->due() > 0)<p>বাকি আছে <b>{{ \App\Domain\Money::show($bill->due()) }}</b></p>@endif
@foreach($rows as $row)<section><h2>{{ $row['name'] }}</h2>
@if($row['state'] === 'desk')<p class="soft">এটি শুধু কাউন্টার থেকে, আপনার পরিচয় মিলিয়ে দেওয়া হয়।</p>
@elseif($row['state'] === 'waiting')<p class="soft">তৈরি হচ্ছে।@if($bill->promised_at) পাওয়ার কথা {{ $bn($bill->promised_at->format('d/m, g:i')) }}।@endif</p>
@elseif($row['state'] === 'signing')<p class="soft">তৈরি হয়েছে, সই করা কপি এখনো এখানে তোলা হয়নি। কাউন্টার থেকে নিতে পারেন।</p>
@else @if($row['version'] > 1)<p class="soft">এটি সংশোধিত রিপোর্ট, সংস্করণ {{ $bn($row['version']) }}।</p>@endif
@foreach($row['rows'] as $v)<div class="row"><span>{{ $v['name'] }}</span><span><b class="{{ in_array($v['flag'], ['LL', 'HH']) ? 'X' : $v['flag'] }}">{{ $v['value'] }}</b> <span class="soft">{{ $v['unit'] }}</span></span>
@if(isset($say[$v['flag']]))<span class="{{ in_array($v['flag'], ['LL', 'L']) ? 'L' : 'H' }} soft">{{ $say[$v['flag']] }}</span>@elseif($v['flag'] === 'none' && $v['kind'] === 'number')<span class="soft">মাত্রা বসানো নেই</span>@endif {!! \App\Services\Paper::line($v, 320) !!}</div>@endforeach
<p style="margin:12px 0 0"><a class="go" href="{{ route('patient.file', [$token, $row['id']]) }}">সই করা কাগজ দেখুন</a></p>@endif</section>@endforeach
<p class="soft">এই লিংক {{ $bn($bill->link_until->format('d/m/Y')) }} পর্যন্ত খোলা থাকবে।</p></main>@endsection
