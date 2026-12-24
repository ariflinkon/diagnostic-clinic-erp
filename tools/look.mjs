// Pictures of every desk with the demonstration data. node tools/look.mjs <folder> [part of a name] ; LOOK_URL is the running tool.
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT ?? 'playwright');
const [dir = '/tmp/look', only = ''] = process.argv.slice(2), at = process.env.LOOK_URL ?? 'http://127.0.0.1:8080', scale = +(process.env.LOOK_SCALE ?? 1);
export const PAGES = [
    ['reception', 'reception', '/desk/reception', async (p) => { await p.fill('#line', '01712345678 cbc cre lip'); await p.waitForTimeout(900); }], ['samples', 'technologist', '/desk/samples'], ['lab', 'technologist', '/desk/lab'], ['sign', 'signer', '/desk/sign'], ['quality', 'signer', '/desk/quality'], ['delivery', 'reception', '/desk/delivery'],
    ['imaging', 'radiologist', '/desk/imaging'], ['serials', 'reception', '/desk/serials'],
    ['doctor', 'doctor', '/desk/doctor', async (p) => { await p.locator('nav button.row').first().click(); await p.waitForTimeout(700); }],
    ['owner', 'owner?kind=both', '/desk/owner'], ['owner-times', 'owner', '/desk/owner#times', async (p) => { await p.waitForTimeout(900); }], ['owner-quality', 'owner', '/desk/owner#quality', async (p) => { await p.waitForTimeout(900); }], ['owner-income', 'owner?kind=both', '/desk/owner#income', async (p) => { await p.waitForTimeout(900); }],
    ['ward', 'owner?kind=both', '/desk/ward'], ['ward-care', 'nurse?kind=both', '/desk/ward', async (p) => { await p.locator('button.bed-busy').first().click(); await p.waitForTimeout(700); }],
    ['ward-bill', 'reception?kind=both', '/desk/ward', async (p) => { await p.locator('button.bed-busy').nth(1).click(); await p.waitForTimeout(700); }],
    ['stock', 'owner', '/desk/stock'], ['stock-match', 'owner', '/desk/stock#match'], ['money', 'owner', '/desk/money'], ['money-tests', 'owner', '/desk/money#tests'], ['money-staff', 'owner', '/desk/money#staff'], ['money-profit', 'owner', '/desk/money#profit'], ['money-sources', 'owner', '/desk/money#sources'], ['money-sheet', 'owner', '/desk/money#sheet'], ['money-odd', 'owner', '/desk/money#odd'], ['law', 'owner', '/desk/law'], ['law-views', 'owner', '/desk/law#views'], ['law-found', 'owner', '/desk/law#found'],
    ['settings', 'owner', '/settings'], ['learn', 'reception', '/learn'], ['setup', 'owner', '/setup'],
];
mkdirSync(dir, { recursive: true });
const browser = await chromium.launch(), bad = [];
for (const [w, h, theme] of (process.env.LOOK_SIZES ?? '1366x768-light,1366x768-dark').split(',').map((s) => s.split(/[x-]/)).map(([a, b, c]) => [+a, +b, c])) {
    for (const [name, role, path, act] of PAGES.filter((p) => p[0].includes(only))) {
        const c = await browser.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: scale, colorScheme: theme, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', serviceWorkers: 'block' }), p = await c.newPage();
        p.on('console', (m) => m.type() === 'error' && bad.push(`${name}: ${m.text()}`));
        p.on('pageerror', (e) => bad.push(`${name}: ${e.message}`));
        p.on('response', (r) => r.status() >= 500 && bad.push(`${name}: ${r.status()} ${r.url()}`));
        await p.goto(`${at}/demo/${role}`, { waitUntil: 'networkidle' });
        await p.goto(at + path, { waitUntil: 'networkidle' });
        await p.evaluate(() => document.fonts.ready);
        act && (await act(p));
        const side = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        side > 0 && bad.push(`${name} ${w}: ${side}px of side scroll`);
        await p.screenshot({ path: `${dir}/${name}-${w}-${theme}.png` });
        await c.close();
    }
}
await browser.close();
console.log([...new Set(bad)].join('\n') || 'nothing wrong');
