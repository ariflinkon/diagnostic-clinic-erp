@extends('open.frame')
@php($bn = fn ($v) => \App\Domain\Digits::bn((string) $v))
@section('body')<main>
@if($r === null)<h1>এই কোডের কোনো রিপোর্ট নেই</h1><p>কাগজটি নিয়ে যে সেন্টারের নাম ছাপা, সেখানে যোগাযোগ করুন।</p>
@else<h1>{{ ! $r['intact'] ? 'যাচাই করা গেল না' : ['corrected' => 'সংশোধিত: এই কাগজটি আর চলবে না', 'withdrawn' => 'বাতিল: এই কাগজটি আর চলবে না'][$r['state']] ?? 'রিপোর্টটি আসল' }}</h1>
@if($r['state'] === 'corrected')<p class="note">এর নতুন সংস্করণ আছে। সেন্টার থেকে নতুনটি নিন।</p>@endif
@if($r['demo'])<p class="note">ডেমো: নমুনা, রোগীর কাজে নয়।</p>@endif
<section><div class="row"><span>প্রতিষ্ঠান</span><b>{{ $r['org'] }}</b></div><div class="row"><span>রিপোর্ট নম্বর</span><b>{{ $bn($r['no']) }}{{ $r['version'] > 1 ? ' (সংস্করণ '.$bn($r['version']).')' : '' }}</b></div><div class="row"><span>তারিখ</span><b>{{ $bn($r['at']->format('d/m/Y')) }}</b></div><div class="row"><span>রোগীর নামের আদ্যক্ষর</span><b>{{ $r['initials'] }}</b></div></section>
<p class="soft">কাগজের নম্বর, তারিখ ও আদ্যক্ষর মিলিয়ে দেখুন। ফল এখানে দেখানো হয় না।</p>@endif</main>@endsection
