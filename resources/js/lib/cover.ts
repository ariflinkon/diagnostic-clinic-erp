/**
 * What may stand uncovered on a picture sent to the support. Everything is covered unless it is a sentence of the software itself,
 * so a page made later is covered too without anybody thinking of it.
 */
const said = new Set<string>(), heard = new Set<string>();
let full = false;
const tidy = (s: string) => s.replace(/\s+/g, ' ').trim();

/** A sentence of the software. */
export function keep(s: string): string {
    if (said.size > 20000) said.clear();
    said.add(s);
    return s;
}

/** Any word that came with an answer of the server may be a patient's: a sentence that holds it is covered. */
export function hear(x: unknown): void {
    if (typeof x === 'string') {
        const s = tidy(x);
        if (s.length > 1 && s.length < 200 && /\p{L}/u.test(s)) heard.size > 40000 ? (full = true) : heard.add(s.toLowerCase());
    } else if (Array.isArray(x)) x.forEach(hear);
    else if (x && typeof x === 'object') Object.values(x).forEach(hear);
}

/** A sentence of the software without a number, a typed word or anything that came from the server. */
export function bare(text: string, typed: string[] = []): boolean {
    const s = tidy(text), low = s.toLowerCase();
    if (/^[\p{P}\p{S}\s]*$/u.test(s)) return true;
    if (full || !(said.has(text) || said.has(s)) || /\p{N}/u.test(s) || typed.some((v) => low.includes(v))) return false;
    for (const h of heard) if (low.includes(h)) return false;
    return true;
}

type Box = { x: number; y: number; w: number; h: number };
function boxes(): Box[] {
    const out: Box[] = [], add = (r: DOMRect) => r.width > 0 && r.height > 0 && r.bottom > 0 && r.right > 0 && r.top < innerHeight && r.left < innerWidth && out.push({ x: r.left - 2, y: r.top - 1, w: r.width + 4, h: r.height + 2 });
    const typed = [...document.querySelectorAll<HTMLInputElement>('input, textarea')].map((i) => tidy(i.value ?? '').toLowerCase()).filter((v) => v.length > 1);
    document.querySelectorAll('input:not([type=checkbox]):not([type=radio]), textarea, select, img, canvas, video, iframe, embed, object, [data-chart]').forEach((e) => !e.closest('[data-cover]') && add(e.getBoundingClientRect()));
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT), range = document.createRange();
    for (let n = walk.nextNode(); n; n = walk.nextNode()) {
        const p = n.parentElement;
        if (!p || ['SCRIPT', 'STYLE', 'OPTION', 'NOSCRIPT'].includes(p.tagName) || p.closest('[data-cover]') || !!p.closest('.key') || bare(n.nodeValue ?? '', typed)) continue;
        range.selectNodeContents(n);
        [...range.getClientRects()].forEach(add);
    }
    return out;
}

/** Lays black boxes over the page, above every dialog, and keeps them right while the page changes. Returns how to take them away. */
export function cover(): () => void {
    const top = document.createElement('div');
    top.dataset.cover = '';
    top.setAttribute('popover', 'manual');
    top.setAttribute('aria-hidden', 'true');
    top.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;max-width:none;max-height:none;margin:0;padding:0;border:0;background:transparent;pointer-events:none;overflow:hidden';
    document.body.append(top);
    const draw = () => {
        top.replaceChildren(...boxes().map((b) => { const d = document.createElement('i'); d.style.cssText = `position:absolute;left:${b.x}px;top:${b.y}px;width:${b.w}px;height:${b.h}px;background:#111`; return d; }));
    };
    const lift = () => { top.hidePopover?.(); top.showPopover?.(); };
    lift();
    draw();
    // The watcher runs before the browser paints, so nothing new is seen uncovered.
    const eye = new MutationObserver((list) => { if (list.every((m) => top.contains(m.target))) return; if (list.some((m) => [...m.addedNodes].some((n) => n instanceof Element && (n.matches('dialog') || n.querySelector('dialog'))))) lift(); draw(); });
    eye.observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true });
    addEventListener('scroll', draw, true);
    addEventListener('resize', draw);
    addEventListener('input', draw, true);
    return () => { eye.disconnect(); removeEventListener('scroll', draw, true); removeEventListener('resize', draw); removeEventListener('input', draw, true); top.remove(); };
}

/** One picture of this tab, or null when the browser cannot. The person chooses in the browser's own window. */
export async function picture(): Promise<Blob | null> {
    if (!navigator.mediaDevices?.getDisplayMedia) return null;
    const stream = await navigator.mediaDevices.getDisplayMedia({ video: { displaySurface: 'browser' }, audio: false, preferCurrentTab: true, selfBrowserSurface: 'include' } as DisplayMediaStreamOptions);
    try {
        // Another window would not be covered.
        if ((stream.getVideoTracks()[0].getSettings() as { displaySurface?: string }).displaySurface !== 'browser') return null;
        const v = document.createElement('video');
        v.muted = true;
        v.srcObject = stream;
        await v.play();
        await new Promise((r) => setTimeout(r, 500));
        const c = document.createElement('canvas');
        [c.width, c.height] = [v.videoWidth, v.videoHeight];
        c.getContext('2d')!.drawImage(v, 0, 0);
        return await new Promise((r) => c.toBlob(r, 'image/png'));
    } finally {
        stream.getTracks().forEach((x) => x.stop());
    }
}
