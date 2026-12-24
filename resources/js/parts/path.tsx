import { clock, day, minutes, t, today } from '../lib/base';

export type Way = { steps: { key: string; at: string | null; by: string | null }[]; at: string; waiting: number; late: boolean; note: string | null };
const names = (): Record<string, string> => ({ billed: t('বিল', 'Billed'), taken: t('নমুনা', 'Sample'), received: t('ল্যাবে', 'In lab'), entered: t('ফল', 'Result'), verified: t('যাচাই', 'Verified'), signed: t('সই', 'Signed'), delivered: t('ডেলিভারি', 'Delivered') });
/** The way of a sample on one straight line. What is done is solid; where it stands still the line is hollow, with the minutes. */
export function SamplePath({ way, small = false }: { way: Way; small?: boolean }) {
    const last = way.steps.reduce((n, s, i) => (s.at ? i : n), 0), n = way.steps.length, say = names();
    return (
        <ol className="relative grid" style={{ gridTemplateColumns: `repeat(${n}, minmax(0, 1fr))` }}>
            {way.steps.map((s, i) => {
                const done = i <= last, next = i === last + 1;
                return (
                    <li key={s.key} className="relative min-w-0 pr-1">
                        <div className="relative h-5">
                            {i < n - 1 && (i < last ? <span className="absolute top-[7px] right-0 left-0 h-1.500 bg-wine" style={{ height: 6 }} /> : <span className={`absolute top-[7px] right-0 left-0 ${i === last ? (way.late ? 'border-high' : 'border-wine') : 'border-line'}`} style={{ height: 6, borderTopWidth: 1.5, borderBottomWidth: 1.5 }} />)}
                            <span className={`absolute top-0.5 left-0 h-4 w-4 rounded-full border-2 ${done ? 'border-wine bg-wine' : 'border-field bg-sheet'}`} />
                            {i === last && i < n - 1 && way.waiting > 0 && <span className={`absolute top-0 left-1/2 -translate-x-1/3 bg-sheet px-1 text-s leading-5 font-semibold whitespace-nowrap ${way.late ? 'text-high' : 'text-ink'}`}>{minutes(way.waiting)}</span>}
                        </div>
                        <div className={`truncate text-s ${done ? 'font-semibold' : next ? '' : 'text-soft'}`}>{say[s.key]}</div>
                        {!small && s.at && <div className="num truncate text-s text-soft">{today(s.at) ? '' : day(s.at).split('/').slice(0, 2).join('/') + ' '}{clock(s.at)}{s.by && <><br />{s.by}</>}</div>}
                    </li>
                );
            })}
            {way.note && <li className="col-span-full mt-1 text-s font-semibold text-high">{way.note}</li>}
        </ol>
    );
}
