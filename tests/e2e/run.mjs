// The browser tests of section 14: 31 (forty bills without internet) and 33 (keyboard only, no side scroll, phones, contrast).
// node tests/e2e/run.mjs [part of a name]; E2E_URL is a running tool with the demonstration on a database that may be written to.
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT ?? 'playwright');
const at = process.env.E2E_URL ?? 'http://127.0.0.1:8090', only = process.argv[2] ?? '', wrong = [];
const browser = await chromium.launch();
const visitor = async (role, size = [1366, 768], more = {}) => {
    const c = await browser.newContext({ viewport: { width: size[0], height: size[1] }, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', ...more }), p = await c.newPage();
    process.env.E2E_LOG && p.on('response', async (r) => r.request().method() === 'POST' && r.status() !== 201 && console.log(r.status(), r.url(), (await r.text()).slice(0, 300)));
    p.on('pageerror', (e) => wrong.push(`${p.url()}: ${e.message}`));
    if (role) await p.goto(`${at}/demo/${role}`, { waitUntil: 'networkidle' });
    return p;
};
const go = async (p, path) => { await p.goto(at + path, { waitUntil: 'networkidle' }); await p.evaluate(() => document.fonts.ready); };
const get = (p, path) => p.evaluate(async (u) => (await fetch(u, { headers: { Accept: 'application/json' } })).json(), `${at}/api/${path}`);
const day = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(new Date());
const bills = async (p) => (await get(p, `bills?day=${day}`)).bills;
/** Writes a whole bill with the keys alone. */
const bill = async (p, phone, name) => {
    await p.keyboard.press('F2');
    await p.waitForTimeout(40);
    await p.keyboard.type(`${phone} cbc cre `);
    await p.waitForTimeout(260);
    await p.keyboard.press('Enter');
    await p.waitForFunction(() => document.activeElement?.hasAttribute('data-name'));
    await p.keyboard.type(name);
    await p.keyboard.press('Enter');
    await p.waitForFunction(() => document.activeElement?.hasAttribute('data-age'));
    await p.keyboard.type('34');
    await p.keyboard.press('Enter');
    await p.waitForFunction(() => document.activeElement?.tagName === 'SELECT');
    await p.keyboard.press('ArrowDown');
    await p.keyboard.press('F8');
    await p.keyboard.press('F9');
};
/** Phones of this run: from the block that nobody has. */
const block = '01000' + String(Date.now()).slice(-9, -5);

const tests = {
    'measure: a faint word and a wide page are found': async () => {
        const p = await visitor(null);
        await p.setContent('<p style="color:#999;background:#fff">faint</p><div style="width:3000px;height:1px"></div>');
        await look(p, 'x');
        assert.equal(wrong.length, 2);
        wrong.length = 0;
    },
    'keyboard: a whole bill without a mouse': async () => {
        const p = await visitor('reception');
        await go(p, '/desk/reception');
        await p.evaluate(() => addEventListener('pointerdown', () => (window.mouse = true), true));
        const before = (await bills(p)).length;
        await bill(p, block + '50', 'কীবোর্ড রোগী');
        await p.waitForFunction(async ([u, n]) => (await (await fetch(u, { headers: { Accept: 'application/json' } })).json()).bills.length === n, [`${at}/api/bills?day=${day}`, before + 1], { timeout: 15000 });
        assert.equal(await p.evaluate(() => window.mouse), undefined);
        await p.keyboard.press('F1');
        await p.locator('dialog[open]').waitFor();
        await p.keyboard.press('Escape');
        assert.equal(await p.locator('dialog[open]').count(), 0);
    },
    'offline: forty bills arrive once each, and nothing is approved meanwhile': async () => {
        const p = await visitor('reception');
        await go(p, '/desk/reception');
        await p.evaluate(() => navigator.serviceWorker?.ready);
        await go(p, '/desk/reception');
        const before = await bills(p);
        await p.context().setOffline(true);
        for (let i = 1; i <= 40; i++) {
            await bill(p, block + String(i).padStart(2, '0'), 'অফলাইন রোগী');
            await p.waitForFunction((n) => { const d = document.querySelector('header')?.textContent ?? ''; return d.includes([...String(n)].map((x) => '০১২৩৪৫৬৭৮৯'[x]).join('') + 'টি পাঠানো বাকি'); }, i, { timeout: 8000 });
        }
        await p.goto(`${at}/desk/reception`); // the browser is closed and opened again, still without internet
        await p.waitForFunction(() => document.querySelector('header')?.textContent.includes('৪০টি পাঠানো বাকি'), null, { timeout: 10000 });
        assert.equal(await p.evaluate(async (u) => fetch(u, { method: 'POST' }).then(() => 'went', () => 'stopped'), `${at}/api/reports/1/approve`), 'stopped');
        await p.context().setOffline(false);
        await p.waitForFunction(() => !document.querySelector('header')?.textContent.includes('পাঠানো বাকি'), null, { timeout: 90000 });
        const after = await bills(p), fresh = after.filter((b) => !before.some((x) => x.id === b.id));
        assert.equal(fresh.length, 40);
        assert.equal(new Set(after.map((b) => b.no)).size, after.length);
        const seq = fresh.map((b) => +b.no.split('-')[1]).sort((a, b) => a - b);
        assert.equal(seq.at(-1) - seq[0], 39, 'the series has a hole');
    },
    'offline: signing is refused and says why': async () => {
        const p = await visitor('signer');
        await go(p, '/desk/sign');
        await p.context().setOffline(true);
        await p.evaluate(() => dispatchEvent(new Event('offline')));
        await p.waitForTimeout(300);
        await p.keyboard.press('Enter');
        await p.waitForTimeout(500);
        assert.match(await p.locator('body').innerText(), /ইন্টারনেট/);
    },
    'desks: no side scroll and enough contrast, light and dark': async () => {
        for (const theme of ['light', 'dark']) for (const [role, list] of Object.entries(DESKS)) {
            const p = await visitor(role, [1366, 768], { colorScheme: theme });
            for (const path of list) { await go(p, path); await p.waitForTimeout(500); await look(p, `${path} ${theme}`); }
            await p.context().close();
        }
    },
    'phones: every page a patient or an owner opens is right at 360 pixels, light and dark': async () => {
        const o = await visitor('reception'), some = (await bills(o)).find((b) => b.tests > 0);
        const link = /https?:\/\/\S+\/r\/\S+/.exec((await get(o, `bills/${some.id}`)).share.receipt)[0].replace(/^https?:\/\/[^/]+/, '');
        const boss = await visitor('owner'), set = await get(boss, 'settings');
        const strip = (u) => u.replace(/^https?:\/\/[^/]+/, '');
        for (const theme of ['light', 'dark']) {
            const p = await visitor(null, [360, 640], { colorScheme: theme, isMobile: true, hasTouch: true });
            for (const path of [link, strip(set.serial_page), strip(set.branches[0].fees), '/v/not-a-code']) { await go(p, path); await look(p, `${path.split('/')[1]} ${theme}`); }
            const own = await visitor('owner?kind=both', [360, 640], { colorScheme: theme, isMobile: true, hasTouch: true });
            for (const path of ['/desk/owner', '/desk/owner#times', '/desk/samples', '/desk/ward']) { await go(own, path); await own.waitForTimeout(500); await look(own, `${path} 360 ${theme}`); }
        }
    },
};
const DESKS = {
    reception: ['/desk/reception', '/desk/delivery', '/desk/serials', '/learn'], technologist: ['/desk/samples', '/desk/lab', '/desk/lab#controls'], signer: ['/desk/sign', '/desk/quality'], radiologist: ['/desk/imaging'], doctor: ['/desk/doctor'],
    'owner?kind=both': ['/desk/owner', '/desk/owner#times', '/desk/owner#quality', '/desk/owner#income', '/desk/ward', '/desk/stock', '/desk/money', '/desk/law', '/settings', '/setup'],
};
/** Side scroll, and the contrast of every word against what is painted behind it. */
async function look(p, name) {
    const bad = await p.evaluate(() => {
        const c = document.createElement('canvas').getContext('2d', { willReadFrequently: true }), out = [];
        const rgba = (v) => { c.clearRect(0, 0, 1, 1); c.fillStyle = v; c.fillRect(0, 0, 1, 1); const [r, g, b, a] = c.getImageData(0, 0, 1, 1).data; return [r, g, b, a / 255]; };
        const over = (a, b) => [0, 1, 2].map((i) => a[i] * a[3] + b[i] * (1 - a[3])).concat(1);
        const light = (x) => { const [r, g, b] = x.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
        const side = document.documentElement.scrollWidth - innerWidth;
        side > 0 && out.push(`${side}px of side scroll`);
        const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let n = walk.nextNode(); n; n = walk.nextNode()) {
            const e = n.parentElement, text = n.nodeValue.trim();
            if (!text || !e.checkVisibility({ opacityProperty: true, visibilityProperty: true }) || e.closest('script, style, noscript, option, .sr-only, :disabled, [aria-disabled=true]')) continue;
            const s = getComputedStyle(e), layers = [];
            for (let x = e; x; x = x.parentElement) { const b = rgba(getComputedStyle(x).backgroundColor); layers.push(b); if (b[3] === 1) break; }
            const back = layers.reverse().reduce((a, b) => over(b, a), [255, 255, 255, 1]);
            const ink = over(rgba(e instanceof SVGElement ? s.fill : s.color), back), [a, b] = [light(ink.slice(0, 3)), light(back.slice(0, 3))].sort((x, y) => y - x), r = (a + 0.05) / (b + 0.05);
            r < 4.5 && out.push(`${r.toFixed(2)} for "${text.slice(0, 30)}"`);
        }
        return [...new Set(out)];
    });
    bad.forEach((b) => wrong.push(`${name}: ${b}`));
}

let failed = 0;
for (const [name, run] of Object.entries(tests).filter(([n]) => n.includes(only))) {
    wrong.length = 0;
    const start = Date.now();
    try { await run(); assert.equal(wrong.length, 0, wrong.slice(0, 30).join('\n')); console.log(`ok    ${name} (${((Date.now() - start) / 1000).toFixed(1)} s)`); } catch (e) { failed++; console.log(`WRONG ${name}\n${e.message}\n${(e.stack ?? "").split("\n").filter((l) => l.includes("run.mjs")).join("\n")}`); for (const [i, p] of browser.contexts().flatMap((c) => c.pages()).entries()) await p.screenshot({ path: `${process.env.E2E_SHOTS ?? '/tmp'}/e2e-${i}.png` }).catch(() => {}); }
    for (const c of browser.contexts()) await c.close();
}
await browser.close();
process.exit(failed ? 1 : 0);
