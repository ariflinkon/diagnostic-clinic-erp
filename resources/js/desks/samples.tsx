import { useEffect, useMemo, useRef, useState } from 'react';
import { api, Refusal, useLoad } from '../lib/api';
import { clock, digits, en, minutes, type Person, sexName, t, useMay, useShared, useWork, when } from '../lib/base';
import { useKeys, useScan } from '../lib/keys';
import { add, useOffline } from '../lib/offline';
import { printPdf } from '../lib/print';
import { Homes } from '../parts/special';
import { Icon, Tube } from '../parts/icon';
import { Dialog, fail, Field, Form, State, tell, useBusy } from '../parts/ui';
import { Tokens } from './reception';

export type Sample = {
    id: number; barcode: string; state: string; tube: string | null; specimen: string | null; dept: string; bill: string; bill_id: number; patient: Person; tests: string[]; orders: number[]; prep: string[]; urgent: boolean; practice: boolean; promised_at: string | null; late: boolean; again: boolean;
    taken_at: string | null; received_at: string | null; created_at: string; taker: string | null; rack: string | null; slot: number | null; shelf: string | null; keep_until?: string; story?: { what: string; at: string; by: string | null }[];
};
const STATES = (): Record<string, string> => ({ waiting: t('নেওয়া বাকি', 'To take'), taken: t('নেওয়া হয়েছে', 'Taken'), sent: t('ল্যাবের পথে', 'On the way'), received: t('ল্যাবে', 'In the lab'), testing: t('পরীক্ষা চলছে', 'Being tested'), stored: t('ফ্রিজে রাখা', 'Stored'), rejected: t('বাতিল', 'Rejected'), retaken: t('আবার নেওয়া', 'Taken again'), discarded: t('ফেলা হয়েছে', 'Discarded'), cancelled: t('বাতিল', 'Cancelled') });

/** A label is scanned; the sample opens with what comes next. Everything that waits stands beside it, the late ones first. */
export function Samples() {
    const { words } = useShared(), may = useMay(), work = useWork(), net = useOffline(), list = useLoad<Sample[]>('samples', 15);
    const [code, setCode] = useState(''), [now, setNow] = useState<Sample | null>(null), [bad, setBad] = useState(false), [tab, setTab] = useState<'waiting' | 'way' | 'lab' | 'stored' | 'home'>(may('sample.take') ? 'waiting' : 'way'), [tokens, setTokens] = useState(false), [busy, run] = useBusy(), box = useRef<HTMLInputElement>(null);
    const stored = useLoad<Sample[]>(tab === 'stored' && may('result.write') ? 'stored' : null);
    const all = list.data ?? [], groups = { waiting: all.filter((s) => s.state === 'waiting'), way: all.filter((s) => ['taken', 'sent'].includes(s.state)), lab: all.filter((s) => ['received', 'testing'].includes(s.state)), stored: stored.data ?? [], home: [] as Sample[] };
    const open = (barcode: string) => run(async () => { const c = en(barcode).replace(/\D/g, ''); setCode(''); setBad(false); if (!c) return; const local = all.find((s) => s.barcode === c); if (!net.net && local) return setNow(local); setNow(await api<Sample>('samples/' + c)); });
    useScan(open);
    const step = (s: Sample, what: string, body: Record<string, unknown> = {}, said = '') => run(async () => {
        try {
            const next = await api<Sample>(`samples/${s.barcode}/${what}`, body);
            setNow(['take', 'receive'].includes(what) ? next : null);
            if (what === 'receive') tell(t(`র‍্যাকের ${digits(next.slot ?? 0)} নম্বর খোপে রাখুন`, `Put it in place ${next.slot} of the rack`)); else said && tell(said);
        } catch (e) {
            if ((e as Refusal).reason !== 'OFFLINE' || what !== 'take') throw e;
            await add(work.org.id, `samples/${s.barcode}/take`, { ...body, at: new Date().toISOString() }, `${s.barcode} · ${t('নমুনা নেওয়া', 'sample taken')}`);
            list.set(all.map((x) => (x.id === s.id ? { ...x, state: 'taken' } : x)));
            setNow(null);
        }
        box.current?.focus();
        void list.again();
    });
    const [chosen, setChosen] = useState(false);
    useEffect(() => { if (list.data && !chosen && !groups[tab].length) { const full = (['waiting', 'way', 'lab'] as const).find((k) => groups[k].length); full && setTab(full); } }, [list.data]);
    const order = ((): Sample[] => groups[tab])(), away = useMemo(() => groups.way.filter((s) => s.taken_at && Date.now() - +new Date(s.taken_at) > 30 * 6e4).length, [list.data]);
    useKeys({ F3: [t('লেবেল স্ক্যানের ঘর', 'The scan field'), () => box.current?.focus()], F7: [t('লাইনের টোকেন', 'Tokens'), () => setTokens(true)] });
    const main = now && (now.state === 'waiting' && may('sample.take') ? 'take' : ['taken', 'sent'].includes(now.state) && may('sample.receive') ? 'receive' : null);
    return (
        <div className="glove grid gap-6 p-4 lg:h-full lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
            <section className="lg:overflow-y-auto">
                <Form go={() => open(code)}><label htmlFor="scan" className="mb-1 block text-s text-soft">{t('টিউবের লেবেল স্ক্যান করুন', 'Scan the label of the tube')}</label><input id="scan" ref={box} autoFocus className="in num border-2 border-wine text-xl" style={{ minHeight: 60 }} inputMode="numeric" autoComplete="off" value={code} onChange={(e) => setCode(e.target.value)} /></Form>
                {now ? (
                    <div className="mt-4 bg-sheet p-5">
                        <div className="flex items-start gap-4"><Tube tube={now.tube} specimen={now.specimen} colours={words.tubes} size={64} /><div className="min-w-0 flex-1"><div className="text-xl font-bold">{now.patient.name}</div><div className="num text-l">{now.patient.age}{now.patient.sex && ', ' + sexName(now.patient.sex)}</div><div className="num text-soft">{now.patient.code} · {now.bill} · {now.barcode}</div></div><strong>{STATES()[now.state]}</strong></div>
                        <p className="mt-3">{now.tube ? words.tubes[now.tube]?.name : words.specimens[now.specimen ?? '']}: <strong>{now.tests.join(', ').toUpperCase()}</strong>{now.practice && <strong className="ml-3 border border-ink px-1">{t('অনুশীলন', 'Practice')}</strong>}{now.urgent && <strong className="ml-3">{t('জরুরি', 'Urgent')}</strong>}{now.again && <strong className="ml-3 text-high">{t('আবার নেওয়া নমুনা', 'Second sample')}</strong>}</p>
                        {now.state === 'waiting' && now.prep.map((p) => <p key={p} className="note mt-3">{t('জিজ্ঞেস করুন: ', 'Ask: ')}{p}</p>)}
                        {(now.patient.allergies || now.patient.conditions) && <p className="mt-2 font-semibold text-high">{[now.patient.allergies, now.patient.conditions].filter(Boolean).join(' · ')}</p>}
                        {main === 'take' && <button autoFocus className="do mt-5 w-full" disabled={busy} onClick={() => step(now, 'take', { identity: true })}><Icon name="syringe" />{t('নাম ও বয়স মিলেছে, নমুনা নেওয়া হলো', 'Name and age match, sample taken')}</button>}
                        {main === 'receive' && <button autoFocus className="do mt-5 w-full" disabled={busy} onClick={() => step(now, 'receive')}><Icon name="rack" />{t('ল্যাবে গ্রহণ করুন', 'Receive in the laboratory')}</button>}
                        <div className="mt-3 flex flex-wrap gap-2">
                            {now.state === 'taken' && may('sample.take') && <button className="can" disabled={busy} onClick={() => step(now, 'send', {}, t('পাঠানো হয়েছে', 'Sent'))}><Icon name="truck" />{t('অন্য শাখার ল্যাবে পাঠান', 'Send to another branch')}</button>}
                            {['taken', 'sent', 'received', 'testing'].includes(now.state) && may('sample.receive') && <button className="can" onClick={() => setBad(true)}>{t('নমুনা চলবে না', 'The sample is not usable')}</button>}
                            {['received', 'testing'].includes(now.state) && may('sample.receive') && <Store go={(shelf, days) => step(now, 'store', { shelf, days }, t('রাখা হয়েছে', 'Stored'))} />}
                            {now.state === 'stored' && may('sample.receive') && <button className="can" onClick={() => step(now, 'discard', {}, t('ফেলা হয়েছে', 'Discarded'))}><Icon name="waste" />{t('ফেলে দেওয়া হলো', 'Discarded')}</button>}
                            <button className="can" onClick={() => printPdf(`bills/${now.bill_id}/labels?sample=${now.id}`)}><Icon name="label" />{t('লেবেল আবার', 'Label again')}</button>
                        </div>
                        {now.story && <ol className="mt-4 border-t border-line pt-2">{now.story.map((x, i) => <li key={i} className="flex gap-3 py-0.5 text-s"><span className="num w-24 text-soft">{when(x.at)}</span><span className="flex-1">{STORY()[x.what] ?? x.what}</span><span>{x.by}</span></li>)}</ol>}
                    </div>
                ) : <p className="mt-6 text-soft">{may('sample.receive') ? t('স্ক্যান করলে নমুনা র‍্যাকে বসবে, খোপের নম্বর এখানে আসবে।', 'A scan puts the sample in the rack and shows its place.') : t('রোগী সামনে থাকতেই লেবেল লাগিয়ে স্ক্যান করুন।', 'Label and scan while the patient is beside you.')}</p>}
            </section>
            <section className="flex min-h-0 flex-col bg-sheet">
                <div className="flex flex-wrap border-b border-ink" role="tablist">{([['waiting', t('নেওয়া বাকি', 'To take')], ['way', t('ল্যাবের পথে', 'On the way')], ['lab', t('ল্যাবে', 'In the lab')], ...(work.org.home ? [['home', t('বাড়ি থেকে', 'At home')]] : []), ...(may('result.write') ? [['stored', t('ফ্রিজে', 'Stored')]] : [])] as [typeof tab, string][]).map(([k, n]) => <button key={k} role="tab" aria-selected={tab === k} className={`min-h-12 px-4 ${tab === k ? 'pick font-semibold' : ''}`} onClick={() => (setChosen(true), setTab(k))}>{n} {k !== 'stored' && k !== 'home' && <span className="num">{digits(groups[k].length)}</span>}</button>)}<div className="flex-1" /><button className="quiet" onClick={() => setTokens(true)}><Icon name="serial" />{t('টোকেন', 'Tokens')}</button></div>
                {tab === 'way' && away > 0 && <p className="note m-3">{t(`${digits(away)}টি নমুনা নেওয়ার ৩০ মিনিট পরেও ল্যাবে পৌঁছায়নি।`, `${away} samples were taken over 30 minutes ago and have not arrived.`)}</p>}
                <div className="min-h-0 flex-1 overflow-y-auto">
                    {tab === 'home' ? <Homes open={open} /> : <><State of={tab === 'stored' ? stored : list} empty={t('এখানে কিছু নেই।', 'Nothing here.')} />{(tab === 'stored' ? stored.data : list.data) && order.length === 0 && <p className="p-8 text-center">{t('সব হয়ে গেছে, এখানে কিছু বাকি নেই।', 'All done, nothing waits here.')}</p>}
                    {order.map((s) => <button key={s.id} className={`row ${now?.id === s.id ? 'pick' : ''}`} onClick={() => setNow(s)}><Tube tube={s.tube} specimen={s.specimen} colours={words.tubes} size={28} /><span className="min-w-0 flex-1"><strong className="block truncate">{s.patient.name}</strong><span className="num block truncate text-s text-soft">{s.bill} · {s.tests.join(' ')}{s.shelf && ' · ' + s.shelf}</span></span><span className="num text-right text-s">{s.urgent && <strong className="block">{t('জরুরি', 'Urgent')}</strong>}{tab === 'stored' ? s.keep_until : <span className={s.late ? 'font-semibold text-high' : 'text-soft'}>{s.late ? t('দেরি ', 'Late ') + minutes(Math.floor((Date.now() - +new Date(s.promised_at!)) / 6e4)) : s.promised_at && clock(s.promised_at)}</span>}</span></button>)}</>}
                </div>
            </section>
            {bad && now && <Dialog title={t('নমুনা কেন চলবে না', 'Why the sample is not usable')} close={() => setBad(false)}><p className="mb-3">{t('রোগীর কাছ থেকে আবার নমুনা নিতে হবে, বিনা খরচে। কাউন্টার সঙ্গে সঙ্গে জানবে।', 'The patient gives another sample, free. The counter knows at once.')}</p><div className="grid gap-2">{Object.entries(words.reasons).map(([k, n]) => <button key={k} className="can glove justify-start" disabled={busy} onClick={() => { setBad(false); void step(now, 'reject', { reason: k }, t('আবার নমুনা চাওয়া হয়েছে', 'Another sample was asked for')); }}>{n}</button>)}</div></Dialog>}
            {tokens && <Tokens only="sample" close={() => setTokens(false)} />}
        </div>
    );
}
const STORY = (): Record<string, string> => ({ taken: t('নমুনা নেওয়া', 'Taken'), sent: t('পাঠানো', 'Sent'), received: t('ল্যাবে গ্রহণ', 'Received'), rejected: t('বাতিল', 'Rejected'), stored: t('রাখা', 'Stored'), discarded: t('ফেলা', 'Discarded'), testing: t('পরীক্ষা শুরু', 'Testing'), retaken: t('আবার নেওয়া', 'Taken again') });
function Store({ go }: { go: (shelf: string, days: number | null) => void }) {
    const [open, set] = useState(false), [shelf, setShelf] = useState(localStorage.getItem('shelf') ?? ''), [days, setDays] = useState('');
    return <><button className="can" onClick={() => set(true)}>{t('ফ্রিজে রাখুন', 'Store')}</button>{open && <Dialog title={t('কোথায় রাখলেন', 'Where is it kept')} close={() => set(false)}><Form className="grid gap-3" go={() => { if (!shelf.trim()) return fail(new Refusal(t('ফ্রিজ ও তাক লিখুন।', 'Write the fridge and shelf.'), 'SHELF', 422)); localStorage.setItem('shelf', shelf); set(false); go(shelf, parseInt(en(days)) || null); }}><Field label={t('ফ্রিজ ও তাক', 'Fridge and shelf')}>{(i) => <input id={i} autoFocus className="in" value={shelf} onChange={(e) => setShelf(e.target.value)} />}</Field><Field label={t('কত দিন (খালি রাখলে সেটিংস অনুযায়ী)', 'Days, empty for the setting')}>{(i) => <input id={i} className="in num" value={days} onChange={(e) => setDays(e.target.value)} />}</Field><button className="do">{t('রাখুন', 'Store')}</button></Form></Dialog>}</>;
}
