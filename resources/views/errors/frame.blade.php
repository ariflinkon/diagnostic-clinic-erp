{{-- Asks no database: it is shown when the database is away too. --}}
<!doctype html>
<html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="referrer" content="no-referrer"><title>@yield('head')</title>
<link rel="icon" href="{{ asset('mark.svg') }}">
<style>
@font-face{font-family:Anek;src:url('{{ asset('fonts/anek-bangla.woff2') }}') format('woff2');font-weight:100 800;font-display:swap}
:root{--wine:#6B1737;--on:#fff;--eosin:#F7C9D3;--ground:#F4F5F7;--ink:#221A1D}
@media(prefers-color-scheme:dark){:root{--wine:#F2A9BA;--on:#000;--eosin:#4A2230;--ground:#16171A;--ink:#ECE9EA}}
body{margin:0;min-height:100vh;display:grid;grid-template-rows:minmax(72px,22vh) 1fr;background:var(--ground);color:var(--ink);font:400 18px/1.55 Anek,sans-serif}
body::before{content:"";background:var(--eosin)}main{max-width:34rem;padding:28px 24px;margin-left:clamp(0px,8vw,120px)}h1{font-size:24px;line-height:1.3;margin:0 0 8px;font-weight:650}p{margin:0 0 20px}
a{display:inline-flex;align-items:center;min-height:52px;padding:0 22px;border-radius:4px;background:var(--wine);color:var(--on);font-weight:600;text-decoration:none}a:focus-visible{outline:3px solid var(--ink);outline-offset:2px}
</style></head><body><main><h1>@yield('head')</h1><p>@yield('text')</p><a href="{{ url('/') }}">শুরুর পাতা</a></main></body></html>
