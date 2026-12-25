@php($brand = \App\Support\Brand::now())
<!doctype html>
<html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer"><title>{{ $title ?? $brand['title'] }}</title>
<link rel="icon" href="{{ $brand['pictures']['favicon'] ?? $brand['pictures']['icon'] ?? $brand['pictures']['mark'] }}">
@if($brand['fonts_css'])<link rel="stylesheet" href="{{ $brand['fonts_css'] }}">@endif
<style>
@font-face{font-family:Anek;src:url('{{ asset('fonts/anek-bangla.woff2') }}') format('woff2');font-weight:100 800;font-display:swap}
:root{--wine:#6B1737;--on:#fff;--eosin:#F7C9D3;--ground:#F4F5F7;--sheet:#fff;--ink:#221A1D;--soft:#5E5459;--line:#DDD8DA;--low:#1D5C96;--high:#8F4700;--critical:#C4170C;--shade:#DCD9DB}
@media(prefers-color-scheme:dark){:root{--wine:#F2A9BA;--on:#000;--eosin:#4A2230;--ground:#16171A;--sheet:#212327;--ink:#ECE9EA;--soft:#B5AEB1;--line:#3A3C42;--low:#8FC1F0;--high:#FFB36B;--critical:#FF8A7D;--shade:#4A4C52}}
*{box-sizing:border-box}body{margin:0;background:var(--ground);color:var(--ink);font:400 18px/1.5 var(--own-font,Anek),Anek,sans-serif}
header{background:var(--eosin);padding:14px 16px}header b{font-size:24px;line-height:1.25;display:block}header span{color:var(--soft);font-size:15px}
main{max-width:560px;margin:0 auto;padding:16px}h1{font-size:24px;line-height:1.3;margin:8px 0 12px;font-weight:650}p{margin:0 0 12px}
label{display:block;margin:0 0 14px;font-size:15px}input{display:block;width:100%;height:52px;margin-top:4px;padding:0 14px;border:1.5px solid var(--soft);background:var(--sheet);color:var(--ink);font:600 24px var(--own-font,Anek),Anek;letter-spacing:.12em;border-radius:4px}
input:focus-visible,button:focus-visible,a:focus-visible{outline:3px solid var(--wine);outline-offset:2px}
button,.go{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:0 22px;border:0;border-radius:4px;background:var(--wine);color:var(--on);font:600 18px var(--own-font,Anek),Anek;text-decoration:none;cursor:pointer}
.note{border-left:4px solid var(--wine);padding:4px 0 4px 12px;margin:0 0 16px}.soft{color:var(--soft);font-size:15px}
section{background:var(--sheet);border-top:2px solid var(--ink);padding:12px 14px;margin:0 0 16px}section h2{font-size:18px;margin:0;font-weight:650}
.row{display:grid;grid-template-columns:1fr auto;gap:0 12px;padding:9px 0;border-bottom:1px solid var(--line)}.row b{font-size:18px;font-feature-settings:"tnum"}.row svg{grid-column:1/-1;width:100%;height:14px}.row .soft{font-size:13px}
.L{color:var(--low)}.H{color:var(--high)}.X{background:var(--critical);color:var(--sheet);padding:0 6px}
{!! \App\Support\Brand::css(false) !!}</style>@stack('head')</head><body>@yield('body')</body></html>
