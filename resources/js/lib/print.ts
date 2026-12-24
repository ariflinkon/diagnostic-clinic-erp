import { fail } from '../parts/ui';
import { Refusal } from './api';
import { t, url } from './base';

/** Prints a PDF of the server without leaving the page. With kiosk printing on, no window asks anything. */
export async function printPdf(path: string) {
    try {
        const answer = await fetch(url('api/' + path), { credentials: 'same-origin', headers: { Accept: 'application/pdf, application/json' } });
        if (!answer.ok) { const no = await answer.json().catch(() => null); throw no?.reason ? new Refusal(no.message, no.reason, answer.status) : new Error(); }
        const link = URL.createObjectURL(await answer.blob()), frame = document.createElement('iframe');
        document.querySelectorAll('iframe[data-print]').forEach((f) => f.remove());
        frame.dataset.print = '1';
        frame.title = 'print';
        frame.style.cssText = 'position:fixed;width:1px;height:1px;opacity:0;border:0;right:0;bottom:0';
        frame.src = link;
        frame.onload = () => { try { frame.contentWindow!.focus(); frame.contentWindow!.print(); } catch { window.open(link); } };
        document.body.append(frame);
        setTimeout(() => URL.revokeObjectURL(link), 120000);
    } catch (e) {
        fail(e instanceof Refusal ? e : new Refusal(t('কাগজটি আনা গেল না। ইন্টারনেট দেখে আবার চেষ্টা করুন।', 'The paper could not be fetched. Check the internet and try again.'), 'PRINT', 0));
    }
}
const W = '212222222122222221121223121322131222122213122312132212221213221312231212112232122132122231113222123122123221223211221132221231213212223112312131311222321122321221312212322112322211212123212321232121111323131123131321112313132113132311211313231113231311112133112331132131113123113321133121313121211331231131213113213311213131311123311321331121312113312311332111314111221411431111111224111422121124121421141122141221112214112412122114122411142112142211241211221114413111241112134111111242121142121241114212124112124211411212421112421211212141214121412121111143111341131141114113114311411113411311113141114131311141411131211412211214211232'.match(/.{6}/g)!;
/** Code 128 B as black bars, for a label printed without internet. */
export function code128(text: string): { x: number; w: number }[] {
    const codes = [104, ...[...text].map((c) => c.charCodeAt(0) - 32)];
    codes.push(codes.reduce((s, c, i) => s + c * (i || 1), 0) % 103);
    let x = 0;
    const bars: { x: number; w: number }[] = [];
    for (const p of [...codes.map((c) => W[c]), '2331112']) [...p].forEach((n, i) => { i % 2 === 0 && bars.push({ x, w: +n }); x += +n; });
    return bars;
}
export const code128Width = (text: string) => (text.length + 2) * 11 + 13;
