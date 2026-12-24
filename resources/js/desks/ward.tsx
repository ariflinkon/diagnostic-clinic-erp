import { useMemo, useState } from 'react';
import { api, Refusal, useLoad } from '../lib/api';
import { digits, en, isoDay, money, paisa, type Person, sexName, t, url, useMay, uuid, when } from '../lib/base';
import { useKeys } from '../lib/keys';
import { printPdf } from '../lib/print';
import { Icon } from '../parts/icon';
import { Dialog, Field, Form, State, tell, useBusy } from '../parts/ui';
import { WAYS } from './reception';
import { type Cut, CutRow, Stay } from './ward-stay';

export type Bed = { id: number; ward: string; label: string; kind: string; rate: number; col: number; row: number; state: 'free' | 'busy' | 'cleaning'; in: { id: number | null; no: string; name: string; age: string; sex: string | null; doctor: string; state: string; days: number; late: number } | null };
export type Doc = { id: number; name: string; title: string | null; bmdc: boolean };
export type Pack = { id: number; name: string; price: number; includes: string; excludes: string; bed_days: number; drugs: boolean; operation: boolean };
export type Plan = { beds: Bed[]; doctors: Doc[]; packages: Pack[]; consents: Record<string, string>; ways: Record<string, string> };
export const STANDS: Record<string, () => string> = { admitted: () => t('ভর্তি', 'Admitted'), treated: () => t('চিকিৎসা চলছে', 'In care'), discharge_ordered: () => t('ছাড়পত্রে সই হয়েছে', 'Discharge signed'), settled: () => t('হিসাব শেষ', 'Bill closed'), referred: () => t('রেফার', 'Referred'), left: () => t('নিজ ইচ্ছায় যাচ্ছেন', 'Leaving by choice'), died: () => t('মৃত্যু', 'Died'), discharged: () => t('চলে গেছেন', 'Left') };

/** The wards drawn as they are built. A bed is pressed, not looked up in a list. */
export function Ward() {
    const may = useMay(), plan = useLoad<Plan>('ward', 20), [open, setOpen] = useState<number | null>(null), [take, setTake] = useState<Bed | null | true>(null), [clean, setClean] = useState<Bed | null>(null), [q, setQ] = useState(''), [tab, setTab] = useState<'plan' | 'cuts' | 'book'>('plan');
    const beds = plan.data?.beds ?? [], wards = useMemo(() => { const n = (w: string) => beds.filter((b) => b.ward === w).length; return [...new Set(beds.map((b) => b.ward))].sort((a, b) => n(b) - n(a)); }, [beds]), free = beds.filter((b) => b.state === 'free'), late = beds.reduce((n, b) => n + (b.in?.late ?? 0), 0), dirty = beds.filter((b) => b.state === 'cleaning').length;
    const hit = (b: Bed) => q.trim() !== '' && [b.label, b.in?.name, b.in?.no].some((x) => x?.toLowerCase().includes(en(q).trim().toLowerCase()));
    useKeys({ F2: [t('নতুন ভর্তি', 'New admission'), () => may('admit') && !open && setTake(true)] });
    const press = (b: Bed) => (b.state === 'free' ? may('admit') && setTake(b) : b.state === 'cleaning' ? (may('admit') || may('ward.write')) && setClean(b) : b.in?.id && setOpen(b.in.id));
    if (open && plan.data) return <Stay id={open} plan={plan.data} beds={beds} go={setOpen} close={() => { setOpen(null); void plan.again(); }} />;
    const tabs: [typeof tab, string][] = [['plan', t('বেডের নকশা', 'Beds')], ...((may('ward.view') || may('ward.order')) ? [['cuts', t('আজকের OT', 'Operations')] as [typeof tab, string]] : []), ...((may('stock') || may('licence') || may('audit')) ? [['book', t('নিয়ন্ত্রিত ওষুধের খাতা', 'Controlled medicines')] as [typeof tab, string]] : [])];
    return (
        <div className="flex h-full min-h-0 flex-col">
            <header className="flex flex-wrap items-end gap-x-8 gap-y-3 border-b border-line bg-sheet px-5 py-3">
                <p className="flex items-baseline gap-2"><strong className="num text-big leading-none">{plan.data ? digits(free.length) : '…'}</strong><span className="text-l">{t('বেড খালি', 'beds free')}</span></p>
                <p className="num pb-1 text-soft">{t(`${digits(beds.length)}টির মধ্যে`, `of ${beds.length}`)}{dirty > 0 && t(` · ${digits(dirty)}টি পরিষ্কার হচ্ছে`, ` · ${dirty} being cleaned`)}{late > 0 && <strong className="text-high"> · {t(`${digits(late)}টি ওষুধের সময় পেরিয়েছে`, `${late} doses are late`)}</strong>}</p>
                <span className="flex-1" />
                <label className="relative w-56"><span className="sr-only">{t('নাম, বেড বা ভর্তি নম্বর', 'Name, bed or number')}</span><input className="in" placeholder={t('নাম, বেড বা ভর্তি নম্বর', 'Name, bed or number')} value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => { const b = beds.find((x) => hit(x) && x.in?.id); if (e.key === 'Enter' && b) setOpen(b.in!.id); }} /></label>
                {may('admit') && <button className="do" onClick={() => setTake(true)}><Icon name="bed" />{t('নতুন ভর্তি', 'New admission')} <span className="key border-on">F2</span></button>}
            </header>
            {tabs.length > 1 && <nav className="flex overflow-x-auto border-b border-line bg-sheet px-3">{tabs.map(([k, n]) => <button key={k} aria-current={tab === k} className={`min-h-11 px-4 whitespace-nowrap max-sm:px-2 ${tab === k ? 'pick font-semibold' : ''}`} onClick={() => setTab(k)}>{n}</button>)}</nav>}
            <div className="min-h-0 flex-1 overflow-y-auto p-5">
                {tab === 'cuts' ? <Cuts open={setOpen} /> : tab === 'book' ? <Book /> : <>
                    <State of={{ ...plan, data: beds }} icon="bed" empty={t('এখনো কোনো বেড লেখা নেই। সেটিংসে "বেড ও কেবিন"-এ ওয়ার্ড অনুযায়ী বেড যোগ করুন।', 'No bed is written yet. Add them under "Beds" in the settings.')} first={may('settings') && <a className="do" href={url('settings/beds')}>{t('বেড যোগ করুন', 'Add beds')}</a>} />
                    <div className="flex flex-wrap items-start gap-x-10 gap-y-7">{wards.map((w) => { const own = beds.filter((b) => b.ward === w); return <section key={w} aria-label={w}><h2 className="mb-2 text-m">{w} <span className="num font-normal text-soft">{t(`${digits(own.filter((b) => b.state === 'free').length)} খালি`, `${own.filter((b) => b.state === 'free').length} free`)}</span></h2><div className="grid gap-4 border-2 border-soft/50 bg-sheet p-4" style={{ gridTemplateColumns: `repeat(${Math.max(...own.map((b) => b.col))}, minmax(0, 152px))` }}>{own.map((b) => <Place key={b.id} b={b} hit={hit(b)} press={() => press(b)} />)}</div></section>; })}</div>
                    {beds.length > 0 && <p className="mt-6 flex flex-wrap gap-6 text-s text-soft">{([['free', t('খালি', 'Free')], ['busy', t('রোগী আছেন', 'Taken')], ['cleaning', t('পরিষ্কার হচ্ছে', 'Being cleaned')]] as const).map(([k, n]) => <span key={k} className="flex items-center gap-2"><i className={`bed-${k} inline-block h-5 w-8`} />{n}</span>)}</p>}
                </>}
            </div>
            {take && plan.data && <Admit bed={take === true ? null : take} plan={plan.data} close={() => setTake(null)} done={(id) => { setTake(null); void plan.again(); setOpen(id); }} />}
            {clean && <CleanAsk b={clean} close={() => setClean(null)} done={() => { setClean(null); void plan.again(); }} />}
        </div>
    );
}

/** One bed from above: the pillow at the top, the name on the sheet. A cabin has walls. */
function Place({ b, hit, press }: { b: Bed; hit: boolean; press: () => void }) {
    return <button style={{ gridColumn: b.col, gridRow: b.row }} onClick={press} disabled={b.state === 'busy' && !b.in?.id} aria-label={`${b.label}, ${b.state === 'free' ? t('খালি', 'free') : b.state === 'cleaning' ? t('পরিষ্কার হচ্ছে', 'being cleaned') : (b.in?.name ?? t('রোগী আছেন', 'taken'))}`}
        className={`bed-${b.state} ${b.kind === 'cabin' ? 'cabin' : ''} ${hit ? 'outline-3 outline-wine' : ''} relative flex h-24 flex-col p-2 pt-6 text-left`}>
        <span className="num absolute top-0.5 left-2 text-s font-bold">{b.label}</span>{b.in && b.in.id && b.in.late > 0 && <span className="num absolute top-0.5 right-2 flex items-center gap-1 text-s font-bold text-high" title={t(`${digits(b.in.late)}টি ওষুধের সময় পেরিয়েছে`, `${b.in.late} doses are late`)}><Icon name="syringe" size={14} />{digits(b.in.late)}<span className="max-sm:hidden">{t('বাকি', 'due')}</span></span>}
        {b.state === 'busy' ? (b.in?.id ? <><strong className="line-clamp-2 leading-tight">{b.in.name}</strong><span className="num mt-auto truncate text-s">{b.in.age} · {t(`${digits(b.in.days)} দিন`, `day ${b.in.days}`)}{['discharge_ordered', 'settled', 'left', 'referred', 'died'].includes(b.in.state) && ' · ' + STANDS[b.in.state]()}</span></> : <span className="text-s">{t('রোগী আছেন', 'Taken')}</span>) : <span className="mt-auto text-s text-soft">{b.state === 'free' ? money(b.rate) : t('পরিষ্কার হচ্ছে', 'Being cleaned')}</span>}
    </button>;
}
function CleanAsk({ b, close, done }: { b: Bed; close: () => void; done: () => void }) {
    const [busy, run] = useBusy();
    return <Dialog title={t(`বেড ${b.label}`, `Bed ${b.label}`)} close={close}><p className="mb-4">{t('চাদর বদলানো ও জীবাণুমুক্ত করা শেষ হলে বেডটি আবার খালি দেখাবে।', 'Once the sheets are changed and it is disinfected, the bed is free again.')}</p><button className="do glove w-full" disabled={busy} onClick={() => run(async () => { await api(`ward/beds/${b.id}`, { clean: true }); done(); })}>{t('পরিষ্কার শেষ, বেড খালি', 'Clean, the bed is free')}</button></Dialog>;
}

function Admit({ bed, plan, close, done }: { bed: Bed | null; plan: Plan; close: () => void; done: (id: number) => void }) {
    const [q, setQ] = useState(''), [who, setWho] = useState<Person | null>(null), [id] = useState(uuid), [busy, run] = useBusy(), found = useLoad<Person[]>(q.trim().length > 2 && !who ? 'patients?q=' + encodeURIComponent(q) : null), phone = /^[\d+\s-]+$/.test(en(q)) ? en(q).replace(/\D/g, '') : '';
    const [v, set] = useState({ name: '', age: '', sex: '', bed_id: bed?.id ?? 0, doctor_id: 0, package_id: 0, guardian: '', guardian_phone: '', reason: '', advance: '', method: 'cash', signed: false }), put = (x: Partial<typeof v>) => set((o) => ({ ...o, ...x }));
    const free = plan.beds.filter((b) => b.state === 'free'), pack = plan.packages.find((p) => p.id === v.package_id), advance = v.advance.trim() ? paisa(v.advance) : 0;
    const go = () => run(async () => {
        try { const a = await api('ward/admissions', { uuid: id, ...(who ? { patient_id: who.id } : { patient: { name: v.name || (phone ? '' : q), phone: phone || null, age: en(v.age) || null, sex: v.sex || null, new_for_sure: (found.data?.length ?? 0) > 0 } }), doctor_id: v.doctor_id, bed_id: v.bed_id, package_id: v.package_id || null, guardian: v.guardian, guardian_phone: v.guardian_phone || null, reason: v.reason || null, consents: v.signed ? ['admission'] : [], advance, method: v.method }); tell(t(`ভর্তি হলো, ${a.no}`, `Admitted, ${a.no}`)); void printPdf(`ward/admissions/${a.id}/paper/wrist`); done(a.id); }
        catch (e) { const r = e as Refusal; if (r.reason === 'ALIKE') { setWho(r.data.patients[0]); return tell(t('একই ফোনে কাছাকাছি নামের রোগী আছে। তাঁকে বাছা হয়েছে, ঠিক না হলে "অন্য জন" চাপুন।', 'Somebody alike is known on this phone and was chosen. Press "Somebody else" if wrong.')); } throw e; }
    });
    return <Dialog wide title={t('নতুন ভর্তি', 'New admission')} close={close}><Form go={go} className="grid gap-x-8 gap-y-4 md:grid-cols-2">
        <div className="grid content-start gap-3">{who ? <div className="flex items-center gap-3 bg-ground p-3"><div className="flex-1"><strong>{who.name}</strong><div className="num text-s">{who.age} {who.sex && '· ' + sexName(who.sex)} {who.phone && '· ' + digits(who.phone)}</div>{who.allergies && <div className="text-s font-semibold text-high">{t('অ্যালার্জি', 'Allergies')}: {who.allergies}</div>}</div><button type="button" className="quiet" onClick={() => setWho(null)}>{t('অন্য জন', 'Somebody else')}</button></div> : <>
            <Field label={t('রোগীর ফোন বা নাম', 'Phone or name of the patient')}>{(i) => <input id={i} className="in num text-l" value={q} onChange={(e) => setQ(e.target.value)} autoComplete="off" />}</Field>{found.data?.slice(0, 4).map((p) => <button key={p.id} type="button" className="row" onClick={() => setWho(p)}><strong className="flex-1">{p.name}</strong><span className="num text-s text-soft">{p.age} · {p.code}</span></button>)}
            <div className="grid grid-cols-[1fr_72px_100px] gap-3"><Field label={t('নতুন হলে নাম', 'Name, when new')}>{(i) => <input id={i} className="in" value={v.name} onChange={(e) => put({ name: e.target.value })} />}</Field><Field label={t('বয়স', 'Age')}>{(i) => <input id={i} className="in num" value={v.age} onChange={(e) => put({ age: e.target.value })} />}</Field><Field label={t('লিঙ্গ', 'Sex')}>{(i) => <select id={i} className="in" value={v.sex} onChange={(e) => put({ sex: e.target.value })}><option value="" /><option value="female">{sexName('female')}</option><option value="male">{sexName('male')}</option></select>}</Field></div></>}
            <Field label={t('কেন ভর্তি', 'Why admitted')}>{(i) => <textarea id={i} rows={2} className="in" value={v.reason} onChange={(e) => put({ reason: e.target.value })} />}</Field>
            <div className="grid grid-cols-2 gap-3"><Field label={t('অভিভাবকের নাম', 'Guardian')}>{(i) => <input id={i} className="in" value={v.guardian} onChange={(e) => put({ guardian: e.target.value })} />}</Field><Field label={t('অভিভাবকের ফোন', 'Phone of the guardian')}>{(i) => <input id={i} inputMode="tel" className="in num" value={v.guardian_phone} onChange={(e) => put({ guardian_phone: e.target.value })} />}</Field></div></div>
        <div className="grid content-start gap-3">
            <Field label={t('বেড', 'Bed')} hint={free.length ? undefined : t('এখন কোনো বেড খালি নেই।', 'No bed is free now.')}>{(i) => <select id={i} className="in" value={v.bed_id} onChange={(e) => put({ bed_id: +e.target.value })}><option value={0}>{t('বাছুন', 'Choose')}</option>{free.map((b) => <option key={b.id} value={b.id}>{b.ward} · {b.label} · {money(b.rate)}</option>)}</select>}</Field>
            <Field label={t('কোন ডাক্তারের দায়িত্বে', 'Doctor in charge')}>{(i) => <select id={i} className="in" value={v.doctor_id} onChange={(e) => put({ doctor_id: +e.target.value })}><option value={0}>{t('বাছুন', 'Choose')}</option>{plan.doctors.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}</select>}</Field>
            {plan.packages.length > 0 && <Field label={t('প্যাকেজ', 'Package')}>{(i) => <select id={i} className="in" value={v.package_id} onChange={(e) => put({ package_id: +e.target.value })}><option value={0}>{t('প্যাকেজ ছাড়া', 'None')}</option>{plan.packages.map((p) => <option key={p.id} value={p.id}>{p.name} · {money(p.price)}</option>)}</select>}</Field>}
            {pack && <div className="note text-s"><p><strong>{t('আছে', 'Has')}:</strong> {pack.includes}</p><p><strong>{t('নেই', 'Has not')}:</strong> {pack.excludes}</p><button type="button" className="quiet -ml-2" onClick={() => printPdf(`ward/packages/${pack.id}`)}><Icon name="printer" size={16} />{t('স্বজনকে ছেপে দিন', 'Print for the relatives')}</button></div>}
            <div className="grid grid-cols-2 gap-3"><Field label={t('অগ্রিম', 'Advance')} error={advance === null ? t('টাকা সংখ্যায় লিখুন', 'Write an amount') : undefined}>{(i) => <input id={i} inputMode="decimal" className="in num text-l" value={v.advance} onChange={(e) => put({ advance: e.target.value })} />}</Field><Field label={t('কীভাবে', 'How')}>{(i) => <select id={i} className="in" value={v.method} onChange={(e) => put({ method: e.target.value })}>{Object.entries(WAYS).map(([k, n]) => <option key={k} value={k}>{n()}</option>)}</select>}</Field></div>
            <label className="flex min-h-12 items-start gap-3"><input type="checkbox" className="mt-1 size-5" checked={v.signed} onChange={(e) => put({ signed: e.target.checked })} /><span>{t('ভর্তি ও চিকিৎসার সম্মতিপত্রে রোগী বা অভিভাবক সই করেছেন', 'The consent to admission and care is signed')}</span></label>
            <button className="do glove" disabled={busy || !v.bed_id || !v.doctor_id || !v.guardian.trim() || !v.signed || advance === null || (!who && !v.name.trim() && (!q.trim() || !!phone))}>{t('ভর্তি করুন', 'Admit')}</button></div>
    </Form></Dialog>;
}

function Cuts({ open }: { open: (id: number) => void }) {
    const [on, setOn] = useState(isoDay()), got = useLoad<{ rows: (Cut & { patient: string; no: string; bed: string | null })[]; before: Record<string, string>; after: Record<string, string> }>('ward/operations?day=' + on, 30);
    return <><div className="mb-4 flex items-center gap-3"><input type="date" aria-label={t('কোন দিন', 'Day')} className="in max-w-44" value={on} onChange={(e) => e.target.value && setOn(e.target.value)} />{on !== isoDay() && <button className="quiet" onClick={() => setOn(isoDay())}>{t('আজ', 'Today')}</button>}</div>
        <State of={{ ...got, data: got.data?.rows ?? null }} icon="theatre" empty={t('এই দিনে কোনো অপারেশন নেই। রোগীর পাতা থেকে সময় দেওয়া যায়।', 'No operation on this day. Give a time from the page of the patient.')} />
        {got.data?.rows.map((o) => <CutRow key={o.id} o={o} lists={got.data!} again={got.again} who={<button className="text-left underline" onClick={() => open(o.admission_id)}>{o.patient} <span className="num text-s">{o.bed}</span></button>} />)}</>;
}

type Lines = { items: { id: number; name: string; unit: string; left: number; lines: { at: string; kind: string; qty: number; lot: string; for: string | null; by: string | null; witness: string | null; left: number }[] }[] };
/** The book the inspector asks for, and the files for the shop of medicines. */
function Book() {
    const may = useMay(), first = new Date(); first.setMonth(first.getMonth() - 1);
    const [from, setFrom] = useState(isoDay(first)), got = useLoad<Lines>('ward/controlled?from=' + from), [bring, setBring] = useState(false);
    return <><div className="mb-4 flex flex-wrap items-end gap-3"><Field label={t('কবে থেকে', 'From')}>{(i) => <input id={i} type="date" className="in" value={from} onChange={(e) => e.target.value && setFrom(e.target.value)} />}</Field><a className="can" href={url('api/ward/medicines.xlsx?from=' + from)}>{t('Excel-এ নামান', 'Download as Excel')}</a>{may('stock') && <button className="can" onClick={() => setBring(true)}>{t('ফার্মেসির চালান আনুন', 'Bring in a delivery')}</button>}</div>
        <State of={{ ...got, data: got.data?.items ?? null }} icon="lock-simple" empty={t('নিয়ন্ত্রিত ওষুধ লেখা নেই। মজুদের "জিনিস"-এ ওষুধের পাশে "নিয়ন্ত্রিত ওষুধ" টিক দিন।', 'No controlled medicine. Tick "Controlled medicine" beside an item in the stock.')} />
        {got.data?.items.map((i) => <section key={i.id} className="mb-8 bg-sheet"><h2 className="flex items-baseline gap-3 border-b border-ink px-3 py-2">{i.name}<span className="num text-m font-normal text-soft">{t('এখন আছে', 'now')} {digits(i.left)} {i.unit}</span></h2>{!i.lines.length ? <p className="p-3 text-soft">{t('এই সময়ে নড়াচড়া নেই।', 'Nothing moved.')}</p> : <div className="overflow-x-auto"><table className="grid-table"><thead><tr>{[t('সময়', 'Time'), t('কাকে', 'For'), t('লট', 'Lot'), t('কে দিলেন', 'Given by'), t('সামনে কে', 'Witness'), t('কত', 'How much'), t('রইল', 'Left')].map((h, n) => <th key={h} className={n > 4 ? 'text-right' : 'text-left'}>{h}</th>)}</tr></thead><tbody>{i.lines.map((x, n) => <tr key={n}><td className="num whitespace-nowrap">{when(x.at)}</td><td>{x.for ?? (x.qty > 0 ? t('কেনা', 'Bought') : '')}</td><td className="num">{x.lot}</td><td>{x.by}</td><td>{x.witness}</td><td className="num text-right font-semibold">{x.qty > 0 ? '+' : '−'}{digits(Math.abs(x.qty))}</td><td className="num text-right">{digits(x.left)}</td></tr>)}</tbody></table></div>}</section>)}
        {bring && <Bring close={() => setBring(false)} done={() => { setBring(false); void got.again(); }} />}</>;
}
function Bring({ close, done }: { close: () => void; done: () => void }) {
    const from = useLoad<{ rows: { id: number; name: string }[] }>('things/suppliers'), [s, setS] = useState(0), [f, setF] = useState<File | null>(null), [id] = useState(uuid), [busy, run] = useBusy();
    return <Dialog title={t('ফার্মেসির চালান আনুন', 'Bring in a delivery')} close={close}><Form className="grid gap-3" go={() => run(async () => { const b = new FormData(); b.append('uuid', id); b.append('supplier_id', String(s)); b.append('file', f!); const r = await api('ward/medicines', b); tell(t(`${digits(r.lines)} সারি এসেছে, নতুন ওষুধ ${digits(r.new)}টি`, `${r.lines} lines, ${r.new} new medicines`)); done(); })}>
        <p>{t('CSV বা Excel ফাইলের প্রথম সারি: name, lot, expires_on, qty, cost। তারিখ 2027-06-30 এভাবে, cost পুরো সারির টাকা। একটি সারি ভুল হলে কিছুই ঢুকবে না।', 'First row of the CSV or Excel file: name, lot, expires_on, qty, cost. Dates like 2027-06-30, cost for the whole line. With one wrong line nothing comes in.')}</p>
        <Field label={t('সরবরাহকারী', 'Supplier')}>{(i) => <select id={i} className="in" value={s} onChange={(e) => setS(+e.target.value)}><option value={0}>{t('বাছুন', 'Choose')}</option>{from.data?.rows.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>}</Field>
        <Field label={t('ফাইল', 'File')}>{(i) => <input id={i} type="file" accept=".csv,.xlsx" className="in" onChange={(e) => setF(e.target.files?.[0] ?? null)} />}</Field><button className="do" disabled={busy || !s || !f}>{t('আনুন', 'Bring in')}</button></Form></Dialog>;
}
