// The pictures of the product page, from the demonstration centre. node tools/shop.mjs <folder>; needs pdftoppm. LOOK_URL is the running tool.
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { mkdirSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT ?? 'playwright');
const dir = process.argv[2] ?? '/tmp/shop', at = process.env.LOOK_URL ?? 'http://127.0.0.1:8080';
mkdirSync(dir, { recursive: true });
const browser = await chromium.launch();
const open = async (role, path) => {
    const c = await browser.newContext({ viewport: { width: 1200, height: 675 }, deviceScaleFactor: 1.5, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', serviceWorkers: 'block' }), p = await c.newPage();
    await p.goto(`${at}/demo/${role}`, { waitUntil: 'networkidle' });
    await p.goto(at + path, { waitUntil: 'networkidle' });
    await p.evaluate(() => document.fonts.ready);
    return p;
};
const shot = (p, name) => p.screenshot({ path: `${dir}/${name}.jpg`, type: 'jpeg', quality: 86 });

let p = await open('reception', '/desk/reception');
await p.locator('input[role=combobox]').first().pressSequentially('01000099123 cbc cre lip esr ', { delay: 25 });
await p.locator('[data-name]').fill('রোকসানা পারভীন');
await p.getByPlaceholder('34, 5m, 12d').fill('34');
await p.locator('select').first().selectOption('female');
await p.waitForTimeout(900);
await shot(p, 'bill');

// The tubes that are on their way stand in the rack first; SHOP_TUBES holds their numbers.
p = await open('technologist', '/desk/samples');
for (const tube of (process.env.SHOP_TUBES ?? '').split(',').filter(Boolean)) {
    await p.locator('main input').first().fill(tube);
    await p.keyboard.press('Enter');
    await p.waitForTimeout(700);
    await p.keyboard.press('Enter');
    await p.waitForTimeout(700);
}
p = await open('technologist', '/desk/lab');
await p.waitForTimeout(500);
if (process.env.SHOP_TUBES) {
    await p.locator(`button[aria-label*="${process.env.SHOP_TUBE_OF ?? ''}"]`).first().click();
    await p.waitForTimeout(800);
    for (const v of ['10.4', '8.2', '4.1', '33', '13.1', '236']) { await p.keyboard.type(v); await p.keyboard.press('Enter'); }
    await p.waitForTimeout(400);
}
await shot(p, 'rack');

p = await open('owner', '/desk/money#tests');
await shot(p, 'profit');

p = await open('reception', '/desk/delivery');
await p.locator('main input').first().focus();
await p.keyboard.type(process.env.SHOP_BILL ?? 'A-000068');
await p.keyboard.press('Enter');
await p.waitForTimeout(1200);
await shot(p, 'path');

if (process.env.SHOP_REPORT) {
    const pdf = await (await p.request.get(at + process.env.SHOP_REPORT)).body();
    writeFileSync('/tmp/shop-report.pdf', pdf);
    execFileSync('pdftoppm', ['-r', '150', '-f', '1', '-l', '1', '-singlefile', '-jpeg', '-jpegopt', 'quality=86', '/tmp/shop-report.pdf', `${dir}/report`]);
}
await browser.close();
