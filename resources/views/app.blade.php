<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="csrf-token" content="{{ csrf_token() }}">
@php($brand = \App\Support\Brand::now())
<title inertia>{{ app()->getLocale() === 'en' ? $brand['title_en'] : $brand['title'] }}</title><link rel="icon" href="{{ $brand['pictures']['favicon'] ?? $brand['pictures']['icon'] ?? $brand['pictures']['mark'] }}"><link rel="apple-touch-icon" href="{{ $brand['pictures']['app'] ?? $brand['pictures']['icon'] ?? $brand['pictures']['mark'] }}"><meta name="theme-color" content="{{ $brand['colours']['main'] }}"><link rel="manifest" href="{{ url('app.webmanifest') }}">
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">try{var t=localStorage.getItem('theme');if(t&&t!=='auto')document.documentElement.dataset.theme=t}catch(e){}</script>
{{-- Here and not in the built CSS: the software lives in a folder of the site, and only the server knows which. --}}
<link rel="preload" href="{{ asset('fonts/anek-bangla.woff2') }}" as="font" type="font/woff2" crossorigin><style>@font-face{font-family:Anek;src:url('{{ asset('fonts/anek-bangla.woff2') }}') format('woff2');font-weight:100 800;font-display:swap}</style>
@if($brand['fonts_css'])<link rel="stylesheet" href="{{ $brand['fonts_css'] }}">@endif
@viteReactRefresh @vite(['resources/css/app.css', 'resources/js/app.tsx']) <style>{!! \App\Support\Brand::css() !!}</style> @inertiaHead</head><body>@inertia</body></html>
