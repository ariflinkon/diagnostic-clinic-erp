import { useRef, useState } from 'react';
import { api, useLoad } from '../lib/api';
import { day, digits, money, type Person, sexName, t, useMay, when } from '../lib/base';
import { useKeys, useScan } from '../lib/keys';
import { printPdf } from '../lib/print';
import { Icon } from '../parts/icon';
import { SamplePath, type Way } from '../parts/path';
import { Dialog, Field, Form, State, tell, useBusy } from '../parts/ui';
import { BillView } from './reception';
import { Scans } from './scans';

type Found = { id: number; no: string; patient: Person; due: number; day: string; tests: unknown[] };
type Hand = { id: number; no: string; patient: Person; due: number; net: number; hold: boolean; tests: { order: number; name: string; secret: boolean; state: string; path: Way; report: null | { id: number; no: string; version: number; state: string; printed: number; scan: boolean } }[] };
type Wait = { id: number; no: string; patient: Person; due: number; ready: number; of: number; at: string };
type Old = { id: number; taken_by: string; patient: string; phone: string | null; report: string; test: string; state: string; at: string };

export function Delivery() {
    const [q, setQ] = useState(''), [found, setFound] = useState<Found[] | null>(null), [pick, setPick] = useState<number | null>(null), [bill, setBill] = useState(false), [scans, setScans] = useState(false), [off, setOff] = useState<number[]>([]), [by, setBy] = useState(''), [identity, setIdentity] = useState(false), [asked, setAsked] = useState(false), [busy, run] = useBusy(), box = useRef<HTMLInputElement>(null);
    const hand = useLoad<Hand>(pick ? 'delivery/' + pick : null, 20), h = hand.data, wait = useLoad<Wait[]>(pick ? null : 'ready', 30), old = useLoad<Old[]>('to-tell', 60), may = useMay();
    const seek = (text: string) => run(async () => { const rows = await api<Found[]>('find?q=' + encodeURIComponent(text)); setFound(rows); if (rows.length === 1) choose(rows[0].id); });
    const choose = (id: number) => { setPick(id); setOff([]); setBy(''); setIdentity(false); };
    useScan((c) => { setQ(c); void seek(c); });
    useKeys({ F3: [t('খোঁজার ঘর', 'The search field'), () => { box.current?.focus(); box.current?.select(); }], F10: [t('বাছা রিপোর্ট ছাপুন', 'Print the chosen reports'), () => print()], F9: [t('হাতে দেওয়া হলো', 'Handed over'), () => give()] });
    const ready = (h?.tests ?? []).filter((x) => x.report), chosen = ready.filter((x) => !off.includes(x.report!.id)), secret = chosen.some((x) => x.secret);
    const print = () => { const paper = chosen.filter((x) => !x.report!.scan); if (paper.length) void printPdf('reports/print?ids=' + paper.map((x) => x.report!.id).join(',')); };
    const give = (sure = false) => {
        if (!h || !chosen.length) return;
        if (h.due > 0 && !sure && !asked) return setAsked(true);
        setAsked(false);
        void run(async () => { await api('deliver', { reports: chosen.map((x) => x.report!.id), taken_by: by.trim() || h.patient.name, identity }); tell(t('দেওয়া হয়েছে, লেখা থাকল', 'Handed over and noted')); await hand.again(); box.current?.focus(); });
    };
    return (
        <div className="grid gap-6 p-4 lg:h-full lg:grid-cols-[320px_minmax(0,1fr)]">
            <section className="flex min-h-0 flex-col">
                <Form go={() => q.trim() && seek(q)}><label htmlFor="who" className="mb-1 block text-s text-soft">{t('রসিদ বা লেবেল স্ক্যান, বিল নম্বর, ফোন, নাম', 'Scan, bill number, phone or name')}</label><input id="who" ref={box} autoFocus className="in num border-2 border-wine text-l" style={{ minHeight: 56 }} value={q} onChange={(e) => setQ(e.target.value)} autoComplete="off" /></Form>
                <div className="mt-3 bg-sheet">{found?.length === 0 && <p className="p-4">{t('কিছু পাওয়া যায়নি। নম্বরটি আবার দেখুন।', 'Nothing found. Check the number.')}</p>}{found?.map((b) => <button key={b.id} className={`row ${pick === b.id ? 'pick' : ''}`} onClick={() => choose(b.id)}><span className="min-w-0 flex-1"><strong className="block truncate">{b.patient.name}</strong><span className="num text-s text-soft">{b.no} · {day(b.day)}</span></span>{b.due > 0 && <strong className="num text-s">{t('বাকি', 'Due')} {money(b.due)}</strong>}</button>)}</div>
                <div className="mt-auto pt-6"><button className="can w-full" onClick={() => setScans(true)}><Icon name="scan" />{t('সই করা কাগজ যোগ করুন', 'Add signed papers')}</button>
                    {(old.data?.length ?? 0) > 0 && <div className="mt-4 bg-sheet p-3"><strong>{t(`${digits(old.data!.length)} জনের হাতে পুরোনো রিপোর্ট`, `${old.data!.length} people have an old version`)}</strong><p className="text-s text-soft">{t('ফোনে জানিয়ে নতুনটি নিতে বলুন।', 'Call them and ask to take the new one.')}</p>{old.data!.map((o) => <div key={o.id} className="mt-2 border-t border-line pt-2"><strong>{o.patient}</strong> <span className="num">{o.phone && digits(o.phone)}</span><div className="num text-s text-soft">{o.report} · {o.test} · {when(o.at)}</div><button className="can mt-1" disabled={busy} onClick={() => run(async () => { await api(`to-tell/${o.id}`, {}); await old.again(); })}>{t('জানানো হয়েছে', 'Told')}</button></div>)}</div>}</div>
            </section>
            <section className="min-h-0 bg-sheet p-5 lg:overflow-y-auto">
                {!pick ? <><h1 className="mb-3 text-l">{t('তৈরি, নিতে আসেননি', 'Ready, not fetched yet')}</h1><State of={wait} empty={t('তৈরি সব রিপোর্ট দেওয়া হয়ে গেছে।', 'Every finished report is handed over.')} />{(wait.data?.length ?? 0) > 0 && <table className="grid-table"><thead><tr><th>{t('রোগী', 'Patient')}</th><th>{t('বিল', 'Bill')}</th><th>{t('রিপোর্ট', 'Reports')}</th><th>{t('তৈরি হয়েছে', 'Ready since')}</th><th className="text-right">{t('বাকি', 'Due')}</th></tr></thead><tbody>{wait.data!.map((b) => <tr key={b.id} className="cursor-pointer hover:bg-ground" onClick={() => choose(b.id)}><td><button className="text-left font-semibold">{b.patient.name}</button><div className="num text-s text-soft">{b.patient.phone ? digits(b.patient.phone) : b.patient.code}</div></td><td className="num">{b.no}</td><td className="num">{digits(b.ready)}/{digits(b.of)}{b.ready < b.of && <span className="ml-2 text-s text-soft">{t('বাকিটা চলছে', 'the rest is on its way')}</span>}</td><td className="num">{when(b.at)}</td><td className="num text-right font-semibold">{b.due > 0 ? money(b.due) : t('নেই', 'none')}</td></tr>)}</tbody></table>}</> : <State of={hand} empty="" />}
                {h && <>
                    <div className="flex flex-wrap items-start justify-between gap-4 border-b border-ink pb-4"><div><h2 className="text-xl">{h.patient.name}</h2><p className="num">{h.patient.age}{h.patient.sex && ', ' + sexName(h.patient.sex)} · {h.patient.code} · {h.no}</p></div><div className="text-right">{h.due > 0 ? <><div className="text-s">{t('বাকি', 'Due')}</div><div className="num text-big font-bold">{money(h.due)}</div></> : <strong>{t('টাকা পরিশোধ', 'Paid')}</strong>}{may('bill.view') && <button className="quiet" onClick={() => setBill(true)}>{h.due > 0 ? t('বাকি নিন', 'Take the money') : t('বিল দেখুন', 'See the bill')}</button>}</div></div>
                    {h.hold && <p className="note my-3">{t('এই প্রতিষ্ঠানের নিয়মে বাকি থাকলে রিপোর্ট দেওয়া হয় না। আগে বাকি নিন বা মালিককে বলুন।', 'The rule here is to take the money first.')}</p>}
                    <ul>{h.tests.map((x) => <li key={x.order} className="grid items-center gap-x-4 gap-y-1 border-b border-line py-3 md:grid-cols-[24px_200px_1fr]"><input type="checkbox" aria-label={x.name} disabled={!x.report} checked={!!x.report && !off.includes(x.report.id)} onChange={(e) => setOff(e.target.checked ? off.filter((i) => i !== x.report!.id) : [...off, x.report!.id])} className="h-5 w-5" /><div><strong>{x.name}</strong>{x.report && <div className="num text-s text-soft">{x.report.no}{x.report.version > 1 && ' · ' + t(`সংস্করণ ${digits(x.report.version)}`, `version ${x.report.version}`)}{x.report.scan ? <a className="ml-2 underline" target="_blank" rel="noreferrer" href={`../api/reports/${x.report.id}/scan`}>{t('সই করা কাগজ', 'signed paper')}</a> : x.report.state === 'approved' && <button className="ml-2 underline" onClick={() => run(async () => { await api(`reports/${x.report!.id}/signed`, {}); await hand.again(); })}>{t('হাতে সই হয়েছে', 'signed by hand')}</button>}</div>}</div><SamplePath way={x.path} small /></li>)}</ul>
                    {ready.length > 0 ? <div className="mt-4 grid items-end gap-3 md:grid-cols-[1fr_auto_auto]"><Field label={t('কে নিলেন (খালি রাখলে রোগী নিজে)', 'Taken by, empty for the patient')}>{(i) => <input id={i} className="in" value={by} onChange={(e) => setBy(e.target.value)} />}</Field><button className="can" disabled={!chosen.length} onClick={print}><Icon name="printer" />{t('ছাপুন', 'Print')} <span className="key">F10</span></button><button className="do" disabled={busy || !chosen.length || h.hold || (secret && !identity)} onClick={() => give()}>{t('হাতে দেওয়া হলো', 'Handed over')} <span className="key border-on">F9</span></button>{secret && <label className="flex items-center gap-2 md:col-span-3"><input type="checkbox" checked={identity} onChange={(e) => setIdentity(e.target.checked)} />{t('বিশেষ পরীক্ষা: রোগীর পরিচয় মিলিয়ে নিয়েছি', 'Special test: I checked who this is')}</label>}</div> : <p className="mt-4">{t('এখনো কোনো রিপোর্ট তৈরি হয়নি।', 'No report is ready yet.')}</p>}
                </>}
            </section>
            {asked && h && <Dialog title={t('টাকা বাকি আছে', 'Money is due')} close={() => setAsked(false)}><p className="num mb-4 text-xl">{t('বাকি', 'Due')} {money(h.due)}</p><div className="grid gap-2"><button className="do" autoFocus onClick={() => { setAsked(false); setBill(true); }}>{t('এখন বাকি নিন', 'Take it now')}</button><button className="can" onClick={() => give(true)}>{t('বাকি রেখেই রিপোর্ট দিন', 'Hand over with the due')}</button></div></Dialog>}
            {bill && pick && <BillView id={pick} close={() => { setBill(false); void hand.again(); }} />}{scans && <Scans close={() => { setScans(false); void hand.again(); }} />}
        </div>
    );
}
