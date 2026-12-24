import { useEffect, useRef, useState } from 'react';
import { api, Refusal, useLoad } from '../lib/api';
import { clock, digits, minutes, t, url, useMay, useShared, useWork } from '../lib/base';
import { useKeys, useScan } from '../lib/keys';
import { useOffline } from '../lib/offline';
import { printPdf } from '../lib/print';
import { Icon } from '../parts/icon';
import { type Way } from '../parts/path';
import { Dialog, fail, Field, Form, PinAsk, State, tell } from '../parts/ui';
import { type Order, Reason } from './lab';
import { Scans } from './scans';

type Row = { id: number; state: string; test: string; code: string; dept: string; patient: string; age: string; sex: string | null; bill: string; urgent: boolean; practice: boolean; critical: boolean; late: boolean; promised_at: string | null; own: boolean };
type Review = { id: number; state: string; comment: string | null; problems: { reason: string; message: string }[]; own: boolean; path: Way; kind: string; report: { id: number; no: string; version: number; state: string } | null; signers: { id: number; name: string; title: string | null; registered: boolean; me: boolean }[] };

/** The list on the left, the paper exactly as it will be printed in the middle. */
export function Sign() {
    const list = useLoad<Row[]>('sign', 15), { words } = useShared(), work = useWork(), net = useOffline(), may = useMay(), [pick, setPick] = useState<number | null>(null), [ask, setAsk] = useState<'pin' | 'repeat' | 'correct' | 'withdraw' | null>(null), [done, setDone] = useState<{ id: number; no: string } | null>(null), [scans, setScans] = useState(false), [comment, setComment] = useState(''), [others, setOthers] = useState<number[]>([]), [stamp, bump] = useState(0), frame = useRef<HTMLIFrameElement>(null);
    const now = useLoad<Review>(pick ? 'sign/' + pick : null), r = now.data?.id === pick ? now.data : null, rows = list.data ?? [];
    useEffect(() => { if (!pick && rows[0] && !done) setPick(rows.find((x) => (x as { state?: string }).state !== "entered")?.id ?? rows[0].id); }, [list.data]);
    useEffect(() => { setComment(r?.comment ?? ''); setOthers([]); }, [r?.id]);
    const move = (n: number) => { const i = rows.findIndex((x) => x.id === pick); setDone(null); setPick(rows[(i + n + rows.length) % rows.length]?.id ?? null); };
    const wait = work.org.steps === 3 && r?.state === 'entered', can = r && !['approved', 'delivered'].includes(r.state) && !r.problems.length && !wait && net.net && may('report.approve');
    useKeys({ J: [t('পরের রিপোর্ট', 'Next report'), () => move(1)], K: [t('আগের রিপোর্ট', 'Report before'), () => move(-1)], Enter: [t('অনুমোদন', 'Approve'), () => can && setAsk('pin')], R: [t('আবার পরীক্ষা চাই', 'Ask for a repeat'), () => r && !['approved', 'delivered'].includes(r.state) && setAsk('repeat')], P: [t('শেষ অনুমোদন করা রিপোর্ট ছাপুন', 'Print the last approved report'), () => done && printPdf(`reports/print?ids=${done.id}`)] });
    useScan(() => setScans(true));
    const approve = async (pin: string) => { const rep = await api(`sign/${pick}`, { pin, signers: others, comment: comment || null }); setAsk(null); setDone(rep); tell(t(`${rep.no} অনুমোদন হয়েছে`, `${rep.no} approved`)); const i = rows.findIndex((x) => x.id === pick), next = rows.filter((x) => x.id !== pick); list.set(next); setPick(next[i]?.id ?? next[0]?.id ?? null); void list.again(); };
    return (
        <div className="grid min-h-0 max-lg:overflow-y-auto lg:h-full lg:grid-cols-[290px_minmax(0,1fr)_260px]">
            <section className="flex min-h-0 flex-col border-r border-line bg-sheet" aria-label={t('অপেক্ষার তালিকা', 'Waiting')}>
                <div className="flex items-center justify-between border-b border-line px-3"><strong className="py-3">{t('সই বাকি', 'To sign')} <span className="num">{digits(rows.length)}</span></strong><button className="quiet" onClick={() => setScans(true)}><Icon name="scan" />{t('সই করা কাগজ', 'Signed papers')}</button></div>
                <div className="min-h-0 flex-1 overflow-y-auto"><State of={list} empty={t('সব সই হয়ে গেছে।', 'Everything is signed.')} icon="signature" />{rows.map((x) => <button key={x.id} aria-current={x.id === pick} className={`row ${x.id === pick ? 'pick' : ''}`} onClick={() => { setDone(null); setPick(x.id); }}><span className="min-w-0 flex-1"><strong className="block truncate">{x.patient}</strong><span className="block truncate text-s">{x.test}</span><span className="num block text-s text-soft">{x.bill} · {words.depts[x.dept]}</span></span><span className="text-right text-s">{x.critical && <span className="flag-HH block">{t('বিপজ্জনক', 'Danger')}</span>}{x.practice && <strong className="block">{t('অনুশীলন', 'Practice')}</strong>}{x.urgent && <strong className="block">{t('জরুরি', 'Urgent')}</strong>}{x.late ? <span className="num font-semibold text-high">{t('দেরি', 'late')} {minutes(Math.floor((Date.now() - +new Date(x.promised_at!)) / 6e4))}</span> : x.promised_at && <span className="num text-soft">{clock(x.promised_at)}</span>}</span></button>)}</div>
            </section>
            <section className="flex min-h-[70vh] flex-col items-center bg-shade p-4 lg:min-h-0" aria-label={t('রিপোর্ট', 'Report')}>{pick ? <iframe key={`${pick}-${stamp}`} ref={frame} title={t('যেমন ছাপা হবে', 'As it will be printed')} src={url(`api/sign/${pick}/paper`)} className="h-full w-full max-w-[860px] flex-1 border-0 bg-[#fff]" /> : <p className="m-auto">{list.data ? t('কোনো রিপোর্ট বাছা নেই।', 'No report chosen.') : ''}</p>}</section>
            <aside className="flex min-h-0 flex-col gap-3 bg-sheet p-4 lg:overflow-y-auto">
                {pick && <State of={now} empty="" />}
                {r && <>
                    {r.problems.map((p, i) => <p key={i} className={p.reason === 'FETAL_SEX' || p.reason === 'DELTA' || p.reason === 'QC' ? 'stop' : 'note'}>{p.message}</p>)}
                    {wait && <p className="note">{t('টেকনিক্যাল যাচাই বাকি। আগে টেকনোলজিস্ট যাচাই করবেন।', 'The technical check comes first.')}</p>}{!net.net && <p className="note">{t('ইন্টারনেট ছাড়া অনুমোদন হয় না।', 'Nothing is approved without internet.')}</p>}
                    {r.own && <p className="note">{t('ফলটি আপনি নিজেই লিখেছেন। অনুমোদন করলে তা লেখা থাকবে।', 'You entered this result yourself; that will be noted.')}</p>}
                    {!['approved', 'delivered'].includes(r.state) ? <>
                        <Field label={t('মন্তব্য (রিপোর্টে ছাপা হবে)', 'Comment on the report')}>{(i) => <textarea id={i} className="in" rows={4} value={comment} onChange={(e) => setComment(e.target.value)} />}</Field>
                        {r.signers.filter((s) => !s.me).length > 0 && <fieldset><legend className="mb-1 text-s text-soft">{t('সঙ্গে আর কার সই', 'Who signs with you')}</legend>{r.signers.filter((s) => !s.me).map((s) => <label key={s.id} className="flex items-start gap-2 py-1"><input type="checkbox" className="mt-1" checked={others.includes(s.id)} onChange={(e) => setOthers(e.target.checked ? [...others, s.id] : others.filter((x) => x !== s.id))} /><span>{s.name}<span className="block text-s text-soft">{s.registered ? t('বিএমডিসি নিবন্ধিত', 'BMDC registered') : s.title}</span></span></label>)}</fieldset>}
                        <button className="do" disabled={!can} onClick={() => setAsk('pin')}><Icon name="signature" />{t('অনুমোদন', 'Approve')} <span className="key border-on">Enter</span></button><button className="can" onClick={() => setAsk('repeat')}>{t('আবার পরীক্ষা চাই', 'Ask for a repeat')}</button>
                    </> : r.report && <><p>{t('অনুমোদিত', 'Approved')}: <strong className="num">{r.report.no}</strong>, {t('সংস্করণ', 'version')} {digits(r.report.version)}</p><button className="do" onClick={() => printPdf(`reports/print?ids=${r.report!.id}`)}><Icon name="printer" />{t('ছাপুন', 'Print')}</button><button className="can" onClick={() => setAsk('correct')}>{t('সংশোধন', 'Correct')}</button><button className="can" onClick={() => setAsk('withdraw')}>{t('প্রত্যাহার', 'Withdraw')}</button></>}
                    <div className="mt-2 border-t border-line pt-3">{r.path.steps.filter((s) => s.at).map((s) => <div key={s.key} className="flex justify-between text-s"><span>{({ billed: t('বিল', 'Billed'), taken: t('নমুনা', 'Taken'), received: t('ল্যাবে', 'In lab'), entered: t('ফল', 'Result'), verified: t('যাচাই', 'Verified'), signed: t('সই', 'Signed'), delivered: t('ডেলিভারি', 'Delivered') } as any)[s.key]}</span><span className="num text-soft">{s.by} {clock(s.at!)}</span></div>)}</div>
                </>}
                {done && <div className="mt-auto border-t border-ink pt-3"><p className="mb-2">{t('এইমাত্র', 'Just now')}: <strong className="num">{done.no}</strong></p><div className="flex gap-2"><button className="can flex-1" onClick={() => printPdf(`reports/print?ids=${done.id}`)}><Icon name="printer" />{t('ছাপুন', 'Print')} <span className="key">P</span></button></div></div>}
            </aside>
            {ask === 'pin' && r && <PinAsk title={t('অনুমোদন', 'Approve')} close={() => setAsk(null)} go={approve} />}
            {ask === 'repeat' && r && <Reason title={t('কেন আবার পরীক্ষা', 'Why repeat it')} close={() => setAsk(null)} go={async (reason) => { await api(`orders/${r.id}/repeat`, { reason }); setAsk(null); setPick(null); await list.again(); }} />}
            {ask === 'correct' && r?.report && <Correct order={r.id} report={r.report.id} close={() => setAsk(null)} done={() => { setAsk(null); bump(stamp + 1); void now.again(); }} />}{ask === 'withdraw' && r?.report && <Withdraw report={r.report.id} close={() => setAsk(null)} done={() => { setAsk(null); void now.again(); void list.again(); }} />}
            {scans && <Scans close={() => setScans(false)} />}
        </div>
    );
}
/** An approved report is never changed. A correction is a new version beside the old one, and whoever has the old one is told. */
export function Correct({ order, report, close, done }: { order: number; report: number; close: () => void; done: () => void }) {
    const got = useLoad<Order>('orders/' + order), [v, set] = useState<Record<string, string>>({}), [reason, setReason] = useState(''), [pin, setPin] = useState(false), o = got.data;
    if (pin) return <PinAsk title={t('নতুন সংস্করণ অনুমোদন', 'Approve the new version')} close={() => setPin(false)} go={async (p) => { await api(`reports/${report}/correct`, { pin: p, values: v, reason }); tell(t('নতুন সংস্করণ হয়েছে। যিনি পুরোনোটি নিয়েছেন তাঁকে জানানোর তালিকায় উঠেছে।', 'A new version is made. Whoever has the old one is on the list to be told.')); done(); }} />;
    return <Dialog wide title={t('সংশোধন: নতুন সংস্করণ', 'Correction: a new version')} close={close}><State of={got} empty="" /><Form go={() => { if (reason.trim().length < 5) return fail(new Refusal(t('কেন সংশোধন, তা লিখুন।', 'Write why.'), 'REASON', 422)); setPin(true); }}><table className="w-full"><tbody>{o?.fields.filter((f) => !f.formula).map((f) => <tr key={f.id} className="border-b border-line"><td className="py-1">{f.name}</td><td className="num">{f.result?.value}</td><td className="w-40 py-1">{f.kind === 'choice' ? <select className="in" aria-label={f.name} value={v[f.code] ?? f.result?.value ?? ''} onChange={(e) => set({ ...v, [f.code]: e.target.value })}>{f.choices?.map((c) => <option key={c}>{c}</option>)}</select> : <input className="in num" aria-label={f.name} value={v[f.code] ?? f.result?.value ?? ''} onChange={(e) => set({ ...v, [f.code]: e.target.value })} />}</td><td className="num pl-2 text-s text-soft">{f.unit}</td></tr>)}</tbody></table><div className="mt-3"><Field label={t('কেন সংশোধন (রিপোর্টে লেখা থাকবে)', 'Why, written on the report')}>{(i) => <textarea id={i} className="in" value={reason} onChange={(e) => setReason(e.target.value)} />}</Field></div><button className="do mt-3">{t('এগিয়ে যান', 'Go on')}</button></Form></Dialog>;
}
function Withdraw({ report, close, done }: { report: number; close: () => void; done: () => void }) {
    const [reason, set] = useState(''), [pin, setPin] = useState(false);
    return pin ? <PinAsk title={t('রিপোর্ট প্রত্যাহার', 'Withdraw the report')} close={close} go={async (p) => { await api(`reports/${report}/withdraw`, { pin: p, reason }); done(); }} /> : <Dialog title={t('রিপোর্ট প্রত্যাহার', 'Withdraw the report')} close={close}><p>{t('রোগীর লিংক ও QR সঙ্গে সঙ্গে "প্রত্যাহার করা হয়েছে" দেখাবে।', 'The link and the QR will say it is withdrawn, at once.')}</p><Form go={() => setPin(true)}><Field label={t('কারণ', 'Reason')}>{(i) => <textarea id={i} autoFocus className="in" value={reason} onChange={(e) => set(e.target.value)} />}</Field><button className="do mt-3" disabled={reason.trim().length < 5}>{t('এগিয়ে যান', 'Go on')}</button></Form></Dialog>;
}
