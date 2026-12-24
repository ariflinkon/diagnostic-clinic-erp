import { useMemo, useState } from 'react';
import { api, Refusal, useLoad } from '../lib/api';
import { digits, en, money, paisa, t, taka } from '../lib/base';
import { Icon } from './icon';
import { Dialog, Field, Form, State, tell, useBusy } from './ui';

export type FieldOf = { key: string; name: string; name_en: string; kind: string; needed: boolean; choices: Record<string, string> | null };
export type Thing = { title: string; title_en: string; fields: FieldOf[]; rows: Record<string, any>[] };
const DAYS = () => [t('সোম', 'Mon'), t('মঙ্গল', 'Tue'), t('বুধ', 'Wed'), t('বৃহ', 'Thu'), t('শুক্র', 'Fri'), t('শনি', 'Sat'), t('রবি', 'Sun')];

/** A list the organisation keeps, and its form, from the description the server gives. */
export function Things({ name, extra, blank = {}, show, hint, only }: { name: string; extra?: (row: any, again: () => void) => React.ReactNode; blank?: Record<string, any>; show?: string[]; hint?: string; only?: (row: any) => boolean }) {
    const list = useLoad<Thing>('things/' + name), [q, setQ] = useState(''), [edit, setEdit] = useState<Record<string, any> | null>(null), d = list.data;
    const cols = useMemo(() => (d?.fields ?? []).filter((f) => (show ? show.includes(f.key) : !['long', 'sections', 'lines', 'map', 'rates', 'hours', 'dates', 'these'].includes(f.kind) && f.key !== 'active')).slice(0, show ? 9 : 6), [d, show]);
    const text = (r: any) => cols.map((f) => cell(f, r[f.key])).join(' ').toLowerCase(), rows = (d?.rows ?? []).filter((r) => (!only || only(r)) && (!q || text(r).includes(en(q).toLowerCase()) || text(r).includes(q.toLowerCase())));
    return (
        <section>
            <div className="mb-3 flex flex-wrap items-center gap-3"><h2>{d && t(d.title, d.title_en)}</h2><span className="num text-soft">{d && digits(d.rows.length)}</span><div className="flex-1" />{(d?.rows.length ?? 0) > 8 && <input className="in max-w-60" type="search" placeholder={t('খুঁজুন', 'Search')} aria-label={t('খুঁজুন', 'Search')} value={q} onChange={(e) => setQ(e.target.value)} />}<button className="do" disabled={!d} onClick={() => setEdit(blank)}><Icon name="plus" plain />{t('নতুন', 'New')}</button></div>
            {hint && <p className="mb-3 max-w-prose text-soft">{hint}</p>}
            <div className="overflow-x-auto bg-sheet"><State of={{ ...list, data: d?.rows ?? null }} empty={t('এখনো কিছু নেই। "নতুন" চেপে প্রথমটি যোগ করুন।', 'Nothing yet. Press "New" to add the first.')} icon="list" />
                {rows.length > 0 && <table className="grid-table"><thead><tr>{cols.map((f) => <th key={f.key}>{t(f.name, f.name_en).replace(/ \(.*\)/, '')}</th>)}<th /></tr></thead><tbody>{rows.slice(0, 400).map((r) => <tr key={r.id} className={r.active === false ? 'text-soft' : ''}>{cols.map((f, i) => <td key={f.key} className={['money', 'number', 'percent', 'date'].includes(f.kind) ? 'num whitespace-nowrap' : ''}>{i === 0 ? <button className="text-left font-semibold underline decoration-line underline-offset-4" onClick={() => setEdit(r)}>{cell(f, r[f.key]) || t('(নাম নেই)', '(no name)')}</button> : cell(f, r[f.key])}{i === 0 && r.active === false && ` (${t('বন্ধ', 'off')})`}</td>)}<td className="text-right whitespace-nowrap">{extra?.(r, list.again)}<button className="quiet" onClick={() => setEdit(r)} aria-label={t('বদলান', 'Edit')}><Icon name="pencil-simple" /></button></td></tr>)}</tbody></table>}
                {d && d.rows.length > 0 && rows.length === 0 && <p className="p-6">{t('এই লেখায় কিছু মেলেনি।', 'Nothing matches.')}</p>}</div>
            {edit && d && <ThingForm name={name} thing={d} row={edit} close={() => setEdit(null)} done={() => { setEdit(null); void list.again(); }} />}
        </section>
    );
}
function cell(f: FieldOf, v: any): string {
    if (v === null || v === undefined || v === '') return '';
    if (f.kind === 'money') return money(v);
    if (f.kind === 'bool') return v ? t('হ্যাঁ', 'Yes') : '';
    if (f.kind === 'percent') return digits(v) + '%';
    if (f.kind === 'pick' || f.kind === 'of') return f.choices?.[v] ?? String(v);
    if (f.kind === 'many' || f.kind === 'these') return (v as any[]).map((x) => f.choices?.[x] ?? x).join(', ');
    if (f.kind === 'days') return v === '1234567' ? t('প্রতিদিন', 'Every day') : [...String(v)].map((x) => DAYS()[+x - 1]).join(', ');
    if (f.kind === 'date') return digits(String(v).split('-').reverse().map(Number).join('/'));
    if (Array.isArray(v)) return v.map((x) => (typeof x === 'string' ? x : x.title ?? '')).join(', ');
    return typeof v === 'number' || /^\d/.test(String(v)) ? digits(v) : String(v);
}
export function ThingForm({ name, thing, row, close, done }: { name: string; thing: Thing; row: Record<string, any>; close: () => void; done: (id: number) => void }) {
    const start = () => Object.fromEntries(thing.fields.map((f) => { const v = row[f.key]; return [f.key, f.kind === 'money' ? taka(v) : f.kind === 'bool' ? v ?? f.key === 'active' : v ?? (f.kind === 'days' ? '1234567' : ['many', 'these', 'lines', 'dates', 'sections'].includes(f.kind) ? [] : ['map', 'rates', 'hours'].includes(f.kind) ? {} : '')]; }));
    const [v, setV] = useState<Record<string, any>>(start), [bad, setBad] = useState<{ field: string; text: string } | null>(null), [busy, run] = useBusy();
    const save = () => run(async () => {
        setBad(null);
        const body: Record<string, any> = {};
        for (const f of thing.fields) {
            let x = v[f.key];
            if (f.kind === 'money') { if (String(x).trim() === '') x = null; else { x = paisa(String(x)); if (x === null) { setBad({ field: f.key, text: t('টাকার অঙ্ক লিখুন, যেমন 350 বা 1200.50', 'Write an amount such as 350 or 1200.50') }); return; } } }
            else if (['number', 'percent', 'decimal'].includes(f.kind)) x = String(x ?? '').trim() === '' ? null : en(String(x)).trim();
            else if (x === '') x = null;
            if (f.kind === 'sections') x = x.filter((s: any) => s.title?.trim());
            if (f.kind === 'lines') x = x.map((s: string) => s.trim()).filter(Boolean);
            body[f.key] = x;
        }
        try { const r = await api(`things/${name}${row.id ? '/' + row.id : ''}`, body); tell(t('রাখা হয়েছে', 'Saved')); done(r.id); }
        catch (e) { const r = e as Refusal, field = r.data.field ?? (r.data.errors && Object.keys(r.data.errors)[0].split('.')[0]); if (!field) throw e; setBad({ field, text: r.message }); }
    });
    return <Dialog wide={thing.fields.length > 6} title={`${t(thing.title, thing.title_en)}: ${row.id ? t('বদলান', 'edit') : t('নতুন', 'new')}`} close={close}><Form className="grid items-start gap-4 sm:grid-cols-2" go={save}>{thing.fields.map((f) => <div key={f.key} className={['long', 'sections', 'lines', 'map', 'rates', 'hours', 'these', 'many', 'dates', 'days'].includes(f.kind) ? 'sm:col-span-2' : ''}><Input f={f} v={v[f.key]} bad={bad?.field === f.key ? bad.text : undefined} set={(x) => setV({ ...v, [f.key]: x })} /></div>)}<div className="sticky bottom-0 bg-sheet py-3 sm:col-span-2"><button className="do" disabled={busy}>{t('রাখুন', 'Save')}</button></div></Form></Dialog>;
}
function Input({ f, v, set, bad }: { f: FieldOf; v: any; set: (v: any) => void; bad?: string }) {
    const label = t(f.name, f.name_en) + (f.needed ? ' *' : ''), choices = Object.entries(f.choices ?? {}), inv = !!bad || undefined;
    if (f.kind === 'bool') return <label className="flex min-h-10 items-center gap-2 sm:mt-5"><input type="checkbox" className="h-5 w-5" checked={!!v} onChange={(e) => set(e.target.checked)} />{label}{bad && <span className="text-critical">{bad}</span>}</label>;
    if (f.kind === 'many') return <fieldset><legend className="mb-1 text-s text-soft">{label}</legend><div className="flex flex-wrap gap-x-5 gap-y-1">{choices.map(([k, n]) => <label key={k} className="flex items-center gap-2"><input type="checkbox" checked={v.includes(k)} onChange={(e) => set(e.target.checked ? [...v, k] : v.filter((x: string) => x !== k))} />{n}</label>)}</div>{bad && <p className="text-s font-semibold text-critical">{bad}</p>}</fieldset>;
    if (f.kind === 'days') return <fieldset><legend className="mb-1 text-s text-soft">{label}</legend><div className="flex flex-wrap gap-4">{DAYS().map((n, i) => { const k = String(i + 1); return <label key={k} className="flex items-center gap-2"><input type="checkbox" checked={String(v).includes(k)} onChange={(e) => set(e.target.checked ? [...String(v), k].sort().join('') : String(v).replace(k, ''))} />{n}</label>; })}</div></fieldset>;
    if (f.kind === 'these') return <These label={label} choices={choices} v={v} set={set} bad={bad} />;
    if (f.kind === 'sections') return <fieldset><legend className="mb-1 text-s text-soft">{label}</legend>{(v as any[]).map((s, i) => <div key={i} className="mb-2 grid gap-1 sm:grid-cols-[180px_1fr_auto]"><input className="in" aria-label={t('শিরোনাম', 'Heading')} placeholder={t('শিরোনাম', 'Heading')} value={s.title ?? ''} onChange={(e) => set(v.map((x: any, n: number) => (n === i ? { ...x, title: e.target.value } : x)))} /><textarea className="in" aria-label={t('লেখা', 'Text')} value={s.text ?? ''} onChange={(e) => set(v.map((x: any, n: number) => (n === i ? { ...x, text: e.target.value } : x)))} /><button type="button" className="quiet" aria-label={t('সরান', 'Remove')} onClick={() => set(v.filter((_: any, n: number) => n !== i))}><Icon name="x" plain /></button></div>)}<button type="button" className="can" onClick={() => set([...v, { title: '', text: '' }])}>{t('আরেকটি অংশ', 'Another part')}</button><p className="mt-1 text-s text-soft">{t('মাপের জায়গায় {মাপের নাম} লিখলে লেখার সময় ঘর আসবে।', 'Write {name of the measure} where a measure belongs.')}</p>{bad && <p className="text-s font-semibold text-critical">{bad}</p>}</fieldset>;
    if (f.kind === 'lines' || f.kind === 'dates') return <Field label={label + ' ' + (f.kind === 'dates' ? t('(প্রতি লাইনে একটি, 2027-01-15)', '(one a line, 2027-01-15)') : t('(প্রতি লাইনে একটি)', '(one a line)'))} error={bad}>{(i) => <textarea id={i} className="in" value={v.join('\n')} onChange={(e) => set(f.kind === 'dates' ? e.target.value.split('\n').map(en) : e.target.value.split('\n'))} />}</Field>;
    if (f.kind === 'map' || f.kind === 'rates') return <Pairs f={f} label={label} v={v} set={set} bad={bad} />;
    if (f.kind === 'hours') return <fieldset><legend className="mb-1 text-s text-soft">{label}</legend>{DAYS().map((n, i) => { const k = String(i + 1), on = v?.[k]; return <div key={k} className="flex min-h-10 items-center gap-3"><label className="flex w-24 items-center gap-2"><input type="checkbox" checked={!!on} onChange={(e) => { const next = { ...v }; if (e.target.checked) next[k] = ['17:00', '21:00']; else delete next[k]; set(next); }} />{n}</label>{on && [0, 1].map((p) => <input key={p} type="time" className="in max-w-32" aria-label={`${n} ${p ? t('শেষ', 'to') : t('শুরু', 'from')}`} value={on[p]} onChange={(e) => set({ ...v, [k]: on.map((x: string, m: number) => (m === p ? e.target.value : x)) })} />)}</div>; })}</fieldset>;
    return <Field label={label} error={bad}>{(i) => f.kind === 'pick' || f.kind === 'of' ? <select id={i} className="in" aria-invalid={inv} value={v ?? ''} onChange={(e) => set(e.target.value)}><option value="">{f.needed ? t('বাছুন', 'Choose') : '—'}</option>{choices.map(([k, n]) => <option key={k} value={k}>{n}</option>)}</select>
        : f.kind === 'long' ? <textarea id={i} className="in" aria-invalid={inv} value={v ?? ''} onChange={(e) => set(e.target.value)} /> : f.kind === 'date' || f.kind === 'time' || f.kind === 'datetime' ? <input id={i} type={f.kind === 'datetime' ? 'datetime-local' : f.kind} className="in" aria-invalid={inv} value={v ?? ''} onChange={(e) => set(e.target.value)} />
            : <input id={i} className={`in ${f.kind === 'text' ? '' : 'num'}`} aria-invalid={inv} inputMode={f.kind === 'text' ? undefined : 'decimal'} value={v ?? ''} onChange={(e) => set(e.target.value)} />}</Field>;
}
export function These({ label, choices, v, set, bad }: { label: string; choices: [string, string][]; v: number[]; set: (v: number[]) => void; bad?: string }) {
    const [q, setQ] = useState(''), name = new Map(choices), offers = q ? choices.filter(([k, n]) => !v.includes(+k) && n.toLowerCase().includes(q.toLowerCase())).slice(0, 8) : [];
    return <Field label={label} error={bad}>{(i) => <><div className="mb-2 flex flex-wrap gap-2">{v.map((x) => <button key={x} type="button" className="pick flex items-center gap-1 px-2 py-1" onClick={() => set(v.filter((y) => y !== x))}>{name.get(String(x))}<Icon name="x" plain size={14} title={t('সরান', 'Remove')} /></button>)}</div><input id={i} className="in" placeholder={t('নাম বা কোড লিখে Enter', 'Type a name or code, then Enter')} value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); if (offers[0]) { set([...v, +offers[0][0]]); setQ(''); } } }} />{offers.length > 0 && <div className="border border-t-0 border-field">{offers.map(([k, n]) => <button key={k} type="button" className="row" onClick={() => { set([...v, +k]); setQ(''); }}>{n}</button>)}</div>}</>}</Field>;
}
/** A code of the machine against a code of ours, or a test against a rate. */
function Pairs({ f, label, v, set, bad }: { f: FieldOf; label: string; v: Record<string, any>; set: (v: any) => void; bad?: string }) {
    const tests = useLoad<Thing>(f.kind === 'rates' ? 'things/tests' : null), rows = Object.entries(v ?? {}), [k, setK] = useState(''), [a, setA] = useState(''), [h, setH] = useState('');
    const add = () => { if (!k || !a || (f.kind === 'rates' && paisa(a) === null)) return; set({ ...v, [k]: f.kind === 'rates' ? { cost: paisa(a), hours: parseInt(en(h)) || 24 } : { field: a.trim().toUpperCase(), ...(h.trim() ? { factor: en(h).trim() } : {}) } }); setK(''); setA(''); setH(''); }, name = (id: string) => tests.data?.rows.find((r) => String(r.id) === id)?.name ?? id;
    return <fieldset><legend className="mb-1 text-s text-soft">{label}</legend>{rows.map(([x, y]) => <div key={x} className="flex items-center gap-3 border-b border-line py-1"><span className="flex-1">{f.kind === 'rates' ? name(x) : x}</span><span className="num">{f.kind === 'rates' ? `${money(y.cost)}${y.hours ? ` · ${digits(y.hours)} ${t('ঘণ্টা', 'h')}` : ''}` : `${y.field}${y.factor && y.factor !== '1' ? ' × ' + y.factor : ''}`}</span><button type="button" className="quiet" aria-label={t('সরান', 'Remove')} onClick={() => { const n = { ...v }; delete n[x]; set(n); }}><Icon name="x" plain size={16} /></button></div>)}<div className="mt-2 flex flex-wrap gap-2">{f.kind === 'rates' ? <select className="in max-w-60" aria-label={t('টেস্ট', 'Test')} value={k} onChange={(e) => setK(e.target.value)}><option value="">{t('টেস্ট', 'Test')}</option>{tests.data?.rows.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select> : <input className="in max-w-40" aria-label={t('যন্ত্রের কোড', 'Code of the machine')} placeholder={t('যন্ত্রের কোড', 'Machine code')} value={k} onChange={(e) => setK(e.target.value)} />}<input className="in max-w-32" aria-label={f.kind === 'rates' ? t('দর', 'Rate') : t('আমাদের কোড', 'Our code')} placeholder={f.kind === 'rates' ? t('দর', 'Rate') : 'HGB'} value={a} onChange={(e) => setA(e.target.value)} /><input className="in max-w-32" aria-label={f.kind === 'rates' ? t('ঘণ্টা', 'Hours') : t('গুণক', 'Factor')} placeholder={f.kind === 'rates' ? t('ঘণ্টা', 'Hours') : t('গুণক (1)', 'Factor (1)')} value={h} onChange={(e) => setH(e.target.value)} /><button type="button" className="can" onClick={add}>{t('যোগ করুন', 'Add')}</button></div>{bad && <p className="text-s font-semibold text-critical">{bad}</p>}</fieldset>;
}
