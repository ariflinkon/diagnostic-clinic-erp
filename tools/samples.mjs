// The papers of the demonstration as PDF, for docs/samples. BILL, REPORTS, VISIT and STAY are numbers of a seeded database.
//   BILL=3083 REPORTS=3245,3246 VISIT=1470 STAY=248 LOOK_URL=http://127.0.0.1:8080 node tools/samples.mjs docs/samples
import { createRequire } from 'node:module';
import { mkdirSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT ?? 'playwright');
const dir = process.argv[2] ?? 'docs/samples', at = process.env.LOOK_URL ?? 'http://127.0.0.1:8080', { BILL, REPORTS, VISIT, STAY } = process.env;
mkdirSync(dir, { recursive: true });
const browser = await chromium.launch();
for (const [name, role, path] of [
    ['bill', 'reception', `bills/${BILL}/receipt`], ['label', 'reception', `bills/${BILL}/labels`], ['report', 'signer', `reports/print?ids=${REPORTS}`],
    ['prescription', 'doctor', `visits/${VISIT}/paper`], ['discharge', 'owner?kind=both', `ward/admissions/${STAY}/paper/discharge`], ['ward-bill', 'owner?kind=both', `ward/admissions/${STAY}/paper/bill`],
]) {
    const page = await (await browser.newContext()).newPage();
    await page.goto(`${at}/demo/${role}`);
    const answer = await page.request.get(`${at}/api/${path}`), body = await answer.body();
    if (!answer.ok() || body.subarray(0, 5).toString() !== '%PDF-') { console.log(`${name}: ${answer.status()}, no PDF`); process.exitCode = 1; continue; }
    writeFileSync(`${dir}/${name}.pdf`, body);
    console.log(`${name}.pdf ${Math.round(body.length / 1024)} KB`);
}
await browser.close();
