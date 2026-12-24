import { type FormEvent, type ReactNode, useEffect, useId, useRef, useState } from 'react';
import { api, type Loaded, Refusal } from '../lib/api';
import { digits, en, t, useWork } from '../lib/base';
import { Icon } from './icon';

/** Empty, loading, wrong, no internet: every list has the four. */
export function State({ of, empty, first, icon = 'rack' }: { of: Pick<Loaded<any>, 'error' | 'loading' | 'again'> & { data: any }; empty: string; first?: ReactNode; icon?: string }) {
    if (of.error && !of.data) return (
        <div className="p-8 text-center" role="alert"><Icon name={of.error.reason === 'OFFLINE' ? 'wifi-slash' : 'warning'} size={40} className="mx-auto mb-2 text-soft" /><p className="mb-3">{of.error.message}</p><button className="can" onClick={of.again}>{t('আবার চেষ্টা করুন', 'Try again')}</button></div>
    );
    if (of.loading && !of.data) return <div className="p-6" aria-busy="true"><span className="sr-only">{t('আনা হচ্ছে', 'Loading')}</span>{[70, 55, 62].map((w) => <div key={w} className="mb-3 h-5 bg-line" style={{ width: w + '%' }} />)}</div>;
    if (Array.isArray(of.data) ? of.data.length === 0 : !of.data) return <div className="p-8 text-center text-soft"><Icon name={icon} size={40} className="mx-auto mb-2" /><p className="mx-auto max-w-sm text-ink">{empty}</p>{first && <div className="mt-3">{first}</div>}</div>;
    return null;
}

export function Dialog({ title, close, children, wide = false }: { title: string; close?: () => void; children: ReactNode; wide?: boolean }) {
    const ref = useRef<HTMLDialogElement>(null);
    useEffect(() => { const d = ref.current; if (d && !d.open) { d.showModal(); /* the first field, not the cross */ d.querySelector<HTMLElement>('[data-body] :is(input:not([type=file]), select, textarea, .do):not(:disabled)')?.focus(); } return () => d?.close(); }, []);
    return (
        <dialog ref={ref} onCancel={(e) => { e.preventDefault(); close?.(); }} aria-label={title} className={`m-auto max-h-[92vh] w-[calc(100vw-24px)] overflow-auto border-t-4 border-wine bg-sheet p-0 text-ink backdrop:bg-black/50 ${wide ? 'max-w-4xl' : 'max-w-lg'}`} style={{ '--tw-backdrop': 1 } as any}>
            <div className="sticky top-0 z-10 flex items-center justify-between bg-sheet px-5 pt-4 pb-2"><h2>{title}</h2>{close && <button type="button" className="quiet" onClick={close} aria-label={t('বন্ধ করুন', 'Close')}><Icon name="x" plain /></button>}</div>
            <div data-body className="px-5 pb-5">{children}</div>
        </dialog>
    );
}

export function Field({ label, children, hint, error }: { label: string; children: (id: string) => ReactNode; hint?: string; error?: string }) {
    const id = useId();
    return <div><label htmlFor={id} className="mb-1 block text-s text-soft">{label}</label>{children(id)}{error ? <p className="mt-1 text-s font-semibold text-critical">{error}</p> : hint && <p className="mt-1 text-s text-soft">{hint}</p>}</div>;
}

let say: (text: string, bad?: boolean) => void = () => {};
export const tell = (text: string) => say(text);
export const fail = (e: unknown) => say(e instanceof Refusal ? e.message : t('কাজটি হয়নি।', 'It did not work.'), true);
export function Notices() {
    const [list, set] = useState<{ id: number; text: string; bad: boolean }[]>([]);
    useEffect(() => { let n = 0; say = (text, bad = false) => { const id = ++n; set((l) => [...l.slice(-2), { id, text, bad }]); setTimeout(() => set((l) => l.filter((x) => x.id !== id)), bad ? 9000 : 3500); }; }, []);
    return <div className="fixed bottom-4 left-1/2 z-50 flex -translate-x-1/2 flex-col gap-2" role="status" aria-live="polite" popover={undefined}>{list.map((n) => <div key={n.id} className="drop flex max-w-xl items-start gap-2 bg-ink px-4 py-3 text-sheet"><Icon name={n.bad ? 'warning' : 'check'} plain /><span>{n.text}</span></div>)}</div>;
}

/** Runs something once at a time and says what went wrong. */
export function useBusy() {
    const [busy, set] = useState(false);
    const on = useRef(false);
    return [busy, async (work: () => Promise<any>) => { if (on.current) return; on.current = true; set(true); try { await work(); } catch (e) { fail(e); } finally { on.current = false; set(false); } }] as const;
}

export const Form = ({ go, children, className = '' }: { go: () => void; children: ReactNode; className?: string }) => <form className={className} onSubmit={(e: FormEvent) => { e.preventDefault(); go(); }}>{children}</form>;

/** Six digits, asked again before something is signed. */
export function PinAsk({ title, close, go }: { title: string; close: () => void; go: (pin: string) => Promise<void> }) {
    const [pin, set] = useState('');
    const [busy, run] = useBusy();
    const has = useWork().me.has_pin;
    if (!has) return <SetPin close={close} />;
    return (
        <Dialog title={title} close={close}><Form go={() => run(async () => { try { await go(pin); } finally { set(''); } })}>
            <Field label={t('আপনার ৬ সংখ্যার PIN', 'Your PIN of 6 digits')}>{(id) => <input id={id} autoFocus className="in num text-xl tracking-[.4em]" type="password" inputMode="numeric" maxLength={6} value={pin} onChange={(e) => set(en(e.target.value).replace(/\D/g, ''))} autoComplete="off" />}</Field>
            <button className="do mt-4 w-full glove" disabled={pin.length !== 6 || busy}><Icon name="signature" />{t('নিশ্চিত করুন', 'Confirm')}</button>
        </Form></Dialog>
    );
}
export function SetPin({ close }: { close: () => void }) {
    const has = useWork().me.has_pin;
    const [v, set] = useState({ old: '', pin: '', again: '' });
    const [busy, run] = useBusy();
    const box = (key: 'old' | 'pin' | 'again', label: string) => <Field label={label}>{(id) => <input id={id} className="in num tracking-[.4em]" type="password" inputMode="numeric" maxLength={6} autoComplete="off" value={v[key]} onChange={(e) => set({ ...v, [key]: en(e.target.value).replace(/\D/g, '') })} />}</Field>;
    return (
        <Dialog title={has ? t('PIN বদলান', 'Change the PIN') : t('আগে নিজের PIN বসান', 'Set your PIN first')} close={close}>
            <p className="mb-3">{t('সই করা, আর কাউন্টারে দ্রুত বদলের জন্য এই PIN লাগবে। কাউকে জানাবেন না।', 'You need it to sign, and to take over at a counter. Tell nobody.')}</p>
            <Form className="grid gap-3" go={() => run(async () => { await api('pin', { old: v.old, pin: v.pin }); tell(t('PIN বসানো হয়েছে', 'The PIN is set')); location.reload(); })}>
                {has && box('old', t('এখনকার PIN', 'PIN now'))}{box('pin', t('নতুন PIN', 'New PIN'))}{box('again', t('আবার লিখুন', 'Once more'))}
                <button className="do" disabled={busy || v.pin.length !== 6 || v.pin !== v.again}>{t('রাখুন', 'Keep')}</button>
            </Form>
        </Dialog>
    );
}

export const Flag = ({ flag }: { flag: string }) => {
    const say: Record<string, string> = { L: '↓ L', H: '↑ H', LL: '↓↓ LL', HH: '↑↑ HH', A: 'A', '?': '?' };
    return say[flag] ? <span className={`flag-${flag} whitespace-nowrap`}>{say[flag]}</span> : flag === 'none' ? <span className="text-s text-soft">{t('মাত্রা বসানো নেই', 'No range set')}</span> : null;
};

type Row = { value: string; range: { low?: string | null; high?: string | null } | null; before?: { value: string; same_method: boolean }[] };
/** The range line: the normal part shaded, today full, earlier ones hollow. The same on paper, here and on the patient's page. */
export function RangeLine({ row, width = 140 }: { row: Row; width?: number }) {
    const num = (v?: string | null) => (v && /^-?\d+(\.\d+)?$/.test(v) ? Number(v) : null);
    const [low, high, now] = [num(row.range?.low), num(row.range?.high), num(row.value)];
    if (now === null || (low === null && high === null)) return null;
    const a = low ?? 0, b = high ?? Math.max(now, a) * 1.4, span = Math.max(b - a, 1e-9), from = a - span * 0.6, to = b + span * 0.6;
    const x = (v: number) => 5 + Math.max(0, Math.min(1, (v - from) / (to - from))) * (width - 10);
    const xa = low === null ? 5 : x(a), xb = high === null ? width - 5 : x(b);
    return (
        <svg width={width} height="16" viewBox={`0 0 ${width} 16`} role="img" aria-label={t(`মাত্রা ${row.range?.low ?? ''}–${row.range?.high ?? ''}, এখন ${row.value}`, `Range ${row.range?.low ?? ''}–${row.range?.high ?? ''}, now ${row.value}`)}>
            <rect x={xa} y="4" width={Math.max(1, xb - xa)} height="8" fill="var(--shade)" /><line x1="5" y1="8" x2={width - 5} y2="8" stroke="var(--soft)" />
            {(row.before ?? []).filter((o) => o.same_method && num(o.value) !== null).slice().reverse().map((o, i) => <circle key={i} cx={x(num(o.value)!)} cy="8" r="3" fill="var(--sheet)" stroke="var(--soft)" strokeWidth="1.2" />)}
            <circle cx={x(now)} cy="8" r="4" fill="var(--ink)" />
        </svg>
    );
}
export const count = (n: number, bn: string, eng: string) => t(`${digits(n)}টি ${bn}`, `${n} ${eng}`);
