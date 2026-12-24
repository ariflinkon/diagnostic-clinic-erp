// Pictures of what a patient and an owner see on a phone of 360 x 640: the report behind its link, the serial page, the prices, the owner's day.
// LOOK_CODE is the receipt code and LOOK_BILL the number of a bill of the demonstration whose reports are out. node tools/look-phone.mjs <folder>
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT ?? 'playwright');
const dir = process.argv[2] ?? '/tmp/look', at = process.env.LOOK_URL ?? 'http://127.0.0.1:8080', { LOOK_CODE: code, LOOK_BILL: id } = process.env;
mkdirSync(dir, { recursive: true });
const browser = await chromium.launch(), inside = (u) => u.replace(/^https?:\/\/[^/]+/, '');
const as = async (role, theme) => { const c = await browser.newContext({ viewport: { width: 360, height: 640 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, colorScheme: theme, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', serviceWorkers: 'block' }), p = await c.newPage(); role && (await p.goto(`${at}/demo/${role}`, { waitUntil: 'networkidle' })); return p; };
const front = await as('reception', 'light'), bill = await (await front.request.get(`${at}/api/bills/${id}`, { headers: { accept: 'application/json' } })).json();
const boss = await as('owner', 'light'), set = await (await boss.request.get(`${at}/api/settings`, { headers: { accept: 'application/json' } })).json();
for (const theme of ['light', 'dark']) {
    const shot = async (p, name) => { await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400); await p.screenshot({ path: `${dir}/phone-${name}-360x640-${theme}.png` }); };
    const p = await as(null, theme);
    await p.goto(at + inside(/https?:\/\/\S+\/r\/\S+/.exec(bill.share.receipt)[0])); await shot(p, 'link');
    await p.fill('[name=last4]', bill.patient.phone.slice(-4)); await p.fill('[name=code]', code); await p.click('button'); await p.waitForLoadState('networkidle'); await shot(p, 'report');
    await p.goto(at + inside(set.serial_page)); await shot(p, 'serial');
    await p.goto(at + inside(set.branches[0].fees)); await shot(p, 'fees');
    const own = await as('owner?kind=both', theme);
    await own.goto(`${at}/desk/owner`, { waitUntil: 'networkidle' }); await shot(own, 'owner');
}
await browser.close();
