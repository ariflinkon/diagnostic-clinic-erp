import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';
import { api, Refusal, useLoad } from '../lib/api';
import { clock, digits, en, isoDay, money, paisa, type Person, sexName, t, taka, useMay, useShared, useWork, uuid, when } from '../lib/base';
import { ageFits, barcode, type Discount, type Item, lines, promise, read, suggest, total, tubes } from '../lib/bill';
import { useKeys } from '../lib/keys';
import { add, keep, kept, useOffline } from '../lib/offline';
import { printPdf } from '../lib/print';
import { PlanHome } from '../parts/special';
import { Icon, Tube } from '../parts/icon';
import { OfflinePaper, type Paper } from '../parts/paper';
import { SamplePath } from '../parts/path';
import { Dialog, fail, Field, Form, State, tell, useBusy } from '../parts/ui';

type Catalogue = { items: Item[]; corporates: { id: number; name: string; today: boolean }[]; people?: { staff_no: string; name: string }[]; referrers: { id: number; name: string }[]; busy: number };
export type Bill = {
    id: number; no: string; state: string; day: string; at: string; by: string; patient: Person; gross: number; discount: number; discount_reason: string | null; net: number; paid: number; due: number; back: number; urgent: boolean; promised_at: string | null; practice: boolean;
    lines: { id: number; name: string; price: number; discount: number; cancelled: boolean }[]; payments: { method: string; amount: number; ref: string | null }[]; samples: { id: number; barcode: string; tube: string | null; specimen: string | null; state: string }[];
    orders: { id: number; name: string; ready: boolean; state: string; prep: string | null }[]; share: { phone: string; receipt: string; ready: string; due: string } | null;
};
type Row = { id: number; no: string; patient: string; net: number; due: number; state: string; urgent: boolean; promised_at: string | null; fee: boolean; ready: number; tests: number; at: string };
export const WAYS: Record<string, () => string> = { cash: () => t('নগদ', 'Cash'), bkash: () => 'bKash', nagad: () => 'Nagad', card: () => t('কার্ড', 'Card'), bank: () => t('ব্যাংক', 'Bank') };
const EMPTY = { text: '', patient: null as Person | null, name: '', age: '', sex: '', address: '', fresh: false, discount: '', dept: '', reason: '', cash: '', way: 'cash', ref: '', second: '', way2: 'bkash', corporate: '', staff: '', referrer: '', gift: false, source: 'self', pregnant: '', night: false, consent: true, card: '', visit: null as number | null };

/** The printed slip, growing while the line is typed. */
function Slip({ children }: { children: ReactNode }) { return <div className="slip px-5 pt-4 pb-6">{children}</div>; }

export function Reception() {
    const { words } = useShared(), work = useWork(), may = useMay(), net = useOffline();
    const [b, setB] = useState(EMPTY), [list, setList] = useState<Catalogue | null>(null), [at, setAt] = useState(0), [done, setDone] = useState<Bill | null>(null), [view, setView] = useState<number | null>(null), [more, setMore] = useState(false);
    const [alike, setAlike] = useState<Person[] | null>(null), [practice, setPractice] = useState(() => { const p = sessionStorage.getItem('practice') === '1'; sessionStorage.removeItem('practice'); return p; }), [dialog, setDialog] = useState<'shift' | 'asks' | 'queue' | null>(null), [paper, setPaper] = useState<Paper | null>(null), [busy, run] = useBusy();
    const line = useRef<HTMLInputElement>(null), form = useRef<HTMLDivElement>(null), id = useRef(uuid());
    const set = (c: Partial<typeof EMPTY>) => setB((o) => ({ ...o, ...c }));
    const bills = useLoad<{ at: string; bills: Row[] }>(`bills?day=${isoDay()}`, 20), shift = useLoad<{ counter: string | null; open: { id: number; at: string; by: string; float: number } | null }>(may('shift') ? 'shift' : null);
    const asks = useLoad<{ id: number }[]>(may('bill.approve') ? 'asks' : null, 60);

    useEffect(() => {
        const q = b.corporate ? `catalogue?corporate=${b.corporate}` : b.night ? 'catalogue?list=night' : 'catalogue';
        api<Catalogue>(q).then((c) => { setList(c); q === 'catalogue' && void keep('cat', 'all', c); }).catch(async (e) => { const old = await kept<Catalogue>('cat', 'all').catch(() => null); old ? setList(old) : fail(e); });
    }, [b.corporate, b.night, net.net]);
    const all = list?.items ?? [];
    // What a doctor wrote comes here with the patient, and only the money is left to do.
    useEffect(() => { const safe = sessionStorage.getItem('to-bill'); if (!safe || !all.length) return; sessionStorage.removeItem('to-bill'); const c = JSON.parse(safe) as { patient: Person; tests: number[]; visit_id: number }; set({ patient: c.patient, visit: c.visit_id, text: c.tests.map((x) => all.find((i) => i.type === 'test' && i.id === x)?.code).filter(Boolean).join(' ') + ' ' }); }, [all.length]);
    const read_ = useMemo(() => read(b.text, all), [b.text, all]);
    const typed = /\S+$/.exec(b.text)?.[0] ?? '', wordOpen = typed && !b.text.endsWith(' ') && read_.open.includes(typed.toLowerCase());
    const offers = useMemo(() => (wordOpen ? suggest(typed, all) : []), [typed, wordOpen, all]);
    useEffect(() => setAt(0), [typed]);
    const card = useLoad<{ percent: string; name: string }>(b.card.trim().length > 4 && net.net ? 'cards/' + encodeURIComponent(b.card.trim().toUpperCase()) : null);
    const items = read_.found.map((i) => ({ type: i.type, id: i.id })), ask_ = b.gift && b.referrer && items.length ? JSON.stringify({ referrer_id: +b.referrer, items, price_list: b.corporate ? 'corporate' : b.night ? 'night' : 'general', corporate_id: b.corporate ? +b.corporate : null }) : '';
    const [gift, setGift] = useState<number | null>(null);
    useEffect(() => { setGift(null); if (!ask_) return; let on = true; api<{ amount: number }>('gift', JSON.parse(ask_)).then((r) => on && setGift(r.amount)).catch((e) => { on && set({ gift: false }); fail(e); }); return () => { on = false; }; }, [ask_]);
    const sum = useMemo(() => {
        if (b.gift && b.referrer) { const ds: Discount[] = gift ? [{ kind: 'amount', value: gift }] : []; return { ...total(lines(read_.found, all), ds), ds, bad: items.length > 0 && gift === null }; }
        if (b.card.trim()) { const ds: Discount[] = card.data ? [{ kind: 'percent', value: card.data.percent }] : []; return { ...total(lines(read_.found, all), ds), ds, bad: !card.data }; }
        const ds: Discount[] = [], raw = en(b.discount).trim();
        if (/^\d{1,3}(\.\d{1,2})?%$/.test(raw)) ds.push({ kind: 'percent', value: raw.slice(0, -1), ...(b.dept ? { dept: b.dept as any } : {}) });
        else if (raw && paisa(raw)) ds.push({ kind: 'amount', value: paisa(raw)!, ...(b.dept ? { dept: b.dept as any } : {}) });
        return { ...total(lines(read_.found, all), ds), ds, bad: raw !== '' && !ds.length };
    }, [read_, all, b.discount, b.dept, b.card, card.data, b.gift, b.referrer, gift]);
    const wait = useMemo(() => promise(sum.lines, all, read_.urgent, list?.busy), [sum.lines, all, read_.urgent]);
    const glass = useMemo(() => tubes(sum.lines, all), [sum.lines, all]);
    const tests = new Map(all.filter((i) => i.type === 'test').map((i) => [i.id, i])), prep = [...new Set(sum.lines.flatMap((l) => l.own).map((i) => tests.get(i)?.prep).filter(Boolean))] as string[];
    const seek = read_.phone.length >= 11 || read_.phone.startsWith('p') ? read_.phone : read_.name;
    const [late, setLate] = useState('');
    useEffect(() => { const n = setTimeout(() => setLate(seek), 150); return () => clearTimeout(n); }, [seek]);
    const family = useLoad<Person[]>(late.length > 1 && !b.patient && net.net ? 'patients?q=' + encodeURIComponent(late) : null);
    const cash = paisa(b.cash) ?? 0, second = paisa(b.second) ?? 0, due = sum.net - cash - second;
    const noPrice = sum.lines.find((l) => l.price === null);

    const pick = (i: Item) => { set({ text: b.text.slice(0, b.text.length - typed.length) + i.code + ' ' }); line.current?.focus(); };
    const next = (from: HTMLElement) => {
        const fields = [...form.current!.querySelectorAll<HTMLElement>('[data-f]')], i = fields.indexOf(from);
        (fields[i + 1] ?? from).focus();
        if (fields[i + 1] instanceof HTMLInputElement) (fields[i + 1] as HTMLInputElement).select();
    };
    // F2 while the bill before is still being kept: the new form opens as soon as that one is safe, with what was typed meanwhile.
    const saving = useRef(false), early = useRef<string | null>(null);
    useEffect(() => {
        const hold = (e: KeyboardEvent) => { if (early.current === null || e.key.length > 1 || e.ctrlKey || e.altKey || e.metaKey) return; e.preventDefault(); e.stopPropagation(); early.current += e.key; };
        addEventListener('keydown', hold, true);
        return () => removeEventListener('keydown', hold, true);
    }, []);
    const fresh = (text = '') => { setB({ ...EMPTY, text }); setDone(null); setAlike(null); setPaper(null); setMore(false); id.current = uuid(); setTimeout(() => line.current?.focus()); void bills.again(); };

    const save = (force = false) => run(async () => { saving.current = true; try { await write(force); early.current !== null && safe.current && fresh(early.current); } finally { saving.current = false; early.current = null; } });
    const safe = useRef(false);
    const write = async (force: boolean) => {
        safe.current = false;
        const phone = read_.phone.startsWith('p') ? '' : read_.phone;
        if (!sum.lines.length) { line.current?.focus(); throw new Refusal(t('আগে টেস্টের কোড লিখুন, যেমন cbc cre।', 'Type the codes of the tests first, such as cbc cre.'), 'EMPTY', 422); }
        if (read_.open.length) { line.current?.focus(); throw new Refusal(t(`"${read_.open.join(' ')}" চেনা যায়নি। ঠিক করুন বা মুছুন।`, `"${read_.open.join(' ')}" is not known. Correct or remove it.`), 'WORD', 422); }
        if (!b.patient && !b.name.trim()) { form.current?.querySelector<HTMLInputElement>('[data-name]')?.focus(); throw new Refusal(t('রোগীর নাম লিখুন।', 'Type the name of the patient.'), 'NAME', 422); }
        if (!b.patient && !ageFits(en(b.age))) { form.current?.querySelector<HTMLInputElement>('[data-age]')?.focus(); throw new Refusal(t('বয়স এভাবে লিখুন: 34, 5m, 12d, 6h, বা জন্মতারিখ 24/12/1990।', 'Write the age as 34, 5m, 12d, 6h, or the birth date 24/12/1990.'), 'AGE', 422); }
        if (sum.bad && b.card.trim()) throw new Refusal(card.error?.message ?? t('কার্ডের নম্বর মেলেনি।', 'This card is not known.'), 'CARD', 422);
        if (sum.bad && b.gift) throw new Refusal(t('ছাড়ের অঙ্ক আসছে, আবার চাপুন।', 'The discount is on its way, press again.'), 'GIFT', 422);
        if (sum.bad) throw new Refusal(t('ছাড় এভাবে লিখুন: 10% বা 100', 'Write the discount as 10% or 100'), 'DISCOUNT', 422);
        const payments = practice ? [] : [[b.way, cash, b.ref], [b.way2, second, '']].filter(([, n]) => (n as number) > 0).map(([method, amount, ref]) => ({ uuid: uuid(), method, amount, ref: ref || null }));
        const body: Record<string, any> = {
            uuid: id.current, ...(b.patient ? { patient_id: b.patient.id } : { patient: { name: b.name.trim(), phone: phone || null, sex: b.sex || null, ...(/[/-]/.test(b.age) ? { born_on: en(b.age).split(/[/-]/).map((x) => x.padStart(2, '0')).reverse().join('-') } : { age: en(b.age) || null }), address: b.address || null, consent: b.consent, new_for_sure: force } }),
            items, fee_to_patient: b.gift && !!b.referrer, discounts: b.gift && b.referrer ? [] : sum.ds, discount_reason: b.reason || null, payments, urgent: read_.urgent, source: b.referrer ? 'doctor' : b.source, referrer_id: b.referrer ? +b.referrer : null, corporate_id: b.corporate ? +b.corporate : null, staff_no: b.corporate ? en(b.staff).trim() || null : null,
            price_list: b.corporate ? 'corporate' : b.night ? 'night' : 'general', card: b.card.trim() || null, visit_id: b.visit, pregnant: b.pregnant === '' ? null : b.pregnant === 'y', expected_net: sum.net, practice,
        };
        try {
            if (!net.net) throw new Refusal('', 'OFFLINE', 0);
            const bill = await api<Bill>('bills', body);
            safe.current = true;
            setDone(bill);
            if (work.counter) void keep('seq', String(work.counter.id), Math.max(+bill.no.split('-')[1], (await kept<number>('seq', String(work.counter.id))) ?? 0)).catch(() => {});
            setAlike(null);
            void bills.again();
            void printPdf(`bills/${bill.id}/receipt`);
        } catch (e) {
            const r = e as Refusal;
            if (r.reason === 'ALIKE') return setAlike(r.data.patients);
            if (r.reason === 'PRICE_CHANGED') { api<Catalogue>('catalogue').then(setList).catch(() => {}); throw r; }
            if (r.reason !== 'OFFLINE') throw r;
            if (!work.counter) throw new Refusal(t('ইন্টারনেট ছাড়া শুধু যুক্ত করা কাউন্টারে বিল হয়।', 'Without internet only a paired counter can bill.'), 'NO_COUNTER', 0);
            // The number comes from this counter's own series, so no two bills ever share one.
            const seq = Math.max(work.counter.next_bill, ((await kept<number>('seq', String(work.counter.id))) ?? 0) + 1), now = new Date(), no = `${work.counter.letter}-${String(seq).padStart(6, '0')}`;
            await add(work.org.id, 'bills', { ...body, offline: { seq, at: now.toISOString() } }, `${no} · ${b.patient?.name ?? b.name} · ${money(sum.net)}`);
            await keep('seq', String(work.counter.id), seq);
            safe.current = true;
            setPaper({ org: work.org.name, no, at: now, name: b.patient?.name ?? b.name, age: b.patient?.age ?? b.age, sex: b.patient?.sex ?? b.sex, code: b.patient?.code ?? '', lines: sum.lines.map((l) => ({ name: l.name, price: l.charged })), gross: sum.gross, discount: sum.discount, paid: cash + second, net: sum.net, promised: wait, prep, by: work.me.name, tubes: glass.map((g, i) => ({ barcode: barcode(work.counter!.letter, seq, i + 1), codes: g.codes, name: g.tube ? words.tubes[g.tube]?.name ?? g.tube : g.specimen ?? '' })) });
            tell(t('ইন্টারনেট নেই। বিল এই কম্পিউটারে রাখা আছে, সংযোগ এলে নিজেই যাবে।', 'No internet. The bill is kept here and goes by itself later.'));
        }
    };
    useKeys({
        F2: [t('নতুন বিল', 'New bill'), () => (saving.current ? (early.current ??= '') : fresh())], F8: [t('পুরো টাকা নগদে নিয়ে বিল শেষ', 'Full amount in cash'), () => set({ cash: taka(sum.net), way: 'cash', second: '' })], F9: [t('বিল শেষ করে রসিদ ছাপুন', 'Finish and print the receipt'), () => !done && !paper && save()],
        F10: [t('লেবেল ছাপুন', 'Print the labels'), () => (done ? printPdf(`bills/${done.id}/labels`) : paper && window.print())], F6: [t('শিফট', 'Shift'), () => may('shift') && setDialog('shift')], F7: [t('লাইনের টোকেন', 'Tokens'), () => setDialog('queue')],
    });
    const f = (go?: () => void) => ({ 'data-f': true, onKeyDown: (e: React.KeyboardEvent<HTMLElement>) => { if (e.key === 'Enter') { e.preventDefault(); go ? go() : next(e.currentTarget); } } });
    const people = b.patient ? [] : (family.data ?? []);
    const [who, setWho] = useState(0);
    useEffect(() => setWho(0), [late]);
    const choose = (p: Person) => { set({ patient: p }); setTimeout(() => (sum.lines.length ? form.current?.querySelector<HTMLElement>('[data-pay]')?.focus() : line.current?.focus())); };
    const lineKey = (e: React.KeyboardEvent) => {
        const many = offers.length || (people.length && !b.fresh ? people.length : 0);
        if (e.key === 'ArrowDown' && many) { e.preventDefault(); offers.length ? setAt((at + 1) % many) : setWho((who + 1) % (many + 1)); }
        else if (e.key === 'ArrowUp' && many) { e.preventDefault(); offers.length ? setAt((at + many - 1) % many) : setWho((who + many) % (many + 1)); }
        else if ((e.key === 'Enter' || e.key === 'Tab') && offers[at]) { e.preventDefault(); pick(offers[at]); }
        else if (e.key === 'Enter') {
            e.preventDefault();
            if (!b.patient && people.length && !b.fresh) { who < people.length ? choose(people[who]) : (set({ fresh: true }), setTimeout(() => form.current?.querySelector<HTMLElement>('[data-name]')?.focus())); }
            else if (b.patient) form.current?.querySelector<HTMLElement>('[data-pay]')?.focus();
            else form.current?.querySelector<HTMLElement>('[data-name]')?.focus();
        }
    };
    const field = 'in num';
    return (
        <div className="grid min-h-full gap-x-6 gap-y-4 p-4 lg:h-full lg:grid-cols-[minmax(0,1fr)_340px] lg:grid-rows-[minmax(0,1fr)_auto] xl:grid-cols-[minmax(0,1fr)_380px]">
            <section ref={form} className="min-h-0 lg:overflow-y-auto" aria-label={t('বিল লেখা', 'Writing a bill')}>
                <div className="relative">
                    <label htmlFor="line" className="sr-only">{t('এক লাইনে বিল', 'The bill in one line')}</label>
                    <input id="line" ref={line} autoFocus autoComplete="off" spellCheck={false} value={b.text} disabled={!!done || !!paper} onChange={(e) => set({ text: en(e.target.value), ...(b.patient && !e.target.value.includes(b.patient.phone ?? '\0') && !read(en(e.target.value), all).phone ? { patient: null } : {}) })} onKeyDown={lineKey}
                        className="in num border-2 border-wine px-4 text-xl" style={{ minHeight: 60 }} placeholder="01712345678 cbc cre lip" role="combobox" aria-expanded={offers.length > 0} aria-controls="offers" aria-activedescendant={offers[at] ? `offer-${at}` : undefined} />
                    {offers.length > 0 && (
                        <ul id="offers" role="listbox" className="absolute z-20 w-full border border-t-0 border-wine bg-sheet">
                            {offers.map((i, n) => <li key={i.type + i.id} id={`offer-${n}`} role="option" aria-selected={n === at} className={`flex cursor-pointer items-center gap-3 px-4 py-2 ${n === at ? 'pick' : ''}`} onMouseDown={(e) => { e.preventDefault(); pick(i); }}><span className="num w-20 font-semibold">{i.code}</span><span className="flex-1">{i.name}</span><span className="num">{i.price === null ? t('দাম বসানো নেই', 'No price') : money(i.price)}</span></li>)}
                        </ul>
                    )}
                </div>
                <p className="mt-1 mb-4 text-s text-soft">{t('ফোন, তারপর টেস্টের কোড। জরুরি হলে !, নামে খুঁজতে @নাম। Enter চাপলে পরের ঘর, F9 চাপলে শেষ।', 'Phone, then codes. ! for urgent, @name to search a name. Enter moves on, F9 finishes.')}</p>
                {!work.counter && <p className="note mb-4">{t('এই কম্পিউটার কোনো কাউন্টারে যুক্ত নয়, তাই বিল হবে না।', 'This computer is not paired with a counter, so it cannot bill.')} {may('settings') ? <a className="underline" href="../settings/counters">{t('কাউন্টার যুক্ত করুন', 'Pair it')}</a> : t('মালিক বা ম্যানেজারকে বলুন।', 'Ask the owner or the manager.')}</p>}

                {b.patient ? (
                    <div className="mb-4 flex items-start gap-3 border-l-4 border-wine bg-sheet px-4 py-3">
                        <div className="flex-1"><strong className="text-l">{b.patient.name}</strong><div className="num">{b.patient.age}{b.patient.sex && ', ' + sexName(b.patient.sex)} · {b.patient.code} · {digits(b.patient.phone ?? '')}</div>{(b.patient.allergies || b.patient.conditions) && <div className="mt-1 font-semibold text-high">{[b.patient.allergies && t('এলার্জি: ', 'Allergy: ') + b.patient.allergies, b.patient.conditions].filter(Boolean).join(' · ')}</div>}</div>
                        <button className="quiet" onClick={() => { set({ patient: null, fresh: false }); line.current?.focus(); }}>{t('অন্য রোগী', 'Someone else')}</button>
                    </div>
                ) : people.length > 0 && !b.fresh ? (
                    <div className="mb-4 bg-sheet" role="listbox" aria-label={t('এই ফোনের রোগী', 'Patients of this phone')}>
                        <p className="px-3 pt-2 text-s text-soft">{t('কে এসেছেন? ↑↓ দিয়ে বেছে Enter', 'Who is it? ↑↓ and Enter')}</p>
                        {people.map((p, i) => <button key={p.id} role="option" aria-selected={i === who} className={`row ${i === who ? 'pick' : ''}`} onClick={() => choose(p)}><Icon name="user" /><strong className="flex-1">{p.name}</strong><span className="num">{p.age}{p.sex && ', ' + sexName(p.sex)}</span><span className="num text-soft">{p.code}</span></button>)}
                        <button role="option" aria-selected={who === people.length} className={`row ${who === people.length ? 'pick' : ''}`} onClick={() => { set({ fresh: true }); setTimeout(() => form.current?.querySelector<HTMLElement>('[data-name]')?.focus()); }}><Icon name="plus" plain />{t('নতুন রোগী', 'A new patient')}</button>
                    </div>
                ) : (
                    <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-[1fr_130px_190px]">
                        <div className="max-md:col-span-2"><Field label={t('রোগীর নাম', 'Name of the patient')}>{(i) => <input id={i} data-name className="in" value={b.name} autoComplete="off" onChange={(e) => set({ name: e.target.value })} {...f()} />}</Field></div>
                        <Field label={t('বয়স বা জন্মতারিখ', 'Age or birth date')}>{(i) => <input id={i} className={field} value={b.age} placeholder="34, 5m, 12d" data-age onChange={(e) => set({ age: e.target.value })} {...f()} />}</Field>
                        <Field label={t('লিঙ্গ (ম / ন)', 'Sex (M / F)')}>{(i) => <select id={i} className="in" value={b.sex} onChange={(e) => set({ sex: e.target.value })} data-f onKeyDown={(e) => { const k = e.key.toLowerCase(), sex = { m: 'male', 'ম': 'male', f: 'female', 'ন': 'female' }[k]; if (sex) { e.preventDefault(); set({ sex }); } if (e.key === 'Enter') { e.preventDefault(); next(e.currentTarget); } }}><option value="">{t('বলেননি', 'Not said')}</option><option value="male">{t('পুরুষ', 'Male')}</option><option value="female">{t('নারী', 'Female')}</option><option value="other">{t('অন্য', 'Other')}</option></select>}</Field>
                    </div>
                )}
                <div className="mb-3 grid grid-cols-2 gap-3 md:grid-cols-4">
                    <Field label={t('ছাড় (10% বা টাকা)', 'Discount (10% or taka)')}>{(i) => <input id={i} className={field} aria-invalid={sum.bad} value={b.discount} onChange={(e) => set({ discount: e.target.value })} {...f()} />}</Field>
                    {b.discount && <><Field label={t('কিসে ছাড়', 'On what')}>{(i) => <select id={i} className="in" value={b.dept} onChange={(e) => set({ dept: e.target.value })} {...f()}><option value="">{t('সব', 'Everything')}</option><option value="pathology">{t('শুধু প্যাথলজি', 'Laboratory only')}</option><option value="imaging">{t('শুধু ইমেজিং', 'Imaging only')}</option></select>}</Field>
                        <div className="col-span-2"><Field label={t('ছাড়ের কারণ', 'Reason')}>{(i) => <input id={i} className="in" value={b.reason} onChange={(e) => set({ reason: e.target.value })} {...f()} />}</Field></div></>}
                    <Field label={t('নেওয়া টাকা (F8 পুরো নগদ)', 'Money taken (F8 all cash)')}>{(i) => <input id={i} data-pay className={field} inputMode="decimal" disabled={practice} value={b.cash} onChange={(e) => set({ cash: e.target.value })} {...f(() => save())} />}</Field>
                    <Field label={t('কীভাবে', 'By')}>{(i) => <select id={i} className="in" value={b.way} disabled={practice} onChange={(e) => set({ way: e.target.value })} {...f(() => save())}>{Object.entries(WAYS).map(([k, n]) => <option key={k} value={k}>{n()}</option>)}</select>}</Field>
                    {b.way !== 'cash' && <Field label={t('লেনদেন নম্বর', 'Transaction number')}>{(i) => <input id={i} className={field} value={b.ref} onChange={(e) => set({ ref: e.target.value })} {...f(() => save())} />}</Field>}
                </div>
                <button className="quiet -ml-2" aria-expanded={more} onClick={() => setMore(!more)}><Icon name={more ? 'caret-down' : 'caret-right'} plain size={16} />{t('মিশ্র টাকা, কোম্পানি, কে পাঠালেন, গর্ভাবস্থা, ঠিকানা', 'Mixed money, company, sender, pregnancy, address')}</button>
                {more && (
                    <div className="mt-2 grid grid-cols-2 gap-3 md:grid-cols-4">
                        <Field label={t('আরও টাকা', 'More money')}>{(i) => <input id={i} className={field} value={b.second} onChange={(e) => set({ second: e.target.value })} {...f()} />}</Field>
                        <Field label={t('কীভাবে', 'By')}>{(i) => <select id={i} className="in" value={b.way2} onChange={(e) => set({ way2: e.target.value })} {...f()}>{Object.entries(WAYS).map(([k, n]) => <option key={k} value={k}>{n()}</option>)}</select>}</Field>
                        <Field label={t('কোম্পানির রোগী', 'Company')}>{(i) => <select id={i} className="in" value={b.corporate} onChange={(e) => set({ corporate: e.target.value, staff: '' })} {...f()}><option value="">{t('না', 'No')}</option>{list?.corporates.map((c) => <option key={c.id} value={c.id}>{c.name}{c.today && t(' (আজ চেকআপ)', ' (check-up today)')}</option>)}</select>}</Field>
                        {b.corporate && !!list?.people?.length && <Field label={t('কর্মী নম্বর', 'Staff number')}>{(i) => <><input id={i} className={field} list="staff-list" value={b.staff} onChange={(e) => { const p = list.people!.find((x) => x.staff_no === en(e.target.value).trim()); set({ staff: e.target.value, ...(p && !b.patient && !b.name ? { name: p.name } : {}) }); }} {...f()} /><datalist id="staff-list">{list.people!.map((p) => <option key={p.staff_no} value={p.staff_no}>{p.name}</option>)}</datalist></>}</Field>}
                        <Field label={t('কে পাঠালেন', 'Sent by')}>{(i) => <select id={i} className="in" value={b.referrer} onChange={(e) => set({ referrer: e.target.value })} {...f()}><option value="">{t('নিজে এসেছেন', 'Came alone')}</option>{list?.referrers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>}</Field>
                        {b.referrer && work.org.referral && <label className="flex items-center gap-2"><input type="checkbox" checked={b.gift} onChange={(e) => set({ gift: e.target.checked, discount: '', card: '' })} {...f()} />{t('রেফারেল ফি রোগীকে ছাড়', 'Give the referral fee to the patient')}</label>}
                        <Field label={t('গর্ভবতী কি না', 'Pregnant')}>{(i) => <select id={i} className="in" value={b.pregnant} onChange={(e) => set({ pregnant: e.target.value })} {...f()}><option value="">{t('জিজ্ঞেস করা হয়নি', 'Not asked')}</option><option value="y">{t('হ্যাঁ', 'Yes')}</option><option value="n">{t('না', 'No')}</option></select>}</Field>
                        <Field label={t('সদস্য কার্ড বা তহবিল', 'Member card or fund')} hint={card.data ? `${card.data.name} · ${digits(card.data.percent)}%` : undefined}>{(i) => <input id={i} className={field} value={b.card} onChange={(e) => set({ card: e.target.value })} {...f()} />}</Field>
                        <div className="col-span-2"><Field label={t('ঠিকানা', 'Address')}>{(i) => <input id={i} className="in" value={b.address} onChange={(e) => set({ address: e.target.value })} {...f()} />}</Field></div>
                        <label className="flex items-center gap-2"><input type="checkbox" checked={b.night} onChange={(e) => set({ night: e.target.checked })} />{t('রাতের দর', 'Night prices')}</label>
                        <label className="flex items-center gap-2"><input type="checkbox" checked={practice} onChange={(e) => setPractice(e.target.checked)} />{t('অনুশীলন, আসল নয়', 'Practice only')}</label>
                        <label className="col-span-2 flex items-center gap-2"><input type="checkbox" checked={b.consent} onChange={(e) => set({ consent: e.target.checked })} />{t('রোগী তথ্য রাখতে সম্মতি দিয়েছেন', 'The patient agreed to keeping the data')}</label>
                    </div>
                )}
            </section>

            <aside className="min-h-0 lg:overflow-y-auto" aria-label={t('চলমান বিল', 'The running bill')}>
                {paper ? <Slip><h2 className="text-xl">{paper.no}</h2><p className="mb-3">{t('রাখা আছে, পাঠানো বাকি।', 'Kept, not sent yet.')}</p><button className="do mb-2 w-full" onClick={() => window.print()}><Icon name="printer" />{t('রসিদ ও লেবেল ছাপুন', 'Print receipt and labels')}</button><button className="can w-full" onClick={() => fresh()}>{t('নতুন বিল', 'New bill')} <span className="key">F2</span></button></Slip>
                    : done ? <Done bill={done} fresh={fresh} view={() => setView(done.id)} /> : (
                        <Slip>
                            <div className="flex items-baseline justify-between"><strong className="num text-l">{work.counter ? `${work.counter.letter}-…` : t('বিল', 'Bill')}</strong><span className="text-s text-soft">{practice ? t('অনুশীলন', 'Practice') : t('খসড়া', 'Draft')}{read_.urgent && <strong className="ml-2 text-ink">{t('জরুরি', 'Urgent')}</strong>}</span></div>
                            <p className="mb-2 min-h-5">{b.patient?.name ?? b.name}</p>
                            {!sum.lines.length && <p className="border-t border-dashed border-field py-6 text-soft">{t('টেস্টের কোড লিখলে এখানে বসবে।', 'Tests appear here while you type.')}</p>}
                            <ul>{sum.lines.map((l) => <li key={l.type + l.id} className="drop flex justify-between gap-3 border-t border-dashed border-line py-1.5"><span>{l.name}{l.discount > 0 && <span className="block text-s text-soft">{t('ছাড়', 'Less')} {money(l.discount)}</span>}</span><span className="num whitespace-nowrap">{l.price === null ? '?' : money(l.charged)}</span></li>)}</ul>
                            {noPrice && <p className="note my-2">{t(`${noPrice.name}: দাম বসানো নেই`, `${noPrice.name} has no price`)}</p>}
                            {sum.lines.length > 0 && <>
                                {sum.discount > 0 && <><div className="flex justify-between border-t border-ink pt-2"><span>{t('মোট', 'Total')}</span><span className="num">{money(sum.gross)}</span></div><div className="flex justify-between"><span>{t('ছাড়', 'Discount')}</span><span className="num">−{money(sum.discount)}</span></div></>}
                                <div className={`num mt-1 text-right text-big font-bold ${sum.discount ? '' : 'border-t border-ink pt-2'}`}>{money(sum.net)}</div>
                                {(cash > 0 || second > 0) && <div className="flex justify-between"><span>{t('নেওয়া', 'Taken')}</span><span className="num">{money(cash + second)}</span></div>}
                                {due > 0 && cash + second > 0 && <div className="flex justify-between text-l font-bold"><span>{t('বাকি', 'Due')}</span><span className="num">{money(due)}</span></div>}
                                {due < 0 && <div className="flex justify-between text-l font-bold"><span>{t('ফেরত দিন', 'Give back')}</span><span className="num">{money(-due)}</span></div>}
                                {glass.length > 0 && <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 border-t border-line pt-3">{glass.map((g, i) => <span key={i} className="flex items-center gap-1.5 text-s"><Tube tube={g.tube} specimen={g.specimen} colours={words.tubes} />{g.tube ? words.tubes[g.tube]?.name : words.specimens[g.specimen ?? '']}</span>)}</div>}
                                {wait && <div className="mt-3 flex items-center gap-2"><Icon name="clock" /><span>{t('রিপোর্ট', 'Report')} <strong className="num">{when(wait)}</strong></span></div>}
                                {prep.map((p) => <p key={p} className="note mt-3 text-s">{t('জিজ্ঞেস করুন: ', 'Ask: ')}{p}</p>)}
                                <button className="do mt-4 w-full" disabled={busy || !work.counter || (due < 0 && b.way !== 'cash')} onClick={() => save()}><Icon name="receipt" />{t('বিল শেষ, রসিদ ছাপুন', 'Finish and print')} <span className="key border-on">F9</span></button>
                            </>}
                        </Slip>
                    )}
            </aside>

            <section className="lg:col-span-2" aria-label={t('আজকের বিল', "Today's bills")}>
                <div className="flex flex-wrap items-center gap-2 border-b border-ink pb-1"><h2 className="mr-3 text-m">{t('আজকের বিল', 'Today')} <span className="num">{digits(bills.data?.bills.length ?? 0)}</span></h2><div className="flex-1" />
                    {may('bill.approve') && (asks.data?.length ?? 0) > 0 && <button className="quiet font-semibold" onClick={() => setDialog('asks')}>{t(`${digits(asks.data!.length)}টি বাতিলের অনুরোধ`, `${asks.data!.length} to approve`)}</button>}
                    <button className="quiet" onClick={() => setDialog('queue')}><Icon name="serial" />{t('টোকেন', 'Tokens')}</button>{may('shift') && <button className="quiet" onClick={() => setDialog('shift')}><Icon name="wallet" />{shift.data?.open ? t(`শিফট ${clock(shift.data.open.at)} থেকে`, `Shift since ${clock(shift.data.open.at)}`) : t('শিফট খুলুন', 'Open the shift')}</button>}</div>
                <div className="flex gap-px overflow-x-auto bg-line lg:h-[104px]">
                    {bills.data?.bills.map((r) => <button key={r.id} className="min-w-44 bg-sheet px-3 py-2 text-left hover:bg-ground" onClick={() => setView(r.id)}><span className="flex justify-between gap-3"><strong className="num">{r.no}</strong><span className="num text-soft">{clock(r.at)}</span></span><span className="block truncate">{r.patient}</span><span className="flex justify-between text-s"><span className={r.ready === r.tests && r.tests ? 'font-semibold' : 'text-soft'}>{r.tests ? (r.ready === r.tests ? t('রিপোর্ট তৈরি', 'Ready') : t(`${digits(r.ready)}/${digits(r.tests)} তৈরি`, `${r.ready}/${r.tests} ready`)) : r.fee ? t('ডাক্তারের ফি', 'Doctor’s fee') : t('বাতিল', 'Cancelled')}</span>{r.due > 0 && <strong className="num">{t('বাকি', 'Due')} {money(r.due)}</strong>}</span>{r.urgent && <span className="text-s font-semibold">{t('জরুরি', 'Urgent')}</span>}</button>)}
                    {bills.data?.bills.length === 0 && <p className="w-full bg-sheet p-4 text-soft">{t('আজ এখনো কোনো বিল হয়নি। ওপরের ঘরে ফোন ও টেস্টের কোড লিখে শুরু করুন।', 'No bill yet today. Start with a phone number and codes above.')}</p>}
                    {!bills.data && <div className="w-full bg-sheet"><State of={bills} empty="" /></div>}
                </div>
            </section>

            {alike && <Dialog title={t('একই রোগী?', 'The same patient?')} close={() => setAlike(null)}><p className="mb-3">{t('কাছাকাছি নামের রোগী আগে থেকেই আছে। নাম, বয়স ও লিঙ্গ জিজ্ঞেস করে মিলিয়ে নিন।', 'Someone with nearly this name is here already. Ask name, age and sex.')}</p>{alike.map((p) => <button key={p.id} className="row" onClick={() => { set({ patient: p }); setAlike(null); }}><Icon name="user" /><strong className="flex-1">{p.name}</strong><span className="num">{p.age}, {sexName(p.sex)}</span><span className="num text-soft">{p.code}</span></button>)}<button className="can mt-4 w-full" onClick={() => save(true)} disabled={busy}>{t('না, ইনি নতুন রোগী', 'No, this is a new patient')}</button></Dialog>}
            {view !== null && <BillView id={view} close={() => { setView(null); void bills.again(); }} />}
            {dialog === 'shift' && <Shift now={shift.data} close={() => { setDialog(null); void shift.again(); }} />}{dialog === 'asks' && <Asks close={() => { setDialog(null); void asks.again(); void bills.again(); }} />}{dialog === 'queue' && <Tokens close={() => setDialog(null)} />}
            {paper && <OfflinePaper p={paper} />}
        </div>
    );
}

function Done({ bill, fresh, view }: { bill: Bill; fresh: () => void; view: () => void }) {
    const { words } = useShared();
    return (
        <Slip>
            <div className="flex items-center gap-2"><Icon name="check" plain /><h2 className="num text-xl">{bill.no}</h2></div><p className="mb-1">{bill.patient.name}, {bill.patient.age}</p>
            <div className="num text-right text-big font-bold">{money(bill.net)}</div><p className="num mb-3 text-right">{bill.due > 0 ? <strong>{t('বাকি', 'Due')} {money(bill.due)}</strong> : t('পুরো টাকা নেওয়া হয়েছে', 'Paid in full')}</p>
            {bill.samples.length > 0 && <ul className="mb-3 border-t border-line pt-2">{bill.samples.map((s) => <li key={s.id} className="flex items-center gap-2 py-1"><Tube tube={s.tube} specimen={s.specimen} colours={words.tubes} /><span className="num flex-1">{s.barcode}</span><span className="text-s text-soft">{s.tube ? words.tubes[s.tube]?.name : words.specimens[s.specimen ?? '']}</span></li>)}</ul>}
            <button autoFocus className="do mb-2 w-full" onClick={() => fresh()}>{t('পরের রোগী', 'Next patient')} <span className="key border-on">F2</span></button>
            <div className="grid grid-cols-2 gap-2">{bill.samples.length > 0 && <button className="can" onClick={() => printPdf(`bills/${bill.id}/labels`)}><Icon name="label" />{t('লেবেল', 'Labels')} <span className="key">F10</span></button>}<button className="can" onClick={() => printPdf(`bills/${bill.id}/receipt`)}><Icon name="printer" />{t('রসিদ', 'Receipt')}</button>
                {bill.share && <a className="can" target="_blank" rel="noreferrer" href={`https://wa.me/${bill.share.phone}?text=${encodeURIComponent(bill.share.receipt)}`}><Icon name="whatsapp-logo" />WhatsApp</a>}<button className="can" onClick={view}>{t('পুরো বিল', 'Whole bill')}</button></div>
        </Slip>
    );
}

export function BillView({ id, close }: { id: number; close: () => void }) {
    const may = useMay(), work = useWork(), [home, setHome] = useState(false), got = useLoad<Bill>(`bills/${id}`), bill = got.data;
    const [amount, setAmount] = useState(''), [way, setWay] = useState('cash'), [off, setOff] = useState<number[] | null>(null), [why, setWhy] = useState(''), [busy, run] = useBusy(), key = useRef(uuid());
    const found = useLoad<{ id: number; tests: any[] }[]>(bill ? 'find?q=' + bill.no : null);
    if (!bill) return <Dialog title={t('বিল', 'Bill')} close={close}><State of={got} empty="" /></Dialog>;
    const pay = () => run(async () => { const n = paisa(amount); if (!n) throw new Refusal(t('টাকার অঙ্ক লিখুন।', 'Type the amount.'), 'AMOUNT', 422); got.set(await api(`bills/${id}/pay`, { uuid: key.current, method: way, amount: n })); key.current = uuid(); setAmount(''); void printPdf(`bills/${id}/receipt`); });
    return (
        <Dialog wide title={`${bill.no} · ${bill.patient.name}`} close={close}>
            {home && <PlanHome bill={id} close={() => setHome(false)} />}<p className="num mb-3 text-soft">{bill.patient.age}, {sexName(bill.patient.sex)} · {bill.patient.code} · {when(bill.at)} · {bill.by}{bill.practice && ' · ' + t('অনুশীলন', 'Practice')}</p>
            <div className="grid gap-6 md:grid-cols-[1fr_260px]">
                <div>
                    <table className="grid-table"><tbody>{bill.lines.map((l) => <tr key={l.id} className={l.cancelled ? 'text-soft line-through' : ''}>{off && <td className="w-8">{!l.cancelled && <input type="checkbox" aria-label={l.name} checked={off.includes(l.id)} onChange={(e) => setOff(e.target.checked ? [...off, l.id] : off.filter((x) => x !== l.id))} />}</td>}<td>{l.name}</td><td className="num text-right">{l.discount > 0 && !l.cancelled && <span className="mr-2 text-s text-soft">−{money(l.discount)}</span>}{money(l.price)}</td></tr>)}</tbody></table>
                    {off ? <Form className="mt-3 grid gap-3" go={() => run(async () => { const r = await api(`bills/${id}/cancel`, { lines: off, reason: why }); got.set(r.bill); setOff(null); tell(r.asked ? t('অনুরোধ মালিকের কাছে গেছে', 'The owner has been asked') : t('বাতিল হয়েছে', 'Cancelled')); })}><Field label={t('কেন বাতিল', 'Why')}>{(i) => <input id={i} autoFocus className="in" value={why} onChange={(e) => setWhy(e.target.value)} />}</Field><div className="flex gap-2"><button className="do" disabled={busy || !off.length || why.trim().length < 3}>{may('bill.approve') ? t('বাতিল করুন', 'Cancel them') : t('অনুমোদন চান', 'Ask for approval')}</button><button type="button" className="can" onClick={() => setOff(null)}>{t('থাক', 'Leave it')}</button></div></Form>
                        : (may('bill.ask') || may('bill.cancel')) && bill.net > 0 && <button className="quiet mt-2 -ml-2" onClick={() => setOff([])}>{t('টেস্ট বাতিল', 'Cancel a test')}</button>}
                    <div className="mt-4">{found.data?.[0]?.tests.map((x) => <div key={x.id} className="mb-2"><div className="font-semibold">{x.name}</div><SamplePath way={x} small /></div>)}</div>
                </div>
                <div>
                    <div className="num text-right text-big font-bold">{money(bill.net)}</div>
                    {bill.payments.map((p, i) => <div key={i} className="flex justify-between"><span>{p.amount < 0 ? t('ফেরত', 'Given back') : WAYS[p.method]?.()}</span><span className="num">{money(Math.abs(p.amount))}</span></div>)}
                    {bill.due > 0 && <div className="mt-1 flex justify-between border-t border-ink text-l font-bold"><span>{t('বাকি', 'Due')}</span><span className="num">{money(bill.due)}</span></div>}
                    {bill.due > 0 && may('pay') && !bill.practice && <Form className="mt-3 flex gap-2" go={pay}><input className="in num" aria-label={t('টাকা', 'Amount')} placeholder={taka(bill.due)} value={amount} onChange={(e) => setAmount(e.target.value)} /><select className="in" aria-label={t('কীভাবে', 'By')} value={way} onChange={(e) => setWay(e.target.value)}>{Object.entries(WAYS).map(([k, n]) => <option key={k} value={k}>{n()}</option>)}</select><button className="do" disabled={busy}>{t('নিন', 'Take')}</button></Form>}
                    {bill.back > 0 && (may('bill.cancel') || may('bill.refund')) && <button className="do mt-3 w-full" disabled={busy} onClick={() => run(async () => got.set(await api(`bills/${id}/refund`, { uuid: key.current, method: 'cash' })))}>{t(`${money(bill.back)} নগদ ফেরত দিন`, `Give back ${money(bill.back)} in cash`)}</button>}
                    <div className="mt-4 grid gap-2">{bill.samples.some((x) => x.state === 'waiting') && work.org.home && <button className="can" onClick={() => setHome(true)}><Icon name="house" />{t('বাড়ি থেকে নমুনা', 'Sample at home')}</button>}<button className="can" onClick={() => printPdf(`bills/${id}/receipt`)}><Icon name="printer" />{t('রসিদের প্রতিলিপি', 'Copy of the receipt')}</button>{bill.samples.length > 0 && <button className="can" onClick={() => printPdf(`bills/${id}/labels`)}><Icon name="label" />{t('লেবেল', 'Labels')}</button>}
                        {bill.share && (bill.orders.some((o) => o.ready) ? <a className="can" target="_blank" rel="noreferrer" href={`https://wa.me/${bill.share.phone}?text=${encodeURIComponent(bill.share.ready)}`}><Icon name="whatsapp-logo" />{t('"রিপোর্ট তৈরি" জানান', 'Say it is ready')}</a> : bill.due > 0 && <a className="can" target="_blank" rel="noreferrer" href={`https://wa.me/${bill.share.phone}?text=${encodeURIComponent(bill.share.due)}`}><Icon name="whatsapp-logo" />{t('বাকি মনে করান', 'Remind of the due')}</a>)}
                        {may('deliver') && <button className="can" disabled={busy} onClick={() => run(async () => { const r = await api(`bills/${id}/link`, {}); got.again(); tell(t(`নতুন লিংক হয়েছে, কোড ${digits(r.code)}। রসিদ আবার ছাপুন।`, `New link, code ${r.code}. Print the receipt again.`)); })}><Icon name="link-simple" />{t('রোগীর নতুন লিংক', 'New link for the patient')}</button>}</div>
                </div>
            </div>
        </Dialog>
    );
}

const NOTES = [1000, 500, 200, 100, 50, 20, 10, 5, 2, 1];
function Shift({ now, close }: { now: { counter: string | null; open: { id: number; at: string; by: string; float: number } | null } | null; close: () => void }) {
    const [float, setFloat] = useState(''), [notes, setNotes] = useState<Record<number, string>>({}), [other, setOther] = useState<Record<string, string>>({}), [reason, setReason] = useState(''), [ask, setAsk] = useState<{ difference: Record<string, number>; expected: Record<string, number> } | null>(null), [end, setEnd] = useState<any>(null), [busy, run] = useBusy();
    const cash = NOTES.reduce((n, v) => n + v * (parseInt(en(notes[v] ?? '')) || 0), 0) * 100;
    if (!now?.open) return <Dialog title={t('শিফট খুলুন', 'Open the shift')} close={close}><Form go={() => run(async () => { await api('shift', { float: paisa(float || '0') }); close(); })}><Field label={t('ড্রয়ারে এখন কত টাকা আছে', 'Money in the drawer now')}>{(i) => <input id={i} autoFocus className="in num text-xl" value={float} onChange={(e) => setFloat(e.target.value)} />}</Field><button className="do mt-4" disabled={busy || paisa(float || '0') === null}>{t('শিফট শুরু', 'Start')}</button></Form></Dialog>;
    if (end) return <Dialog title={t('শিফট বন্ধ হয়েছে', 'The shift is closed')} close={close}><Compare {...end} /></Dialog>;
    return (
        <Dialog title={t('শিফট বন্ধ: আগে টাকা গুনুন', 'Close the shift: count first')} close={close}>
            <Form go={() => run(async () => { try { setEnd(await api(`shift/${now.open!.id}/close`, { counted: { cash, ...Object.fromEntries(Object.entries(other).map(([k, v]) => [k, paisa(v) ?? 0])) }, reason: reason || null })); } catch (e) { if ((e as Refusal).reason !== 'DIFFERENCE') throw e; setAsk((e as Refusal).data as any); } })}>
                <div className="grid grid-cols-2 gap-x-6 gap-y-2">{NOTES.map((n) => <label key={n} className="flex items-center gap-2"><span className="num w-16 text-right">{money(n * 100)} ×</span><input className="in num" inputMode="numeric" value={notes[n] ?? ''} onChange={(e) => setNotes({ ...notes, [n]: e.target.value })} /></label>)}</div>
                <p className="num my-3 text-right text-xl font-bold">{money(cash)}</p>
                <div className="grid grid-cols-2 gap-3">{Object.entries(WAYS).filter(([k]) => k !== 'cash').map(([k, n]) => <Field key={k} label={n()}>{(i) => <input id={i} className="in num" value={other[k] ?? ''} onChange={(e) => setOther({ ...other, [k]: e.target.value })} />}</Field>)}</div>
                {ask && <div className="note mt-4"><p>{t('গোনা টাকা আর হিসাব মিলছে না।', 'The count and the books differ.')}</p><Compare expected={ask.expected} difference={ask.difference} /><Field label={t('কারণ', 'Reason')}>{(i) => <input id={i} autoFocus className="in" value={reason} onChange={(e) => setReason(e.target.value)} />}</Field></div>}
                <button className="do mt-4" disabled={busy || (!!ask && !reason.trim())}>{t('শিফট বন্ধ করুন', 'Close the shift')}</button>
            </Form>
        </Dialog>
    );
}
const Compare = ({ expected, difference }: { expected: Record<string, number>; difference: Record<string, number> }) => <table className="grid-table my-2"><thead><tr><th /><th className="text-right">{t('থাকার কথা', 'Should be')}</th><th className="text-right">{t('পার্থক্য', 'Difference')}</th></tr></thead><tbody>{Object.keys(WAYS).filter((k) => expected[k] || difference[k]).map((k) => <tr key={k}><td>{WAYS[k]()}</td><td className="num text-right">{money(expected[k])}</td><td className="num text-right font-semibold">{difference[k] === 0 ? t('মিলেছে', 'Equal') : money(difference[k])}</td></tr>)}</tbody></table>;

export function Asks({ close }: { close: () => void }) {
    const list = useLoad<{ id: number; bill: string; amount: number; reason: string; by: string; after_sample: boolean; at: string }[]>('asks'), [busy, run] = useBusy();
    return <Dialog title={t('বাতিলের অনুরোধ', 'Requests to cancel')} close={close}><State of={list} empty={t('কোনো অনুরোধ নেই।', 'Nothing to approve.')} />{list.data?.map((a) => <div key={a.id} className="border-b border-line py-3"><div className="flex justify-between"><strong className="num">{a.bill}</strong><strong className="num">{money(a.amount)}</strong></div><p>{a.reason}</p><p className="text-s text-soft">{a.by}, {when(a.at)}{a.after_sample && ' · ' + t('নমুনা নেওয়া হয়ে গেছে', 'the sample is taken')}</p><div className="mt-2 flex gap-2"><button className="do" disabled={busy} onClick={() => run(async () => { await api(`asks/${a.id}`, { yes: true }); await list.again(); })}>{t('বাতিল করুন', 'Approve')}</button><button className="can" disabled={busy} onClick={() => run(async () => { await api(`asks/${a.id}`, { yes: false }); await list.again(); })}>{t('না', 'No')}</button></div></div>)}</Dialog>;
}

export function Tokens({ close, only }: { close: () => void; only?: string }) {
    const board = useLoad<Record<string, any>>('queue', 10), [busy, run] = useBusy(), names: Record<string, string> = { desk: t('রিসেপশন', 'Reception'), sample: t('নমুনা', 'Samples'), imaging: t('ইমেজিং', 'Imaging'), doctor: t('ডাক্তার', 'Doctor') };
    const rows = Object.entries(names).filter(([k]) => !only || k === only);
    return <Dialog title={t('লাইনের টোকেন', 'Tokens')} close={close}><State of={board} empty="" />{board.data && rows.map(([k, n]) => { const l = Array.isArray(board.data) ? board.data.find((x: any) => x.line === k || x.key === k) : board.data![k]; return <div key={k} className="flex flex-wrap items-center gap-2 border-b border-line py-3"><strong className="w-24">{n}</strong><span className="num flex-1">{l ? <>{t('এখন', 'Now')} <strong className="text-l">{l.now ? digits(l.now) : '–'}</strong> · {t(`অপেক্ষায় ${digits(l.waiting ?? 0)}`, `${l.waiting ?? 0} waiting`)}</> : t('কেউ নেই', 'Nobody')}</span><button className="can" disabled={busy} onClick={() => run(async () => { const r = await api(`queue/${k}`, { priority: 0 }); tell(t(`টোকেন ${digits(r.no)}`, `Token ${r.no}`)); await board.again(); })}>{t('টোকেন দিন', 'Give')}</button><button className="can" disabled={busy} onClick={() => run(async () => { await api(`queue/${k}`, { priority: 1 }); await board.again(); })}>{t('বয়স্ক/গর্ভবতী', 'Priority')}</button><button className="do" disabled={busy} onClick={() => run(async () => { const r = await api(`queue/${k}/next`, {}); tell(r.no ? t(`ডাকুন ${digits(r.no)}`, `Call ${r.no}`) : t('লাইনে কেউ নেই', 'Nobody waits')); await board.again(); })}>{t('পরের জন', 'Next')}</button></div>; })}</Dialog>;
}
