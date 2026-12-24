@extends('open.frame')
@php($bn = fn ($v) => \App\Domain\Digits::bn((string) $v))
@php($days = ['', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহস্পতি', 'শুক্র', 'শনি', 'রবি'])
@push('head')<style>.d{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:var(--line);margin:8px 0 14px}.d label{margin:0;position:relative}.d input{position:absolute;opacity:0;height:100%;margin:0}.d span{display:block;background:var(--sheet);padding:10px;min-height:52px;text-align:center;font-size:15px}.d input:checked+span{background:var(--eosin);font-weight:650}.d input:focus-visible+span{outline:3px solid var(--wine);outline-offset:-3px}.t{letter-spacing:0;font-size:18px;font-weight:450}</style>@endpush
@section('body')<header><b>{{ $org->name }}</b><span>{{ $org->address }}@if($org->phone) · {{ $org->phone }}@endif</span></header><main><h1>ডাক্তারের সিরিয়াল নিন</h1>
@if(session('wrong') || $errors->any())<p class="note" role="alert">{{ session('wrong') ?? 'সব ঘর ঠিকমতো পূরণ করুন।' }}</p>@endif
@forelse($doctors as $d)<section><h2>{{ $d['name'] }}</h2><p class="soft">{{ implode(' · ', array_filter([$d['degrees'], $d['speciality']])) }}@if($d['fee']) · নতুন রোগীর ফি {{ \App\Domain\Money::show($d['fee']) }}@endif</p>
@if($d['days'])<details @if(old('doctor') == $d['id'] || count($doctors) === 1) open @endif><summary class="go" style="list-style:none">সিরিয়াল নিন</summary>
<form method="post" action="{{ route('serial.book', $key) }}" style="margin-top:12px">@csrf<input type="hidden" name="doctor" value="{{ $d['id'] }}"><input type="hidden" name="uuid" value="{{ Str::uuid() }}">
<div class="d">@foreach($d['days'] as $day => $on)<label><input type="radio" name="day" value="{{ $day }}" required @checked(old('day') === $day)><span>{{ $days[date('N', strtotime($day))] }} {{ $bn(date('d/m', strtotime($day))) }}<br>{{ $bn($on['from']) }}–{{ $bn($on['to']) }}</span></label>@endforeach</div>
<label>রোগীর নাম<input class="t" name="name" maxlength="80" value="{{ old('name') }}" required></label><label>ফোন<input class="t" name="phone" inputmode="tel" value="{{ old('phone') }}" required></label><label>বয়স<input class="t" name="age" inputmode="numeric" value="{{ old('age') }}"></label><button>সিরিয়াল নিশ্চিত করুন</button></form></details>
@else<p>সামনের দুই সপ্তাহে ফাঁকা সিরিয়াল নেই। কাউন্টারে ফোন করুন।</p>@endif</section>
@empty<p>অনলাইনে সিরিয়াল এখন বন্ধ। কাউন্টারে ফোন করুন।</p>@endforelse</main>@endsection
