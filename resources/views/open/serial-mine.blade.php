@extends('open.frame')
@php($bn = fn ($v) => \App\Domain\Digits::bn((string) $v))
@push('head')@if($s->day->isToday())<meta http-equiv="refresh" content="60">@endif @endpush
@section('body')<header><b>{{ $org->name }}</b><span>{{ $s->doctor->member->name }} · {{ $bn($s->day->format('d/m/Y')) }}</span></header><main>
@if($s->state === 'cancelled')<h1>সিরিয়ালটি বাতিল হয়েছে</h1>
@else<p class="soft" style="margin:12px 0 0">আপনার সিরিয়াল</p><p style="font-size:40px;font-weight:700;line-height:1.2">{{ $bn($s->no) }}</p>
<section><div class="row"><span>এখন চলছে</span><b>{{ $now ? $bn($now) : 'শুরু হয়নি' }}</b></div>@if($expected)<div class="row"><span>আনুমানিক ডাকার সময়</span><b>{{ $bn(\Carbon\CarbonImmutable::parse($expected)->setTimezone(config('app.timezone'))->format('h:i')) }}</b></div>@endif
@if($s->doctor->late_on?->isSameDay($s->day) && $s->doctor->late_minutes)<p style="margin:12px 0 0">ডাক্তার আজ {{ $bn($s->doctor->late_minutes) }} মিনিট দেরিতে বসবেন।</p>@endif</section>
<p>১৫ মিনিট আগে এসে কাউন্টারে নম্বরটি বলুন। এই পাতার ঠিকানা রেখে দিন।</p>
@if($s->state === 'taken' && ! $s->bill_id)<form method="post" action="{{ route('serial.cancel', $token) }}">@csrf<button style="background:none;color:var(--ink);border:1.5px solid var(--soft)">আসতে পারব না, বাতিল করুন</button></form>@endif @endif</main>@endsection
