/** The sums of a bill in the browser. The same rules as App\Domain\Bill; the server works them out again and refuses when they differ. */
export type Item = { type: 'test' | 'panel'; id: number; code: string; name: string; dept: string; kind?: 'lab' | 'imaging'; specimen?: string | null; tube?: string | null; minutes?: number; run_days?: string; run_at?: string | null; prep?: string | null; price: number | null; tests?: number[] };
export type Discount = { kind: 'percent' | 'amount'; value: string | number; dept?: 'pathology' | 'imaging' };
export type Line = Item & { charged: number; discount: number; own: number[]; group: 'pathology' | 'imaging' };

export const IMAGING = ['usg', 'xray', 'ecg', 'echo', 'ct', 'mri', 'endoscopy', 'pft'];

/** "12.5" percent of whole paisa, rounded half up once. No float. */
export function percent(amount: number, typed: string): number {
    const m = /^(\d{1,3})(?:\.(\d{1,2}))?$/.exec(typed);
    if (!m) return 0;
    return Number((BigInt(amount) * BigInt(+m[1] * 100 + +(m[2] ?? '').padEnd(2, '0')) + 5000n) / 10000n);
}
export function split(amount: number, weights: number[]): number[] {
    const sum = BigInt(weights.reduce((a, b) => a + b, 0));
    if (sum === 0n) return weights.map(() => 0);
    const parts = weights.map((w) => Number((BigInt(amount) * BigInt(w)) / sum)), rests = weights.map((w, i) => ({ i, r: (BigInt(amount) * BigInt(w)) % sum }));
    rests.sort((a, b) => (a.r === b.r ? a.i - b.i : a.r > b.r ? -1 : 1));
    let left = amount - parts.reduce((a, b) => a + b, 0);
    for (const { i } of rests) { if (left-- <= 0) break; parts[i]++; }
    return parts;
}
/** Panels first; a test that a panel has anyway is not charged again. */
export function lines(items: Item[], all: Item[]): Line[] {
    const test = new Map(all.filter((i) => i.type === 'test').map((i) => [i.id, i])), seen = new Set<number>(), out: Line[] = [];
    const once = items.filter((x, i) => items.findIndex((y) => y.type === x.type && y.id === x.id) === i);
    for (const item of [...once.filter((i) => i.type === 'panel'), ...once.filter((i) => i.type === 'test')]) {
        const own = item.type === 'panel' ? item.tests! : [item.id], fresh = own.filter((t) => !seen.has(t));
        if (!fresh.length) continue;
        const charged = own.filter((t) => seen.has(t)).reduce((p, t) => Math.max(0, p - (test.get(t)?.price ?? 0)), item.price ?? 0);
        fresh.forEach((t) => seen.add(t));
        out.push({ ...item, charged, discount: 0, own: fresh, group: (item.type === 'panel' ? test.get(fresh[0])?.kind : item.kind) === 'imaging' ? 'imaging' : 'pathology' });
    }
    return out;
}
export function total(ls: Line[], discounts: Discount[]) {
    const out = ls.map((l) => ({ ...l, discount: 0 }));
    for (const d of discounts) {
        const on = out.filter((l) => (!d.dept || l.group === d.dept) && l.charged > l.discount);
        if (!on.length) continue;
        const open = on.map((l) => l.charged - l.discount), parts = d.kind === 'percent' ? on.map((l) => percent(l.charged, String(d.value))) : split(Math.min(Number(d.value), open.reduce((a, b) => a + b, 0)), open);
        on.forEach((l, i) => (l.discount += Math.min(parts[i], open[i])));
    }
    const gross = out.reduce((n, l) => n + l.charged, 0), discount = out.reduce((n, l) => n + l.discount, 0);
    return { lines: out, gross, discount, net: gross - discount };
}
/** When the last of them is ready. Dhaka is always six hours ahead of UTC. */
export function promise(ls: Line[], all: Item[], urgent: boolean, busy = 1, from = Date.now()): Date | null {
    const test = new Map(all.filter((i) => i.type === 'test').map((i) => [i.id, i])), six = 6 * 3600e3;
    let last = 0;
    for (const id of ls.flatMap((l) => l.own)) {
        const t = test.get(id);
        if (!t) continue;
        const [h, m] = (t.run_at ?? '09:00').split(':').map(Number), hour = (h * 60 + m) * 6e4;
        let start = from + six;
        if (t.run_at) { const batch = Math.floor(start / 864e5) * 864e5 + hour; start = start > batch ? batch + 864e5 : batch; }
        for (let i = 0; i < 7 && !(t.run_days || '1234567').includes(String(new Date(start).getUTCDay() || 7)); i++) start = Math.floor(start / 864e5 + 1) * 864e5 + hour;
        last = Math.max(last, start + (urgent ? Math.floor((t.minutes ?? 0) / 2) : (t.minutes ?? 0) * busy) * 6e4);
    }
    return last ? new Date(Math.ceil(last / 3e5) * 3e5 - six) : null;
}
export function tubes(ls: Line[], all: Item[]) {
    const test = new Map(all.filter((i) => i.type === 'test').map((i) => [i.id, i])), out = new Map<string, { specimen: string | null; tube: string | null; codes: string[]; dept: string }>();
    for (const id of ls.flatMap((l) => l.own)) {
        const t = test.get(id);
        if (!t || t.kind !== 'lab') continue;
        const key = `${t.specimen ?? ''}|${t.tube ?? ''}|${t.dept}`;
        out.set(key, { specimen: t.specimen ?? null, tube: t.tube ?? null, dept: t.dept, codes: [...(out.get(key)?.codes ?? []), t.code] });
    }
    return [...out.values()];
}
const isPhone = (w: string) => /^(\+?88)?01\d{3,9}$/.test(w);
/** One line: a phone number, or part of a name after "@", then codes. What is not known stays in `open`. */
export function read(text: string, all: Item[]) {
    const words = text.toLowerCase().split(/\s+/).filter(Boolean), byCode = new Map(all.map((i) => [i.code, i]));
    const found: Item[] = [], open: string[] = [];
    let phone = '', name = '', urgent = false;
    for (const w of words) {
        const hit = byCode.get(w);
        if (hit) found.push(hit);
        else if (isPhone(w) || (w.startsWith('01') && /^\d+$/.test(w))) phone = w.replace(/^\+?88/, '');
        else if (/^p-?\d+$/.test(w)) phone = w;
        else if (w.startsWith('@')) name = w.slice(1).replace(/_/g, ' ');
        else if (w === '!') urgent = true;
        else open.push(w);
    }
    return { found, open, phone, name, urgent };
}
export function suggest(word: string, all: Item[], n = 8): Item[] {
    const w = word.toLowerCase();
    if (!w || isPhone(w) || w.startsWith('@')) return [];
    const rank = (i: Item) => (i.code.startsWith(w) ? 0 : i.name.toLowerCase().startsWith(w) ? 1 : i.name.toLowerCase().split(/[\s,(/&-]+/).some((p) => p.startsWith(w)) ? 2 : i.name.toLowerCase().includes(w) && w.length > 2 ? 3 : 9);
    return all.map((i) => [rank(i), i] as const).filter(([r]) => r < 9).sort((a, b) => a[0] - b[0] || a[1].code.length - b[1].code.length).slice(0, n).map(([, i]) => i);
}
export function barcode(letter: string, seq: number, tube: number): string {
    const no = letter.length === 1 ? letter.charCodeAt(0) - 64 : (letter.charCodeAt(0) - 64) * 26 + letter.charCodeAt(1) - 64;
    const body = String(no).padStart(2, '0') + String(seq).padStart(6, '0') + String(tube).padStart(2, '0');
    const sum = [...body].reverse().reduce((s, d, i) => s + (i % 2 === 0 ? (+d * 2 > 9 ? +d * 2 - 9 : +d * 2) : +d), 0);
    return body + ((10 - (sum % 10)) % 10);
}

/** An age or a birth date the server will take: asked before a bill is kept without internet, for nobody can be asked later. The same words as PatientDesk::born. */
export function ageFits(typed: string, now = new Date()): boolean {
    const s = typed.trim().toLowerCase();
    if (!s) return true;
    const d = /^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$/.exec(s);
    if (d) { const x = new Date(Date.UTC(+d[3], +d[2] - 1, +d[1])); return x.getUTCDate() === +d[1] && x.getUTCMonth() === +d[2] - 1 && x <= now && now.getUTCFullYear() - +d[3] <= 124; }
    const m = /^(\d{1,3})\s*(y|yr|years?|বছর|m|mo|months?|মাস|d|days?|দিন|h|hours?|ঘণ্টা|ঘন্টা)?$/u.exec(s);
    return !!m && (+m[1] <= 125 || /^[mdhমদঘ]/.test(m[2] ?? ''));
}
