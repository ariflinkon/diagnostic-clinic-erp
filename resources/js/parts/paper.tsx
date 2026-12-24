import { createPortal } from 'react-dom';
import { clock, day, digits, money, sexName } from '../lib/base';
import { code128, code128Width } from '../lib/print';

export type Paper = { org: string; no: string; at: Date; name: string; age: string; sex: string | null; code: string; lines: { name: string; price: number }[]; gross: number; discount: number; paid: number; net: number; promised: Date | null; prep: string[]; by: string; tubes: { barcode: string; codes: string[]; name: string }[] };
/** Receipt and labels made by the browser itself, for the hours without internet. The link for the patient comes later, on a copy. */
export function OfflinePaper({ p }: { p: Paper }) {
    return createPortal(
        <div className="print-only" style={{ fontSize: '9pt', lineHeight: 1.35, width: '72mm' }}>
            <div style={{ textAlign: 'center', fontWeight: 700, fontSize: '12pt' }}>{p.org}</div>
            <div style={{ display: 'flex', justifyContent: 'space-between' }}><b>{p.no}</b><span>{day(p.at)} {clock(p.at)}</span></div>
            <div><b>{p.name}</b>, {digits(p.age)}{p.sex && ', ' + sexName(p.sex)}</div><hr />
            {p.lines.map((l, i) => <div key={i} style={{ display: 'flex', justifyContent: 'space-between' }}><span>{l.name}</span><span>{money(l.price)}</span></div>)}<hr />
            <div style={{ display: 'flex', justifyContent: 'space-between' }}><span>মোট</span><span>{money(p.gross)}</span></div>
            {p.discount > 0 && <div style={{ display: 'flex', justifyContent: 'space-between' }}><span>ছাড়</span><span>−{money(p.discount)}</span></div>}
            <div style={{ display: 'flex', justifyContent: 'space-between' }}><span>নেওয়া হয়েছে</span><span>{money(Math.min(p.paid, p.net))}</span></div>
            <div style={{ display: 'flex', justifyContent: 'space-between', fontWeight: 700 }}><span>বাকি</span><span>{money(Math.max(0, p.net - p.paid))}</span></div>
            {p.promised && <p style={{ border: '1px solid #000', padding: 4, textAlign: 'center' }}>রিপোর্ট পাবেন<br /><b>{day(p.promised)}, {clock(p.promised)}</b></p>}
            {p.prep.map((x) => <div key={x}>• {x}</div>)}
            <p style={{ fontSize: '8pt' }}>নিয়েছেন: {p.by}। রিপোর্ট নিতে এই রসিদ আনুন।</p>
            {p.tubes.map((x) => <div key={x.barcode} style={{ breakBefore: 'page', width: '48mm', fontSize: '7.5pt', lineHeight: 1.1 }}><b>{p.name.slice(0, 26)}</b><br />{p.age} {p.sex?.[0]?.toUpperCase()} {p.no}<svg viewBox={`-10 0 ${code128Width(x.barcode) + 20} 30`} preserveAspectRatio="none" style={{ display: 'block', width: '46mm', height: '10mm' }}>{code128(x.barcode).map((r, i) => <rect key={i} x={r.x} y="0" width={r.w} height="30" fill="#000" />)}</svg><b>{x.barcode}</b> {x.name}: {x.codes.join(' ').toUpperCase()}</div>)}
        </div>, document.body);
}
