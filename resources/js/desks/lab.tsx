import { useEffect, useMemo, useRef, useState } from 'react';
import { api, Refusal, useLoad } from '../lib/api';
import { clock, day, digits, en, minutes, type Person, sexName, t, useMay, useShared, when } from '../lib/base';
import { useKeys, useScan } from '../lib/keys';
import { forget, keep, kept } from '../lib/offline';
import { Special } from '../parts/special';
import { Icon, Tube } from '../parts/icon';
import { type Way } from '../parts/path';
import { Dialog, fail, Field, Flag, Form, RangeLine, State, tell, useBusy } from '../parts/ui';
import { Controls } from './controls';
import { Machines } from './machines';

type Rack = { sample: number; barcode: string; tube: string | null; specimen: string | null; dept: string; here: boolean; taken: boolean; slot: number | null; bill: string; patient: string; age: string; sex: string | null; urgent: boolean; practice: boolean; late: boolean; promised_at: string | null; orders: { id: number; code: string; name: string; state: string }[] };
type Before = { value: string; at: string; flag: string; same_method: boolean };
type FieldRow = { id: number; code: string; name: string; unit: string | null; kind: 'number' | 'choice' | 'text'; choices: string[] | null; decimals: number | null; formula: string | null; heading: string | null; before: Before[]; result: null | { id: number; value: string; flag: string; range: any; source: string; machine: string | null; note: string | null; delta: string | null; delta_open: boolean } };
export type Order = { id: number; state: string; test: { id: number; code: string; name: string; dept: string; method: string | null; double_entry: boolean; kind: string }; run: number; comment: string | null; urgent: boolean; practice: boolean; patient: Person; bill: string; pregnant: boolean | null; sample: { barcode: string; tube: string | null; state: string; taken_at: string | null } | null; fields: FieldRow[]; runs: { run: number; field: string; value: string }[]; path: Way; problems: { reason: string; message: string }[] };

const STATE = (): Record<string, string> => ({ billed: t('নমুনা আসেনি', 'Not here'), received: t('ফল বাকি', 'To enter'), outside: t('বাইরের ল্যাবে', 'Outside'), entered: t('যাচাই বাকি', 'To verify'), repeat: t('আবার পরীক্ষা', 'Repeat'), verified: t('সই বাকি', 'To sign') });

export function Lab() {
    const { words, work } = useShared(), may = useMay();
    const [dept, setDept] = useState(localStorage.getItem('lab-dept') ?? ''), [view, setView] = useState<'rack' | 'critical' | 'qc' | 'machines'>('rack'), [pick, setPick] = useState<number | null>(null), rack = useLoad<Rack[]>('rack' + (dept ? `?dept=${dept}` : ''), 15);
    const critical = useLoad<Critical[]>(may('critical') ? 'criticals' : null, 20), open = (critical.data ?? []).filter((c) => c.state !== 'told'), tubes = rack.data ?? [];
    const flat = useMemo(() => tubes.filter((r) => r.here).flatMap((r) => r.orders.map((o) => ({ ...o, tube: r }))), [rack.data]);
    const go = (n: number) => { const i = flat.findIndex((o) => o.id === pick), next = flat[(i + n + flat.length) % flat.length]; next && setPick(next.id); };
    const scan = (code: string) => { const hit = tubes.find((r) => r.barcode === en(code)); hit ? setPick((hit.orders.find((o) => ['received', 'repeat'].includes(o.state)) ?? hit.orders[0]).id) : fail(new Refusal(t('এই নমুনা এই র‍্যাকে নেই। আগে গ্রহণ করুন।', 'This sample is not in the rack. Receive it first.'), 'RACK', 404)); };
    useScan(scan);
    // The desk opens with the test that needs work first, not with an empty page.
    useEffect(() => { if (!pick && view === 'rack' && flat.length) setPick((flat.find((o) => ['received', 'repeat'].includes(o.state)) ?? flat[0]).id); }, [rack.data]);
    useKeys({ PageDown: [t('পরের টেস্ট', 'Next test'), () => go(1)], PageUp: [t('আগের টেস্ট', 'Test before'), () => go(-1)] }, view === 'rack');
    return (
        <div className="flex h-full min-h-0 flex-col">
            {open.length > 0 && view !== 'critical' && <button className="flex items-center gap-3 bg-critical px-4 py-2 text-left text-sheet" onClick={() => setView('critical')}><Icon name="phone" /><strong>{t(`${digits(open.length)}টি বিপজ্জনক ফল জানানো বাকি`, `${open.length} dangerous results to tell`)}</strong><span className="num flex-1 truncate">{open[0].patient.name}: {open[0].field} {open[0].value} {open[0].unit}</span><Age since={open[0].found_at} /></button>}
            <div className="flex flex-wrap items-center gap-1 border-b border-line bg-sheet px-3">
                {([['rack', t('র‍্যাক', 'Rack'), 'rack'], ...(may('critical') ? [['critical', t('বিপজ্জনক ফল', 'Dangerous'), 'phone']] : []), ...(may('qc.run') ? [['qc', t('কন্ট্রোল', 'Controls'), 'chart-line']] : []), ['machines', t('যন্ত্র', 'Machines'), 'analyser']] as [typeof view, string, string][]).map(([k, n, icon]) => <button key={k} className={`flex min-h-12 items-center gap-2 px-3 ${view === k ? 'pick font-semibold' : ''}`} onClick={() => setView(k)}><Icon name={icon} />{n}{k === 'critical' && open.length > 0 && <strong className="num">{digits(open.length)}</strong>}</button>)}
                <div className="flex-1" />
                {view === 'rack' && <select className="in max-w-48" aria-label={t('বিভাগ', 'Department')} value={dept} onChange={(e) => { setDept(e.target.value); localStorage.setItem('lab-dept', e.target.value); }}><option value="">{t('সব বিভাগ', 'All departments')}</option>{Object.entries(words.depts).filter(([k]) => !['usg', 'xray', 'ecg', 'echo', 'ct', 'mri', 'endoscopy', 'pft'].includes(k)).map(([k, n]) => <option key={k} value={k}>{n}</option>)}</select>}
            </div>
            {view === 'critical' ? <Criticals list={critical} /> : view === 'qc' ? <Controls /> : view === 'machines' ? <Machines /> : (
                <div className="grid min-h-0 flex-1 max-lg:overflow-y-auto lg:grid-cols-[300px_minmax(0,1fr)] xl:grid-cols-[330px_minmax(0,1fr)]">
                    <section className="border-r border-line p-3 lg:overflow-y-auto" aria-label={t('টিউব র‍্যাক', 'Tube rack')}>
                        <State of={rack} empty={t('র‍্যাক খালি। নমুনার ডেস্কে টিউব স্ক্যান করলে এখানে বসবে।', 'The rack is empty. A scan at the samples desk fills it.')} />
                        <RackView tubes={tubes} pick={pick} go={setPick} colours={words.tubes} />
                    </section>
                    {pick ? <Entry key={pick} id={pick} next={() => { void rack.again(); void critical.again(); go(1); }} changed={() => { void rack.again(); void critical.again(); }} steps={work.org.steps} /> : <p className="p-10 text-center text-soft">{t('একটি টিউব বাছুন বা স্ক্যান করুন।', 'Pick or scan a tube.')}</p>}
                </div>
            )}
        </div>
    );
}

/** Real racks have rows of places. A tube stands in its own; a hollow place waits for a tube that has not come. */
function RackView({ tubes, pick, go, colours }: { tubes: Rack[]; pick: number | null; go: (id: number) => void; colours: Record<string, { name: string; colour: string }> }) {
    const now = tubes.find((r) => r.orders.some((o) => o.id === pick)), { words } = useShared(), racks = [...new Set(tubes.map((r) => r.dept))];
    return (
        <>
            {racks.map((dept) => <div key={dept} className="mb-3">{racks.length > 1 && <h2 className="text-s font-normal text-soft">{words.depts[dept]}</h2>}<div className="grid grid-cols-6 gap-y-3">{tubes.filter((r) => r.dept === dept).sort((a, b) => +b.here - +a.here || (a.slot ?? 999) - (b.slot ?? 999)).map((r) => {
                const left = r.orders.filter((o) => ['received', 'repeat', 'outside'].includes(o.state)).length, on = now?.sample === r.sample;
                return (
                    <button key={r.sample} onClick={() => go((r.orders.find((o) => ['received', 'repeat'].includes(o.state)) ?? r.orders[0]).id)} title={`${r.patient} · ${r.bill}`} aria-label={`${r.patient}, ${r.orders.map((o) => o.code).join(' ')}, ${r.here ? '' : t('নমুনা আসেনি', 'not here')}`} aria-pressed={on} className={`relative flex min-h-[74px] flex-col items-center justify-end border-b-[7px] pt-2 ${on ? 'border-wine bg-eosin' : 'border-shade'}`}>
                        {r.here ? <span className="drop"><Tube tube={r.tube} specimen={r.specimen} colours={colours} size={38} /></span> : <span className="mb-1 h-8 w-4 rounded-b-full border-2 border-dashed border-field" />}
                        <span className="num text-s leading-4">{r.here && r.slot ? digits(r.slot) : '·'}</span>
                        {(r.urgent || r.late) && <span className={`absolute top-0 left-0 px-1 text-s leading-4 font-bold ${r.late ? 'text-high' : ''}`}>{r.urgent ? '!' : ''}{r.late ? t('দেরি', 'late') : ''}</span>}
                        {r.here && left === 0 && <Icon name="check" plain size={14} className="absolute top-1 right-1" />}
                    </button>
                );
            })}</div></div>)}
            {tubes.length > 0 && <div className="mt-4">{(now ? [now] : tubes.slice(0, 6)).map((r) => <div key={r.sample} className="mb-3"><div className="font-semibold">{r.patient}</div><div className="num text-s text-soft">{r.bill} · {r.barcode}{r.promised_at && ` · ${t('রিপোর্ট', 'due')} ${when(r.promised_at)}`}</div>{r.orders.map((o) => <button key={o.id} className={`flex w-full justify-between gap-2 border-b border-line px-2 py-2 text-left ${o.id === pick ? 'pick' : ''}`} onClick={() => go(o.id)}><span>{o.name}</span><span className="text-s">{STATE()[o.state]}</span></button>)}</div>)}</div>}
        </>
    );
}

export function Entry({ id, next, changed, steps }: { id: number; next: () => void; changed: () => void; steps: number }) {
    const got = useLoad<Order>('orders/' + id), o = got.data, may = useMay(), [v, setV] = useState<Record<string, string>>({}), [comment, setComment] = useState(''), [ask, setAsk] = useState<'repeat' | 'outside' | null>(null), [draft, setDraft] = useState(false), [busy, run] = useBusy(), box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (!o) return;
        const start = Object.fromEntries(o.fields.map((f) => [f.code, f.result?.value ?? '']));
        setV(start); setComment(o.comment ?? '');
        void kept<{ v: Record<string, string>; comment: string }>('draft', String(id)).then((d) => { if (d && ['received', 'repeat', 'outside'].includes(o.state)) { setV({ ...start, ...d.v }); setComment(d.comment); setDraft(true); } }).catch(() => {});
        setTimeout(() => box.current?.querySelector<HTMLElement>('[data-v]')?.focus());
    }, [o?.id, o?.run, o?.state]);
    if (!o) return <State of={got} empty="" />;
    const open = ['received', 'outside', 'entered', 'repeat'].includes(o.state), dirty = o.fields.some((f) => (f.result?.value ?? '') !== (v[f.code] ?? '')) || comment !== (o.comment ?? '');
    const type = (code: string, value: string) => { const all = { ...v, [code]: value }; setV(all); void keep('draft', String(id), { v: all, comment }).catch(() => {}); };
    const save = (then?: () => void) => run(async () => {
        try { got.set(await api(`orders/${id}/results`, { values: Object.fromEntries(o.fields.filter((f) => !f.formula).map((f) => [f.code, f.kind === 'number' ? en(v[f.code] ?? '').trim() : v[f.code] ?? ''])), comment: comment || null, ...(o.state === 'outside' ? { source: 'outside' } : {}) })); }
        catch (e) { if ((e as Refusal).reason === 'OFFLINE') { tell(t('ইন্টারনেট নেই। ফলের খসড়া এই কম্পিউটারে রাখা আছে।', 'No internet. The draft is kept here.')); return; } throw e; }
        await forget('draft', String(id)); setDraft(false); changed(); tell(t('ফল রাখা হয়েছে', 'Results saved')); then?.();
    });
    const verify = () => run(async () => { got.set(await api(`orders/${id}/verify`, {})); tell(t('যাচাই হয়েছে, সইয়ের তালিকায় গেছে', 'Verified, now to be signed')); next(); });
    const enter = (e: React.KeyboardEvent<HTMLElement>) => { if (e.key !== 'Enter' && e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return; if (e.currentTarget instanceof HTMLSelectElement && e.key !== 'Enter') return; if (e.currentTarget instanceof HTMLTextAreaElement && e.key !== 'Enter') return; e.preventDefault(); const all = [...box.current!.querySelectorAll<HTMLElement>('[data-v]')], i = all.indexOf(e.currentTarget) + (e.key === 'ArrowUp' ? -1 : 1); if (all[i]) { all[i].focus(); (all[i] as HTMLInputElement).select?.(); } else if (i >= all.length) box.current?.querySelector<HTMLElement>('[data-save]')?.focus(); };
    let heading: string | null = null;
    return (
        <div ref={box} className="grid min-h-0 lg:grid-cols-[minmax(0,1fr)_230px] xl:grid-cols-[minmax(0,1fr)_280px]">
            <section className="min-w-0 bg-sheet px-5 py-4 lg:overflow-y-auto" aria-label={t('ফল লেখা', 'Entering results')}>
                <div className="flex flex-wrap items-baseline gap-x-4"><h2 className="text-xl">{o.test.name}</h2><span>{STATE()[o.state] ?? ''}</span>{o.practice && <strong className="border border-ink px-1">{t('অনুশীলন', 'Practice')}</strong>}{o.urgent && <strong>{t('জরুরি', 'Urgent')}</strong>}</div>
                <p className="num mb-3"><strong>{o.patient.name}</strong>, {o.patient.age}{o.patient.sex && ', ' + sexName(o.patient.sex)}{o.pregnant && ', ' + t('গর্ভবতী', 'pregnant')} · {o.bill} · {o.sample?.barcode}</p>
                {o.problems.map((p, i) => <p key={i} className={`mb-2 ${p.reason === 'DELTA' ? 'stop' : 'note'}`}>{p.message}</p>)}
                {o.state === 'billed' && <p className="note mb-3">{t('নমুনা ল্যাবে গ্রহণ হয়নি, তাই ফল লেখা যাবে না।', 'The sample has not been received, so nothing can be entered.')}</p>}
                {draft && <p className="note mb-3">{t('এটি আগের খসড়া, এখনো রাখা হয়নি।', 'This is a draft, not saved yet.')}</p>}
                <table className="w-full"><thead className="sr-only"><tr><th>{t('পরীক্ষা', 'Test')}</th><th>{t('ফল', 'Result')}</th><th>{t('একক', 'Unit')}</th><th>{t('মাত্রা', 'Range')}</th></tr></thead><tbody>{o.fields.map((f) => {
                    const r = f.result, head = f.heading && f.heading !== heading ? f.heading : null; heading = f.heading;
                    const changedHere = (r?.value ?? '') !== (v[f.code] ?? '');
                    return [head && <tr key={'h' + f.id}><td colSpan={4} className="pt-3 pb-1 text-s font-semibold text-soft">{head}</td></tr>,
                        <tr key={f.id} className="border-b border-line align-middle">
                            <td className="py-1 pr-3"><label htmlFor={'f' + f.id}>{f.name}</label>{r && r.source !== 'hand' && <span className="block text-s text-soft">{r.source === 'machine' ? r.machine : t('বাইরের ল্যাব', 'Outside')}</span>}{r?.note && <span className="block text-s">{r.note}</span>}</td>
                            <td className="w-36 py-1">{f.formula ? <output className="num block px-2 text-l font-semibold">{!changedHere && r ? r.value || '–' : <span className="text-s font-normal text-soft">{t('নিজে হিসাব হবে', 'worked out')}</span>}</output> : f.kind === 'choice' ? <select id={'f' + f.id} data-v className="in" disabled={!open} value={v[f.code] ?? ''} onChange={(e) => type(f.code, e.target.value)} onKeyDown={enter}><option value="" />{f.choices?.map((c) => <option key={c}>{c}</option>)}</select>
                                : f.kind === 'text' ? <input id={'f' + f.id} data-v className="in" disabled={!open} value={v[f.code] ?? ''} onChange={(e) => type(f.code, e.target.value)} onKeyDown={enter} /> : <input id={'f' + f.id} data-v className="in num text-l font-semibold" inputMode="decimal" autoComplete="off" disabled={!open} value={v[f.code] ?? ''} onChange={(e) => type(f.code, en(e.target.value))} onKeyDown={enter} />}</td>
                            <td className="num w-24 px-2 text-s whitespace-nowrap text-soft">{f.unit}</td>
                            <td className="w-52 py-1">{r && !changedHere ? <span className="flex items-center gap-2"><Flag flag={r.flag} /><RangeLine width={110} row={{ value: r.value, range: r.range, before: f.before }} /></span> : null}{r?.delta_open && <Delta id={r.id} done={(x) => { got.set(x); changed(); }} text={r.delta ?? ''} />}</td>
                        </tr>];
                })}</tbody></table>
                <Special order={id} dept={o.test.dept} outside={o.state === 'outside' || o.fields.some((f) => f.result?.source === 'outside')} />
                <div className="mt-4"><Field label={t('মন্তব্য (রিপোর্টে ছাপা হবে)', 'Comment, printed on the report')}>{(i) => <textarea id={i} data-v className="in" disabled={!open} value={comment} onChange={(e) => setComment(e.target.value)} onKeyDown={(e) => !e.shiftKey && enter(e)} />}</Field></div>
                <div className="glove sticky -bottom-4 mt-3 flex flex-wrap gap-2 bg-sheet py-3">
                    {open && (dirty || o.state !== 'entered') && <button data-save className="do" disabled={busy || !dirty} onClick={() => save(o.state !== 'entered' && steps === 2 ? next : undefined)}>{t('ফল রাখুন', 'Save the results')}</button>}
                    {o.state === 'entered' && !dirty && may('result.verify') && steps === 3 && <button data-save autoFocus className="do" disabled={busy} onClick={verify}><Icon name="check" plain />{t('যাচাই করলাম, পরেরটি', 'Verified, next one')}</button>}
                    {['entered', 'verified'].includes(o.state) && <button className="can" onClick={() => setAsk('repeat')}>{t('আবার পরীক্ষা', 'Repeat the test')}</button>}{o.state === 'received' && <button className="can" onClick={() => setAsk('outside')}><Icon name="truck" />{t('বাইরের ল্যাবে', 'Send outside')}</button>}
                </div>
                {ask === 'repeat' && <Reason title={t('কেন আবার পরীক্ষা', 'Why repeat it')} close={() => setAsk(null)} go={async (reason) => { got.set(await api(`orders/${id}/repeat`, { reason })); changed(); setAsk(null); }} />}{ask === 'outside' && <Outside id={id} close={() => setAsk(null)} done={() => { setAsk(null); void got.again(); changed(); }} />}
            </section>
            <aside className="border-l border-line p-4 lg:overflow-y-auto" aria-label={t('আগের ফল', 'Earlier results')}>
                <h3 className="mb-2 text-m">{t('আগের ফল', 'Earlier results')}</h3>
                {o.fields.every((f) => !f.before.length) && <p className="text-soft">{t('এই রোগীর এই টেস্ট আগে হয়নি।', 'Not done before for this patient.')}</p>}
                {o.fields.filter((f) => f.before.length).map((f) => <div key={f.id} className="mb-3"><div className="text-s font-semibold">{f.name}</div>{f.before.slice(0, 4).map((b, i) => <div key={i} className="num flex justify-between"><span className="text-soft">{day(b.at)}</span><span>{b.value} <Flag flag={b.flag} />{!b.same_method && ' *'}</span></div>)}</div>)}
                {o.fields.some((f) => f.before.some((b) => !b.same_method)) && <p className="text-s text-soft">{t('* অন্য পদ্ধতিতে করা, সরাসরি তুলনা নয়।', '* Another method, not comparable.')}</p>}
                {o.runs.length > 0 && <><h3 className="mt-4 mb-1 text-m">{t('আগের বারের পরীক্ষা', 'Earlier runs')}</h3>{o.runs.map((r, i) => <div key={i} className="num flex justify-between text-s"><span>{digits(r.run)}. {r.field}</span><span>{r.value}</span></div>)}</>}
                <h3 className="mt-5 mb-1 text-m">{t('নমুনার পথ', 'The way so far')}</h3>{o.path.steps.filter((s) => s.at).map((s) => <div key={s.key} className="flex justify-between text-s"><span>{({ billed: t('বিল', 'Billed'), taken: t('নমুনা', 'Taken'), received: t('ল্যাবে', 'In lab'), entered: t('ফল', 'Result'), verified: t('যাচাই', 'Verified'), signed: t('সই', 'Signed'), delivered: t('ডেলিভারি', 'Delivered') } as any)[s.key]}</span><span className="num text-soft">{s.by} {clock(s.at!)}</span></div>)}
            </aside>
        </div>
    );
}
export function Reason({ title, close, go }: { title: string; close: () => void; go: (reason: string) => Promise<void> }) {
    const [v, set] = useState(''), [busy, run] = useBusy();
    return <Dialog title={title} close={close}><Form go={() => run(() => go(v))}><Field label={t('কারণ', 'Reason')}>{(i) => <textarea id={i} autoFocus className="in" value={v} onChange={(e) => set(e.target.value)} />}</Field><button className="do mt-3" disabled={busy || v.trim().length < 5}>{t('ঠিক আছে', 'Done')}</button></Form></Dialog>;
}
function Delta({ id, text, done }: { id: number; text: string; done: (o: Order) => void }) {
    const [open, set] = useState(false);
    return <><button className="block text-left text-s font-semibold text-critical underline" onClick={() => set(true)}>{t('আগের ফল থেকে বড় পার্থক্য', 'Far from the result before')} ({text})</button>{open && <Reason title={t('নমুনা মিলিয়ে দেখেছেন? কী পেলেন', 'Did you check the sample? What did you find')} close={() => set(false)} go={async (note) => { done(await api(`results/${id}/checked`, { note })); set(false); }} />}</>;
}
function Outside({ id, close, done }: { id: number; close: () => void; done: () => void }) {
    const labs = useLoad<{ id: number; name: string; phone: string | null }[]>('outside'), [busy, run] = useBusy();
    return <Dialog title={t('কোন ল্যাবে পাঠাবেন', 'Which laboratory')} close={close}><State of={labs} empty={t('বাইরের কোনো ল্যাব বসানো নেই। সেটিংসে যোগ করুন।', 'No outside laboratory yet. Add one in the settings.')} />{labs.data?.map((l) => <button key={l.id} className="row" disabled={busy} onClick={() => run(async () => { await api(`orders/${id}/outside`, { lab: l.id }); done(); })}><Icon name="truck" /><strong className="flex-1">{l.name}</strong><span className="num">{l.phone}</span></button>)}</Dialog>;
}

// ---------------------------------------------------------------- dangerous results
export type Critical = { id: number; state: string; found_at: string; told_at: string | null; late: boolean; patient: Person; bill: string; order: number; test: string; field: string; value: string; unit: string | null; flag: string; calls: { to: string; phone: string | null; reached: boolean; read_back: boolean; by: string; at: string }[] };
export function Age({ since }: { since: string }) {
    const [, tick] = useState(0);
    useEffect(() => { const n = setInterval(() => tick((x) => x + 1), 20000); return () => clearInterval(n); }, []);
    return <strong className="num whitespace-nowrap">{minutes(Math.max(0, Math.floor((Date.now() - +new Date(since)) / 6e4)))}</strong>;
}
export function Criticals({ list }: { list: ReturnType<typeof useLoad<Critical[]>> }) {
    const [on, set] = useState<Critical | null>(null);
    return (
        <div className="mx-auto w-full max-w-5xl flex-1 overflow-y-auto p-4">
            <State of={list} empty={t('কোনো বিপজ্জনক ফল নেই।', 'No dangerous result.')} icon="phone" />
            {list.data?.map((c) => (
                <article key={c.id} className="mb-3 flex flex-wrap items-center gap-x-6 gap-y-2 bg-sheet p-4">
                    <div className="num w-44"><div className="text-s">{c.field}</div><span className="flag-HH text-xl">{c.value} {c.flag}</span> <span className="text-s">{c.unit}</span></div>
                    <div className="min-w-56 flex-1"><strong>{c.patient.name}</strong>, {c.patient.age}<div className="num text-soft">{c.bill} · {c.patient.phone && digits(c.patient.phone)}</div>{c.calls.map((x, i) => <div key={i} className="num text-s">{when(x.at)}: {x.to} {x.phone && digits(x.phone)} · {x.reached ? (x.read_back ? t('শুনে ফিরে পড়েছেন', 'read it back') : t('পাওয়া গেছে, ফিরে পড়েননি', 'reached, did not read back')) : t('ধরেননি', 'no answer')} · {x.by}</div>)}</div>
                    {c.state === 'told' ? <span>{t('জানানো হয়েছে', 'Told')} <span className="num">{clock(c.told_at!)}</span></span> : <><div className="text-right"><Age since={c.found_at} />{c.late && <div className="text-s">{t('দেরি, মালিক জেনেছেন', 'Late, the owner knows')}</div>}</div><button className="do glove" onClick={() => set(c)}><Icon name="phone" />{t('জানানো হলো', 'I called')}</button></>}
                </article>
            ))}
            {on && <Call c={on} close={() => { set(null); void list.again(); }} />}
        </div>
    );
}
function Call({ c, close }: { c: Critical; close: () => void }) {
    const [v, set] = useState({ to: '', phone: c.patient.phone ?? '', reached: true, read_back: false }), [busy, run] = useBusy();
    return <Dialog title={t('কাকে জানালেন', 'Whom did you tell')} close={close}><p className="num mb-3"><strong>{c.patient.name}</strong>: {c.field} <span className="flag-HH">{c.value}</span> {c.unit}</p><Form className="grid gap-3" go={() => run(async () => { const r = await api(`criticals/${c.id}/call`, v); tell(r.state === 'told' ? t('জানানো শেষ, ঘড়ি থেমেছে', 'Done, the clock stopped') : t('লেখা হলো। এখনো জানানো বাকি।', 'Noted. Still to be told.')); close(); })}>
        <Field label={t('নাম (ডাক্তার, রোগী বা স্বজন)', 'Name of the doctor, patient or relative')}>{(i) => <input id={i} autoFocus className="in" value={v.to} onChange={(e) => set({ ...v, to: e.target.value })} />}</Field><Field label={t('নম্বর', 'Number')}>{(i) => <input id={i} className="in num" value={v.phone} onChange={(e) => set({ ...v, phone: en(e.target.value) })} />}</Field>
        <label className="flex items-center gap-2"><input type="checkbox" checked={v.reached} onChange={(e) => set({ ...v, reached: e.target.checked, read_back: e.target.checked && v.read_back })} />{t('ফোন ধরেছেন', 'They answered')}</label><label className="flex items-center gap-2"><input type="checkbox" disabled={!v.reached} checked={v.read_back} onChange={(e) => set({ ...v, read_back: e.target.checked })} />{t('ফলটি ফিরে পড়ে শুনিয়েছেন', 'They read the result back')}</label>
        <button className="do" disabled={busy || !v.to.trim()}>{t('লিখে রাখুন', 'Note it')}</button></Form></Dialog>;
}
