@extends('open.frame')
@push('head')<style>body{background:#16171A;color:#ECE9EA;height:100vh;overflow:hidden;display:flex;flex-direction:column}header{background:#4A2230;padding:2vh 3vw}header b{font-size:4vh}#lines{flex:1;display:grid;grid-auto-flow:column;grid-auto-columns:1fr}
.l{padding:3vh 3vw;border-left:1px solid #3A3C42}.l h2{font-size:4.5vh;margin:0;font-weight:600}.now{font-size:28vh;line-height:1;font-weight:700;color:#F2A9BA;font-feature-settings:"tnum"}.new{animation:f .2s 4 alternate}@keyframes f{to{opacity:.25}}@media(prefers-reduced-motion:reduce){.new{animation:none}}.next{font-size:5vh;color:#B5AEB1;font-feature-settings:"tnum"}#off{position:fixed;right:2vw;top:2.4vh;font-size:3vh}#on{position:fixed;right:2vw;bottom:2vh}</style>@endpush
@section('body')<header><b>{{ $org->name }}</b></header><div id="lines"></div><div id="off" hidden>ইন্টারনেট নেই</div><button id="on">শব্দ চালু করুন</button>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
const first=@json($lines),url=@json(route('tv.data', $key)),sounds=@json($sounds),base=@json(route('tv.sound', [$key, 'NAME']));
const bn=n=>String(n).replace(/\d/g,d=>'০১২৩৪৫৬৭৮৯'[d]);let last={},audio=null;
async function play(names){for(const n of names){if(!sounds.includes(n))continue;await new Promise(r=>{const a=new Audio(base.replace('NAME',n));a.onended=a.onerror=r;a.play().catch(r)})}}
function bell(){if(!audio)return;const t=audio.currentTime;[659,523].forEach((f,i)=>{const o=audio.createOscillator(),g=audio.createGain();o.frequency.value=f;g.gain.setValueAtTime(.25,t+i*.35);g.gain.exponentialRampToValueAtTime(.001,t+i*.35+.6);o.connect(g).connect(audio.destination);o.start(t+i*.35);o.stop(t+i*.35+.6)})}
function draw(ls){const box=document.getElementById('lines');box.replaceChildren(...(ls.length?ls:[{name:'আজ এখনো কোনো টোকেন নেই',next:[]}]).map(l=>{const d=document.createElement('div');d.className='l';const h=document.createElement('h2');h.textContent=l.name;const n=document.createElement('div');n.className='now';n.textContent=l.now?bn(l.now):(l.key?'—':'');
if(l.now&&last[l.key]!==undefined&&last[l.key]!==l.called_at){n.classList.add('new');bell();setTimeout(()=>play(['token',...String(l.now).split(''),l.key]),900)}last[l.key]=l.called_at??null;const x=document.createElement('div');x.className='next';x.textContent=l.next.length?'এরপর '+l.next.map(bn).join('  '):'';d.append(h,n,x);return d}))}
draw(first);document.getElementById('on').onclick=e=>{audio=new AudioContext();bell();e.target.remove()};
setInterval(()=>fetch(url).then(r=>r.json()).then(d=>{document.getElementById('off').hidden=true;draw(d)}).catch(()=>document.getElementById('off').hidden=false),5000);
</script>@endsection
