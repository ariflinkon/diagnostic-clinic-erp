import { useEffect, useState } from 'react';
import { api, useLoad } from '../lib/api';
import { digits, en, t, useMay, when } from '../lib/base';
import { State, tell, useBusy } from '../parts/ui';
import { Reason } from './lab';

type Machine = { id: number; name: string; dept: string; overdue: boolean };
type Run = { id: number; values: { control: number; level: string; value: string; z: string }[]; verdict: 'ok' | 'warning' | 'rejected'; rule: string | null; at: string; by: string; fix_note: string | null };
type Set = { field_id: number; name: string; unit: string | null; blocked: boolean; controls: { id: number; level: string; lot: string; mean: string; sd: string; expires_on: string | null; source: string }[]; runs: Run[] };

/** Levey-Jennings: each run by how many SD it is from the mean. */
function Chart({ s }: { s: Set }) {
    const W = 640, H = 190, step = Math.min(40, (W - 70) / Math.max(1, s.runs.length - 1)), y = (z: number) => H / 2 - Math.max(-4, Math.min(4, z)) * 22;
    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full" role="img" aria-label={t(`${s.name}: শেষ ${digits(s.runs.length)} বারের কন্ট্রোল`, `${s.name}: the last ${s.runs.length} controls`)}>
            <rect x="44" y={y(2)} width={W - 50} height={y(-2) - y(2)} fill="var(--shade)" opacity=".45" />
            {[-3, -2, -1, 0, 1, 2, 3].map((z) => <g key={z}><line x1="44" x2={W - 6} y1={y(z)} y2={y(z)} stroke={Math.abs(z) === 3 ? 'var(--ink)' : 'var(--line)'} strokeWidth={z === 0 ? 1.5 : 1} /><text x="38" y={y(z) + 4} textAnchor="end" fontSize="12" fill="var(--soft)">{z === 0 ? 'Mean' : `${z > 0 ? '+' : '−'}${Math.abs(z)} SD`}</text></g>)}
            {s.controls.map((c, k) => { const pts = s.runs.flatMap((r, i) => r.values.filter((x) => x.control === c.id).map((x) => ({ x: 56 + i * step, z: Number(x.z), value: x.value, r }))); return <g key={c.id}><polyline points={pts.map((p) => `${p.x},${y(p.z)}`).join(' ')} fill="none" stroke="var(--ink)" strokeDasharray={k ? '4 3' : undefined} />{pts.map((p, i) => <g key={i}>{k ? <rect x={p.x - 4} y={y(p.z) - 4} width="8" height="8" fill={p.r.verdict === 'rejected' ? 'var(--critical)' : 'var(--sheet)'} stroke="var(--ink)" /> : <circle cx={p.x} cy={y(p.z)} r="4.500" fill={p.r.verdict === 'rejected' ? 'var(--critical)' : 'var(--ink)'} />}{p.r.verdict !== 'ok' && k === 0 && <text x={p.x} y={y(p.z) - 9} textAnchor="middle" fontSize="12" fill="var(--ink)">{p.r.rule}</text>}<title>{`${c.level}: ${p.value} · ${when(p.r.at)} · ${p.r.by}`}</title></g>)}</g>; })}
        </svg>
    );
}
export function Controls() {
    const machines = useLoad<Machine[]>('machines'), [id, setId] = useState<number | null>(null), may = useMay(), sets = useLoad<Set[]>(id ? `machines/${id}/controls` : null), [v, setV] = useState<Record<string, string>>({}), [fix, setFix] = useState<Run | null>(null), [busy, run] = useBusy();
    useEffect(() => { if (!id && machines.data?.[0]) setId(machines.data[0].id); }, [machines.data]);
    return (
        <div className="grid min-h-0 flex-1 max-lg:overflow-y-auto lg:grid-cols-[240px_minmax(0,1fr)]">
            <nav className="border-r border-line bg-sheet lg:overflow-y-auto" aria-label={t('যন্ত্র', 'Machines')}><State of={machines} empty={t('কোনো যন্ত্র বসানো নেই।', 'No machine yet.')} icon="analyser" />{machines.data?.map((m) => <button key={m.id} className={`row ${m.id === id ? 'pick font-semibold' : ''}`} onClick={() => setId(m.id)}>{m.name}{m.overdue && <span className="text-s text-high">{t('calibration বাকি', 'calibration due')}</span>}</button>)}</nav>
            <div className="p-4 lg:overflow-y-auto">
                {id && <State of={sets} icon="chart-line" empty={t('এই যন্ত্রে কোনো কন্ট্রোল বসানো নেই। কন্ট্রোলের কাগজ দেখে Mean ও SD বসান।', 'No control for this machine. Enter mean and SD from the leaflet.')} first={may('qc.manage') && <a className="can" href="../settings/controls">{t('কন্ট্রোল যোগ করুন', 'Add a control')}</a>} />}
                {sets.data?.map((s) => { const last = s.runs.at(-1), key = (l: number) => `${s.field_id}:${l}`; return (
                    <article key={s.field_id} className="mb-5 bg-sheet p-4">
                        <div className="flex flex-wrap items-baseline gap-4"><h2>{s.name}</h2><span className="text-s text-soft">{s.controls.map((c) => `${c.level}: ${c.mean} ± ${c.sd} ${s.unit ?? ''}, lot ${c.lot}`).join(' · ')}</span></div>
                        {s.blocked && <div className="stop my-2 flex flex-wrap items-center gap-3"><strong>{t(`কন্ট্রোল বাতিল (${last?.rule ?? ''})। এই যন্ত্রের এই টেস্ট আটকে আছে।`, `Rejected (${last?.rule ?? ''}). This test on this machine is stopped.`)}</strong>{last && may('qc.run') && <button className="can" onClick={() => setFix(last)}>{t('কী ঠিক করলেন লিখুন', 'Write what was corrected')}</button>}</div>}
                        {s.runs.length ? <Chart s={s} /> : <p className="py-4 text-soft">{t('আজ প্রথম কন্ট্রোল চালিয়ে মান লিখুন।', 'Run the first control and enter it.')}</p>}
                        <form className="mt-2 flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); void run(async () => { const r = await api(`machines/${id}/controls`, { field_id: s.field_id, values: Object.fromEntries(s.controls.filter((c) => v[key(c.id)]?.trim()).map((c) => [c.id, en(v[key(c.id)])])) }); setV({}); await sets.again(); tell(r.verdict === 'ok' ? t('ঠিক আছে', 'In control') : r.verdict === 'warning' ? t(`সতর্কতা (${r.rule})`, `Warning (${r.rule})`) : t(`বাতিল (${r.rule})`, `Rejected (${r.rule})`)); }); }}>{s.controls.map((c) => <label key={c.id} className="text-s text-soft">{c.level}<input className="in num w-32" inputMode="decimal" value={v[key(c.id)] ?? ''} onChange={(e) => setV({ ...v, [key(c.id)]: e.target.value })} /></label>)}<button className="do" disabled={busy || !s.controls.some((c) => v[key(c.id)]?.trim())}>{t('মান রাখুন', 'Save')}</button></form>
                    </article>); })}
            </div>
            {fix && <Reason title={t('কী ঠিক করলেন', 'What was corrected')} close={() => setFix(null)} go={async (note) => { await api(`control-runs/${fix.id}/fix`, { note }); setFix(null); await sets.again(); }} />}
        </div>
    );
}
