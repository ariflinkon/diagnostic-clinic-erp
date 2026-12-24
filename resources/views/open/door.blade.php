@extends('open.frame')
@php($bn = fn ($v) => \App\Domain\Digits::bn((string) $v))
@section('body')<header><b>{{ $org->name }}</b><span>বিল {{ $bill->no }}</span></header><main><h1>রিপোর্ট দেখতে দুটি জিনিস লিখুন</h1>
@if(session('wrong'))<p class="note" role="alert">মেলেনি। রসিদ দেখে আবার লিখুন। আর {{ $bn($left) }} বার চেষ্টা করা যাবে।</p>@endif
<form method="post" action="{{ route('patient.open', $token) }}">@csrf
@if($phone)<label>আপনার ফোন নম্বরের শেষ ৪ সংখ্যা<input name="last4" inputmode="numeric" maxlength="4" autocomplete="off" required autofocus></label>@endif
<label>রসিদে ছাপা ৬ সংখ্যার কোড<input name="code" inputmode="numeric" maxlength="6" autocomplete="off" required></label><button>রিপোর্ট খুলুন</button></form></main>@endsection
