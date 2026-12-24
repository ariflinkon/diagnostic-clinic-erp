import { router, usePage } from '@inertiajs/react';
import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';
import { api, useLoad } from '../lib/api';
import { clock, day, digits, en, money, t, url, useMay, useShared } from '../lib/base';
import { cover, picture } from '../lib/cover';
import { GUIDES } from '../lib/guides';
import { known, listen, useKeys } from '../lib/keys';
import { answer, load, send, useOffline, wipe, watch, waiting } from '../lib/offline';
import { Icon } from './icon';
import { SamplePath, type Way } from './path';
import { Things } from './things';
import { Dialog, fail, Form, Notices, SetPin, State, tell, useBusy } from './ui';

type Found = { id: number; no: string; patient: { name: string; age: string; phone: string | null }; due: number; day: string; promised_at: string | null; tests: ({ id: number; name: string } & Way)[] };

/** "Where is my report?" The answer in one line. */
function Find({ close }: { close: () => void }) {
    const [q, set] = useState(''), [ask, go] = useState('');
    useEffect(() => { const n = setTimeout(() => go(q.trim()), 200); return () => clearTimeout(n); }, [q]);
    const found = useLoad<Found[]>(ask.length > 1 ? 'find?q=' + encodeURIComponent(ask) : null);
    return (
        <Dialog wide title={t('রিপোর্ট কোথায় আছে', 'Where is the report')} close={close}>
            <input className="in text-l" autoFocus value={q} onChange={(e) => set(e.target.value)} aria-label={t('খুঁজুন', 'Search')} placeholder={t('বিল নম্বর, ফোন, নাম, বা লেবেল স্ক্যান', 'Bill number, phone, name, or scan a label')} />
            {ask.length > 1 && <State of={found} empty={t('এই নামে বা নম্বরে কিছু নেই। বানান দেখে আবার লিখুন।', 'Nothing here. Check the spelling.')} icon="receipt" />}
            {found.data?.map((b) => (
                <section key={b.id} className="mt-4 border-t border-line pt-3">
                    <div className="mb-2 flex flex-wrap items-baseline gap-x-4"><strong className="num text-l">{b.no}</strong><span>{b.patient.name}, {b.patient.age}</span><span className="num text-soft">{day(b.day)}</span>{b.due > 0 && <strong className="num">{t('বাকি', 'Due')} {money(b.due)}</strong>}</div>
                    {b.tests.map((x) => <div key={x.id} className="mb-3 grid gap-1 md:grid-cols-[180px_1fr]"><span className="font-semibold">{x.name}</span><SamplePath way={x} /></div>)}
                </section>
            ))}
        </Dialog>
    );
}

function Help({ close, take }: { close: () => void; take: () => void }) {
    const keys = known(), { desks, support } = useShared().work, { url: here } = usePage(), guides = desks.filter((d) => GUIDES[d.key]);
    return (
        <Dialog title={t('সাহায্য', 'Help')} close={close}>
            {guides.length > 0 && <><h3 className="mb-1 font-semibold">{t('২ মিনিটে শিখুন', 'Learn in two minutes')}</h3><p className="mb-4">{guides.map((d) => <a key={d.key} className="mr-4 inline-block py-1 underline" href={url('learn/' + d.key)}>{t(d.name, d.name_en)}</a>)}</p></>}
            {support && <><h3 className="mb-1 font-semibold">{t('আটকে গেছেন?', 'Stuck?')}</h3><p className="mb-2">{t('পাতার ছবি পাঠালে তাড়াতাড়ি বোঝা যায়। ছবিতে নাম, ফোন, ফল আর টাকার ওপর কালো ঢাকা পড়ে।', 'A picture of the page helps. Names, phones, results and sums are blacked out on it.')}</p>
                <div className="mb-5 flex flex-wrap gap-2"><button type="button" className="do" onClick={take}><Icon name="scan" />{t('ঢাকা ছবি তুলুন', 'Take a covered picture')}</button><a className="can" target="_blank" rel="noreferrer" href={`https://wa.me/${support}?text=${encodeURIComponent(t('সাহায্য দরকার। পাতা: ', 'I need help. Page: ') + here.split(/[?#]/)[0])}`}><Icon name="whatsapp-logo" />{t('WhatsApp-এ লিখুন', 'Write on WhatsApp')}</a></div></>}
            <h3 className="mb-1 font-semibold">{t('কীবোর্ডে কাজ', 'Working with the keyboard')}</h3>
            <table className="w-full"><tbody>{Object.entries(keys).filter(([, label]) => label).map(([k, label]) => <tr key={k} className="border-b border-line"><td className="w-36 py-2"><span className="key">{k === ' ' ? 'Space' : k}</span></td><td>{label}</td></tr>)}</tbody></table>
        </Dialog>
    );
}

/** The page under black boxes, then a picture of it that the person looks at before sending. */
function Covered({ close }: { close: () => void }) {
    const [shot, set] = useState<Blob | null>(null), [by, setBy] = useState(false), [busy, run] = useBusy(), off = useRef<() => void>(undefined), { support } = useShared().work;
    const src = useMemo(() => shot && URL.createObjectURL(shot), [shot]);
    useEffect(() => () => { src && URL.revokeObjectURL(src); }, [src]);
    useEffect(() => { off.current = cover(); return () => off.current?.(); }, []);
    const take = () => run(async () => { const p = await picture().catch(() => null); if (!p) return setBy(true); off.current?.(); set(p); await navigator.clipboard?.write([new ClipboardItem({ 'image/png': p })]).then(() => tell(t('ছবি কপি হয়েছে।', 'The picture is copied.'))).catch(() => {}); });
    if (shot && src) return (
        <Dialog wide title={t('ছবিটি দেখে নিন', 'Look at the picture')} close={close}>
            <img src={src} alt={t('ঢাকা ছবি', 'The covered picture')} className="mb-3 w-full border border-line" />
            <p className="mb-3">{t('কোনো রোগীর নাম বা ফল দেখা গেলে পাঠাবেন না। WhatsApp খুলে Ctrl+V চাপলে ছবিটি বসবে।', 'Do not send it if a name or result can be read. Open WhatsApp and press Ctrl+V to paste it.')}</p>
            <div className="flex flex-wrap gap-2"><a className="do" target="_blank" rel="noreferrer" href={`https://wa.me/${support}`}><Icon name="whatsapp-logo" />{t('WhatsApp খুলুন', 'Open WhatsApp')}</a><a className="can" href={src} download="help.png"><Icon name="download-simple" />{t('ছবি নামান', 'Download')}</a></div>
        </Dialog>
    );
    return (
        <div data-cover className="flex flex-wrap items-center gap-3 border-t-4 border-wine bg-sheet px-4 py-2" role="status">
            <p className="flex-1">{by ? t('এই ব্রাউজারে বোতামে ছবি ওঠে না। Windows, Shift আর S একসঙ্গে চেপে ছবি তুলুন, তারপর "শেষ" চাপুন।', 'This browser cannot take it. Press Windows, Shift and S together, then "Done".') : t('কালো অংশ ছবিতে পড়া যাবে না। এই পাতাটিই বেছে নিন।', 'What is black cannot be read on the picture. Choose this very tab.')}</p>
            {!by && <button className="do" disabled={busy} onClick={take}><Icon name="scan" />{t('ছবি তুলুন', 'Take it')}</button>}<button className="can" onClick={close}>{t('শেষ', 'Done')}</button>
        </div>
    );
}

/** Stands in front of everything until the right person gives the PIN. On a paired counter somebody else can take over. */
function Lock({ open }: { open: () => void }) {
    const { me } = useShared().work, people = useLoad<{ id: number; name: string }[]>('people'), [who, setWho] = useState(me.id), [pin, set] = useState(''), [busy, run] = useBusy();
    const go = (p: string) => run(async () => {
        try { const r = await api('enter', { member: who, pin: p }); if (who !== me.id) location.href = url('desk/' + r.desk); else open(); } finally { set(''); }
    });
    return (
        <div className="fixed inset-0 z-40 grid place-items-center bg-ground" role="dialog" aria-modal="true" aria-label={t('তালা দেওয়া', 'Locked')}>
            <div className="w-80 border-t-4 border-wine bg-sheet p-6">
                <h1 className="mb-1 text-xl leading-8">{t('তালা দেওয়া আছে', 'Locked')}</h1><p className="mb-4 text-soft">{t('নিজের PIN দিলে যেখানে ছিলেন সেখানেই ফিরবেন।', 'Your PIN brings you back to where you were.')}</p>
                {(people.data?.length ?? 0) > 1 && <div className="mb-3 max-h-48 overflow-auto border border-line">{people.data!.map((p) => <button key={p.id} type="button" className={`row ${p.id === who ? 'pick' : ''}`} onClick={() => setWho(p.id)}><Icon name="user" />{p.name}</button>)}</div>}
                <Form go={() => go(pin)}><input aria-label="PIN" autoFocus className="in num text-xl tracking-[.5em]" type="password" inputMode="numeric" maxLength={6} autoComplete="off" value={pin} disabled={busy} onChange={(e) => { const v = en(e.target.value).replace(/\D/g, ''); set(v); v.length === 6 && go(v); }} /></Form>
            </div>
        </div>
    );
}

/** One's own work day. Nobody presses it for somebody else. */
function Here() {
    const got = useLoad<{ in: string | null; out: string | null }>('money/here'), [busy, run] = useBusy(), d = got.data;
    if (!d) return null;
    return <button className="can" disabled={busy || !!d.out} onClick={() => run(async () => got.set(await api('money/here', {})))}><Icon name="clock" />{!d.in ? t('কাজ শুরু', 'Start work') : <span className="num">{!d.out && t('কাজ শেষ', 'End work') + ' · '}{t('শুরু', 'from')} {clock(d.in)}{d.out && `, ${t('শেষ', 'until')} ${clock(d.out)}`}</span>}</button>;
}

function Waiting({ close }: { close: () => void }) {
    const { jobs, running } = useOffline();
    return (
        <Dialog wide title={t('পাঠানো বাকি', 'Not sent yet')} close={close}>
            {jobs.length === 0 && <p>{t('সব কাজ সার্ভারে পৌঁছেছে।', 'Everything has reached the server.')}</p>}
            {jobs.map((j) => (
                <div key={j.id} className="border-b border-line py-3">
                    <div className="flex items-center gap-3"><Icon name={j.state === 'ask' ? 'warning' : 'clock'} /><span className="flex-1">{j.label}</span></div>
                    {j.ask && (
                        <div className="note mt-2">
                            <p>{j.ask.message}</p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {j.ask.reason === 'ALIKE' && (j.ask.data.patients ?? []).map((p: any) => <button key={p.id} className="can" onClick={() => answer(j.id, { patient_id: p.id, patient: undefined }).then(() => send())}>{t('ইনিই', 'This one')}: {p.name}, {p.age}</button>)}
                                {j.ask.reason === 'ALIKE' && <button className="can" onClick={() => answer(j.id, { patient: { ...j.body.patient, new_for_sure: true } }).then(() => send())}>{t('নতুন রোগী', 'A new patient')}</button>}
                                {j.ask.reason === 'PRICE_CHANGED' && <button className="can" onClick={() => answer(j.id, { expected_net: undefined }).then(() => send())}>{t(`নতুন অঙ্ক ${money(j.ask.data.net)} ঠিক আছে`, `Accept ${money(j.ask.data.net)}`)}</button>}
                                <button className="can" onClick={() => answer(j.id, {}).then(() => send())}>{t('আবার পাঠান', 'Send again')}</button>
                                {j.path !== 'bills' && <button className="can" onClick={() => answer(j.id, null)}>{t('এটি বাদ দিন', 'Drop this one')}</button>}
                            </div>
                        </div>
                    )}
                </div>
            ))}
            <button className="do mt-4" disabled={running || !jobs.length} onClick={() => send()}><Icon name="cloud-arrow-up" />{t('এখন পাঠান', 'Send now')}</button>
        </Dialog>
    );
}

export function theme(next?: string) {
    if (next) { localStorage.setItem('theme', next); if (next === 'auto') delete document.documentElement.dataset.theme; else document.documentElement.dataset.theme = next; }
    return localStorage.getItem('theme') ?? 'auto';
}

/** What the demonstration is, and on a server that is open to everybody also the way to its other people. */
function DemoLine() {
    const { org } = useShared().work, lab = org.kind !== 'chamber', people = WALK.filter(([, , , needs]) => needs === '' || (needs === 'lab' ? lab : org.kind === 'both'));
    return (
        <div className="flex flex-wrap items-center justify-center gap-x-4 bg-ink px-3 py-0.5 text-center text-s text-sheet">
            <span>{t('ডেমো প্রতিষ্ঠান। সব তথ্য বানানো, মাত্রাগুলো নমুনা, রোগীর কাজে নয়।', 'Demo. All data is invented; ranges are samples, not for patients.')}</span>
            {org.walk && <><span>{t('এখানে আসল রোগীর তথ্য লিখবেন না। দিনে তিনবার সব মুছে নতুন হয়।', 'Never type a real patient here. Everything is wiped three times a day.')} PIN <strong className="num">{org.walk}</strong></span>
                <select className="min-h-8 border border-soft bg-ink px-2 text-sheet" aria-label={t('অন্য ভূমিকায় দেখুন', 'See it as somebody else')} value="" onChange={(e) => location.assign(url('demo/' + e.target.value))}>
                    <option value="">{t('অন্য ভূমিকায় দেখুন', 'See it as somebody else')}</option>
                    <optgroup label={org.name}>{people.map(([role, bn, en]) => <option key={role} value={`${role}?kind=${org.kind}`}>{t(bn, en)}</option>)}</optgroup>
                    <optgroup label={t('অন্য প্রতিষ্ঠান', 'Another place')}>{PLACES.filter(([kind]) => kind !== org.kind).map(([kind, bn, en]) => <option key={kind} value={`owner?kind=${kind}`}>{t(bn, en)}</option>)}</optgroup>
                </select></>}
        </div>
    );
}
const WALK: [string, string, string, '' | 'lab' | 'both'][] = [['owner', 'মালিক', 'Owner', ''], ['reception', 'রিসেপশন', 'Reception', ''], ['technologist', 'ল্যাব টেকনোলজিস্ট', 'Laboratory', 'lab'], ['signer', 'প্যাথলজিস্ট', 'Pathologist', 'lab'], ['radiologist', 'রেডিওলজিস্ট', 'Radiologist', 'lab'], ['doctor', 'ডাক্তার', 'Doctor', ''], ['nurse', 'নার্স', 'Nurse', 'both'], ['accountant', 'হিসাবরক্ষক', 'Accountant', ''], ['store', 'স্টোর', 'Store', '']];
const PLACES: [string, string, string][] = [['chamber', 'ডাক্তারের চেম্বার', 'A chamber'], ['diagnostic', 'ডায়াগনস্টিক সেন্টার', 'A diagnostic centre'], ['both', 'ডায়াগনস্টিক ও ক্লিনিক', 'A diagnostic centre with a clinic']];

export function Shell({ desk, children, title, right }: { desk?: string; children: ReactNode; title?: string; right?: ReactNode }) {
    const { brand, work, locale, locked } = useShared(), may = useMay();
    const [open, set] = useState<'find' | 'help' | 'waiting' | 'pin' | 'me' | 'wrong' | 'cover' | null>(null), [shut, setShut] = useState(locked), [mode, setMode] = useState(theme);
    const net = useOffline(), last = useRef(Date.now());
    const lock = () => { work.me.has_pin ? api('lock', {}).then((r) => r.locked && setShut(true)).catch(fail) : set('pin'); };
    useEffect(() => { void load(work.org.id).then(() => send()); const a = listen(), b = watch(); const l = () => setShut(true); addEventListener('locked', l); return () => { a(); b(); removeEventListener('locked', l); }; }, [work.org.id]);
    useEffect(() => {
        const touch = () => (last.current = Date.now());
        const timer = setInterval(() => { if (!shut && work.me.has_pin && Date.now() - last.current > work.org.lock_minutes * 60000) lock(); }, 10000);
        ['pointerdown', 'keydown', 'pointermove'].forEach((n) => addEventListener(n, touch, { passive: true }));
        return () => { clearInterval(timer); ['pointerdown', 'keydown', 'pointermove'].forEach((n) => removeEventListener(n, touch)); };
    }, [shut]);
    const move = (i: number) => work.desks[i] && router.visit(url('desk/' + work.desks[i].key));
    useKeys({
        '?': [t('সাহায্য', 'Help'), () => set('help')], F1: [t('সাহায্য, লেখার ঘরে থাকলেও', 'Help, also while typing'), () => set('help')], '/': [t('রিপোর্ট কোথায় আছে খুঁজুন', 'Find a report'), () => may('bill.view') && set('find')], F4: ['', () => may('bill.view') && set('find')], 'Alt+L': [t('তালা দিন', 'Lock'), lock],
        ...Object.fromEntries(work.desks.length > 1 ? work.desks.slice(0, 9).map((d, i) => [`Alt+${i + 1}`, [t(d.name, d.name_en), () => move(i)] as [string, () => void]]) : []),
    });
    const leave = async () => {
        if (waiting() && !confirm(t(`${digits(waiting())}টি কাজ এখনো পাঠানো হয়নি। বের হলে সেগুলো মুছে যাবে। তবু বের হবেন?`, `${waiting()} pieces of work are not sent. They are lost if you leave. Leave anyway?`))) return;
        await wipe().catch(() => {});
        router.post(url('logout'));
    };
    const ended = work.access.state === 'ended' || work.access.state === 'none';
    const mine = work.desks.find((d) => d.key === desk);
    return (
        <div className="flex h-full min-h-0 flex-col">
            <header className="flex min-h-12 items-center gap-1 bg-eosin px-3 text-ink">
                {brand.pictures.icon ? <img src={brand.pictures.icon} alt="" className="h-7 w-7" /> : <Icon name="slide" size={26} className="text-wine" />}
                {work.desks.length > 1 ? <nav className="flex min-w-0 overflow-x-auto" aria-label={t('ডেস্ক', 'Desks')}>{work.desks.map((d) => <button key={d.key} onClick={() => router.visit(url('desk/' + d.key))} aria-current={d.key === desk ? 'page' : undefined} className={`min-h-12 px-3 whitespace-nowrap ${d.key === desk ? 'bg-wine font-semibold text-on' : 'hover:bg-sheet'}`}>{t(d.name, d.name_en)}</button>)}</nav>
                    : <h1 className="px-2 text-l">{title ?? (mine ? t(mine.name, mine.name_en) : work.org.name)}</h1>}
                <div className="flex-1" />
                {right}
                {may('bill.view') && <button className="flex min-h-9 items-center gap-2 border border-field bg-sheet px-3 text-soft max-sm:border-0 max-sm:bg-transparent" onClick={() => set('find')}><Icon name="magnifying-glass" plain /><span className="max-lg:hidden">{t('রিপোর্ট কোথায়', 'Find a report')}</span><span className="key max-lg:hidden">/</span></button>}
                <button className={`quiet ${net.net && !net.jobs.length ? 'max-sm:hidden' : ''}`} onClick={() => set('waiting')} title={t('ইন্টারনেট', 'Internet')}>
                    {!net.net ? <><Icon name="wifi-slash" /><strong>{t('ইন্টারনেট নেই', 'Offline')}</strong></> : null}{net.jobs.length > 0 && <span className="num font-semibold">{t(`${digits(net.jobs.length)}টি পাঠানো বাকি`, `${net.jobs.length} to send`)}</span>}{net.net && !net.jobs.length && <span className="text-s">{work.counter ? `${work.counter.letter} · ${work.counter.name}` : ''}</span>}
                </button>
                <button className="quiet" onClick={() => set('help')} aria-label={t('সাহায্য', 'Help')}><Icon name="question" /></button>
                <button className="quiet" onClick={() => set('me')}><Icon name="user" /><span className="max-w-32 truncate max-md:hidden">{work.me.name}</span></button>
            </header>
            {work.org.demo && <DemoLine />}
            {(ended || work.access.state === 'grace') && <p className="border-b border-field bg-sheet px-3 py-2"><strong>{ended ? t('প্যাকেজের মেয়াদ শেষ।', 'The package has ended.') : t('প্যাকেজের মেয়াদ শেষ হয়েছে, আর কয়েক দিন চলবে।', 'The package has ended and runs a few more days.')}</strong> {t('নতুন বিল বন্ধ থাকলেও আগের রিপোর্ট, ডেলিভারি ও তথ্য নামানো চলবে।', 'Reports, delivery and export go on.')}</p>}
            {work.access.over && <p className="border-b border-field bg-sheet px-3 py-2">{t(`এই মাসে ${digits(work.access.over.used)}টি বিল হয়েছে, প্যাকেজে ছিল ${digits(work.access.over.limit)}টি। কাউন্টার থামবে না। পরের নবায়নে বড় আকার নিন।`, `${work.access.over.used} bills this month, the package has ${work.access.over.limit}. The counter does not stop. Take a bigger size at the next renewal.`)}</p>}
            <main className="min-h-0 flex-1 overflow-auto">{children}</main>
            {open === 'cover' && <Covered close={() => set(null)} />}
            {open === 'find' && <Find close={() => set(null)} />}{open === 'help' && <Help close={() => set(null)} take={() => set('cover')} />}{open === 'waiting' && <Waiting close={() => set(null)} />}{open === 'pin' && <SetPin close={() => set(null)} />}
            {open === 'me' && (
                <Dialog title={work.me.name} close={() => set(null)}>
                    <p className="mb-3 text-soft">{work.org.name}</p>
                    <div className="grid gap-2">
                        <Here />
                        <button className="can" onClick={() => { set(null); lock(); }}><Icon name="lock-simple" />{t('তালা দিন বা কর্মী বদলান', 'Lock or change person')}</button>
                        <button className="can" onClick={() => set('pin')}><Icon name="signature" />{work.me.has_pin ? t('PIN বদলান', 'Change PIN') : t('PIN বসান', 'Set a PIN')}</button>
                        <button className="can" onClick={() => api('locale', { locale: locale === 'bn' ? 'en' : 'bn' }).then(() => location.reload()).catch(fail)}><Icon name="translate" />{locale === 'bn' ? 'English' : 'বাংলা'}</button>
                        <div className="flex gap-2" role="group" aria-label={t('আলো', 'Light')}>{[['light', 'sun', t('হালকা', 'Light')], ['dark', 'moon', t('গাঢ়', 'Dark')], ['auto', 'monitor', t('কম্পিউটারের মতো', 'As the computer')]].map(([k, icon, name]) => <button key={k} className={`can flex-1 ${mode === k ? 'pick' : ''}`} aria-pressed={mode === k} onClick={() => setMode(theme(k))}><Icon name={icon} />{name}</button>)}</div>
                        {(may('settings') || may('staff') || may('range.propose') || may('imaging.write') || may('qc.manage') || may('machine.manage')) && <a className="can" href={url('settings')}><Icon name="gear-six" />{t('সেটিংস', 'Settings')}</a>}
                        {(may('critical') || may('bill.create')) && <button className="can" onClick={() => set('wrong')}><Icon name="warning" />{t('ভুল বা অভিযোগ লিখুন', 'Write down a mistake or complaint')}</button>}
                        <button className="can" onClick={leave}><Icon name="sign-out" />{t('বের হোন', 'Sign out')}</button>
                    </div>
                </Dialog>
            )}
            {open === 'wrong' && <Dialog wide title={t('অভিযোগ ও ভুলের খাতা', 'Complaints and mistakes')} close={() => set(null)}><Things name="incidents" hint={t('কার দোষ তা নয়, কী হয়েছিল আর কী বদলানো হলো তা লিখুন।', 'Not whose fault it was, but what happened and what was changed.')} /></Dialog>}
            {shut && <Lock open={() => { last.current = Date.now(); setShut(false); }} />}
            <Notices />
        </div>
    );
}
