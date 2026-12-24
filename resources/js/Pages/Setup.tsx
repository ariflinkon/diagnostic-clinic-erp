import { useEffect, useState } from 'react';
import { api, useLoad } from '../lib/api';
import { digits, isoDay, t, url } from '../lib/base';
import { Icon } from '../parts/icon';
import { Shell } from '../parts/shell';
import { Field, Form, State, tell, useBusy } from '../parts/ui';
import { Counters, KINDS, Papers, useAll } from '../settings/centre';
import { People } from '../settings/people';
import { Prices } from '../settings/prices';

/** Thirty minutes from nothing to the first report. */
export default function Setup() {
    const [at, setAt] = useState(+(sessionStorage.getItem('setup') ?? 0)), all = useAll(), lab = all.data ? !['chamber', 'clinic'].includes(all.data.org.kind) : true;
    const steps: [string, string, () => React.ReactNode][] = [['kind', t('ধরন ও ঠিকানা', 'Kind and address'), () => <Kind all={all} next={() => go(1)} />], ...(lab ? [['tests', t('কোন কোন টেস্ট', 'Which tests'), () => <Choose next={() => go(1)} />]] as any : []), ['prices', t('নিজের দাম', 'Your prices'), () => <Prices bare />], ['paper', t('প্যাড ও মার্জিন', 'Pad and margins'), () => <Papers />], ['people', t('স্বাক্ষরকারী ও কর্মী', 'Signers and staff'), () => <People />], ['counter', t('এই কাউন্টার', 'This counter'), () => <Counters />], ['try', t('পরীক্ষামূলক বিল', 'A practice bill'), () => <Try lab={lab} />]];
    const go = (n: number) => { const x = Math.max(0, Math.min(steps.length - 1, at + n)); setAt(x); sessionStorage.setItem('setup', String(x)); };
    const now = steps[Math.min(at, steps.length - 1)];
    return (
        <Shell title={t('প্রথম সাজানো', 'Setting up')} desk="setup">
            <div className="grid min-h-full lg:grid-cols-[260px_minmax(0,1fr)]">
                <ol className="border-r border-line bg-sheet p-4 max-lg:flex max-lg:overflow-x-auto">{steps.map((s, i) => <li key={s[0]}><button className={`flex min-h-12 w-full items-center gap-3 px-3 text-left whitespace-nowrap ${i === at ? 'pick font-semibold' : ''}`} aria-current={i === at ? 'step' : undefined} onClick={() => go(i - at)}><span className="num w-5 text-l">{digits(i + 1)}</span>{s[1]}{i < at && <Icon name="check" plain size={16} />}</button></li>)}</ol>
                <div className="min-w-0 p-6"><div className="max-w-5xl">{now[2]()}</div><div className="mt-6 flex gap-2">{at > 0 && <button className="can" onClick={() => go(-1)}>{t('আগেরটি', 'Back')}</button>}{at < steps.length - 1 && at > 0 && now[0] !== 'tests' && <button className="do" onClick={() => go(1)}>{t('পরেরটি', 'Next')}</button>}</div></div>
            </div>
        </Shell>
    );
}
function Kind({ all, next }: { all: ReturnType<typeof useAll>; next: () => void }) {
    const o = all.data?.org, b = all.data?.branches[0], [v, set] = useState<Record<string, string>>({}), [busy, run] = useBusy();
    if (!o) return <State of={all} empty="" />;
    const kind = v.kind ?? o.kind, box = (k: string, n: string, was: string | null | undefined) => <Field label={n}>{(i) => <input id={i} className="in" value={v[k] ?? was ?? ''} onChange={(e) => set({ ...v, [k]: e.target.value })} />}</Field>;
    return <Form go={() => run(async () => { const { licence, ...org } = v; all.set(await api('settings', { org })); if (b && licence) await api('things/branches/' + b.id, { name: b.name, address: v.address ?? o.address, licence_address: licence, is_collection: false, active: true }); next(); })}><h1 className="mb-4 text-xl">{t('আপনার প্রতিষ্ঠান কেমন?', 'What do you run?')}</h1><div className="mb-6 grid gap-px bg-line sm:grid-cols-5" role="radiogroup">{Object.entries(KINDS()).map(([k, [n, icon]]) => <button key={k} type="button" role="radio" aria-checked={kind === k} className={`flex min-h-28 flex-col items-center justify-center gap-2 p-3 text-center ${kind === k ? 'pick font-semibold' : 'bg-sheet'}`} onClick={() => set({ ...v, kind: k })}><Icon name={icon} size={36} />{n}</button>)}</div><div className="grid max-w-2xl gap-4 sm:grid-cols-2">{box('name', t('নাম', 'Name'), o.name)}{box('phone', t('ফোন (রসিদে)', 'Phone, on the receipt'), o.phone)}<div className="sm:col-span-2">{box('address', t('ঠিকানা', 'Address'), o.address)}</div><div className="sm:col-span-2">{box('licence', t('লাইসেন্সে লেখা ঠিকানা', 'Address on the licence'), b?.licence_address)}</div></div><button className="do mt-5" disabled={busy}>{t('রেখে এগিয়ে যান', 'Save and go on')}</button></Form>;
}
function Choose({ next }: { next: () => void }) {
    const got = useLoad<{ depts: Record<string, string>; tests: { code: string; name: string; dept: string; have: boolean }[] }>('setup/tests'), [on, setOn] = useState<Set<string> | null>(null), [busy, run] = useBusy(), d = got.data;
    useEffect(() => { d && !on && setOn(new Set(d.tests.filter((x) => x.have).map((x) => x.code))); }, [d]);
    if (!d || !on) return <State of={got} empty="" />;
    const depts = [...new Set(d.tests.map((x) => x.dept))], fresh = d.tests.filter((x) => on.has(x.code) && !x.have).map((x) => x.code), flip = (codes: string[], add: boolean) => { const n = new Set(on); codes.forEach((c) => (add ? n.add(c) : n.delete(c))); setOn(n); };
    return <><h1 className="mb-1 text-xl">{t('যেসব টেস্ট করেন সেগুলো বাছুন', 'Choose the tests you do')}</h1><p className="mb-4 max-w-prose text-soft">{t('নাম, কোড, টিউব ও ফলের ঘর সাজানো আছে। স্বাভাবিক মাত্রা নেই; নিজের কিট দেখে পরে বসাবেন।', 'Names, codes, tubes and fields are ready. There are no reference ranges; you add them from your kits.')}</p>{depts.map((k) => { const mine = d.tests.filter((x) => x.dept === k), full = mine.every((x) => on.has(x.code)); return <fieldset key={k} className="mb-3 bg-sheet p-4"><legend className="sr-only">{d.depts[k]}</legend><label className="mb-2 flex items-center gap-2 font-semibold"><input type="checkbox" checked={full} onChange={(e) => flip(mine.filter((x) => !x.have).map((x) => x.code), e.target.checked)} />{d.depts[k]}</label><div className="grid gap-x-6 sm:grid-cols-2 lg:grid-cols-3">{mine.map((x) => <label key={x.code} className="flex items-center gap-2 py-1"><input type="checkbox" disabled={x.have} checked={on.has(x.code)} onChange={(e) => flip([x.code], e.target.checked)} /><span className="flex-1">{x.name}</span><span className="num text-s text-soft">{x.code}</span></label>)}</div></fieldset>; })}<button className="do" disabled={busy || !on.size} onClick={() => run(async () => { fresh.length && (await api('setup/tests', { codes: fresh })); next(); })}>{t(`${digits(on.size)}টি টেস্ট নিয়ে এগিয়ে যান`, `Go on with ${on.size} tests`)}</button></>;
}
function Try({ lab }: { lab: boolean }) {
    const [busy, run] = useBusy(), bills = useLoad<{ bills: { no: string }[] }>(`bills?day=${isoDay()}`);
    return <><h1 className="mb-1 text-xl">{t('একটি পরীক্ষামূলক বিল করে দেখুন', 'Try one bill')}</h1><p className="mb-4 max-w-prose">{t('রিসেপশনে "মিশ্র টাকা…" খুলে "অনুশীলন" টিক দিয়ে বিল করুন। এতে টাকা বা হিসাব বদলাবে না, আর কাগজে "অনুশীলন" লেখা থাকবে।', 'At the reception open "Mixed money…" and tick "Practice only". Money and books stay untouched and the paper says it is practice.')}{lab && ' ' + t('তারপর নমুনা, ল্যাব, সই ও ডেলিভারি ঘুরে আসুন।', 'Then walk it through samples, laboratory, signing and delivery.')}</p>{(bills.data?.bills.length ?? 0) > 0 && <p className="mb-4 flex items-center gap-2"><Icon name="check" plain />{t('আজ বিল হয়েছে', 'Billed today')}: <span className="num">{bills.data!.bills[0].no}</span></p>}<button className="do" disabled={busy} onClick={() => run(async () => { await api('setup/done', {}); sessionStorage.removeItem('setup'); tell(t('সাজানো শেষ', 'All set')); location.href = url(''); })}>{t('সাজানো শেষ, কাজ শুরু', 'Done, start working')}</button></>;
}
