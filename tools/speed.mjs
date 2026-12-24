// How long every page and list takes with a big database (tools/load.php). SPEED_URL is a running tool on it, SPEED_DAY another day than today, SPEED_DAYS the length of the reports (365).
// node tools/speed.mjs [part of an address]   Each is asked five times; the middle and the slowest are shown. Red: a search over 300 ms, anything else over a second.
const at = process.env.SPEED_URL ?? 'http://127.0.0.1:8095', only = process.argv[2] ?? '';
const enter = async (role) => {
    let url = `${at}/demo/${role}?kind=diagnostic`;
    const jar = new Map();
    for (let i = 0; i < 6; i++) {
        const r = await fetch(url, { redirect: 'manual', headers: { cookie: [...jar].map(([k, v]) => `${k}=${v}`).join('; ') } });
        for (const c of r.headers.getSetCookie()) { const [k, ...v] = c.split(';')[0].split('='); jar.set(k, v.join('=')); }
        if (r.status < 300 || r.status > 399) break;
        url = new URL(r.headers.get('location'), url).href;
    }
    return [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
};
const cookies = { owner: await enter('owner'), technologist: await enter('technologist'), signer: await enter('signer') }, json = { cookie: cookies.owner, accept: 'application/json' };
const span = +(process.env.SPEED_DAYS ?? 365);
const LAB = /^api\/(stored|rack|outside|criticals|machine)/, who = (path) => cookies[LAB.test(path) ? 'technologist' : /^api\/sign/.test(path) ? 'signer' : 'owner'];
const get = async (path) => { const r = await fetch(`${at}/${path}`, { headers: { ...json, cookie: who(path) } }); return { status: r.status, body: await r.json().catch(() => null) }; };
const day = process.env.SPEED_DAY ?? new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(new Date()), month = day.slice(0, 7), from = new Date(Date.parse(day) - span * 864e5).toISOString().slice(0, 10);
const bills = (await get(`api/bills?day=${day}`)).body.bills, bill = bills[0], people = (await get('api/patients?q=%E0%A6%B0%E0%A6%B9%E0%A6%BF%E0%A6%AE')).body, sign = (await get('api/sign')).body, waits = Array.isArray(sign) ? sign : Object.values(sign ?? {}).find(Array.isArray) ?? [];
const phone = process.env.SPEED_PHONE ?? '01000', one = Array.isArray(people) ? people[0] : people?.patients?.[0];
const list = [
    ...['রহিম', 'রহি', 'আক্তার', 'মোঃ', 'begum', phone, one?.code ?? 'P1', one?.name ?? 'করিম'].map((q) => `api/patients?q=${encodeURIComponent(q)}`), ...[bill.no, 'রহিম', phone].map((q) => `api/find?q=${encodeURIComponent(q)}`),
    'desk/reception', `api/bills?day=${day}`, `api/bills/${bill.id}`, 'api/catalogue', 'api/shift', 'api/queue', 'api/asks', `api/serials?day=${day}`, 'api/homes', 'api/stored', 'api/samples', 'api/rack', 'api/outside', 'api/criticals', 'api/machine-results', 'api/machines', 'api/sign',
    ...waits.slice(0, 1).map((r) => `api/sign/${r.id ?? r.order}`), 'api/ready', 'api/to-tell', `api/delivery/${bill.id}`, 'api/imaging', 'api/stock', 'api/stock/purchases', `api/stock/waste?month=${month}`, 'api/stock/contracts',
    `api/money/today?day=${day}`, 'api/money/here', `api/money/tests?from=${from}&to=${day}`, `api/money/sources?from=${from}&to=${day}`, `api/money/partners?from=${from}&to=${day}`, `api/money/odd?from=${from}&to=${day}`, `api/money/books?from=${from}&to=${day}`, `api/money/entries?account=1000&from=${month}-01&to=${day}`, `api/money/expenses?from=${month}-01&to=${day}`, `api/money/staff?month=${month}`,
    'api/companies', `api/overview/today`, 'api/overview/words', `api/overview/times?from=${from}&to=${day}`, `api/overview/quality?from=${from}&to=${day}`, `api/overview/income?by=test&from=${from}&to=${day}`, 'api/law', 'api/law/views?known=0', `api/law/found?day=${day}`, `api/law/fees?month=${month}`, 'api/law/wishes', 'api/people', 'api/prices?list=general', 'api/settings', 'api/support',
];
let slow = 0;
for (const path of list.filter((p) => p.includes(only))) {
    const times = [];
    let status = 0, size = 0;
    for (let i = 0; i < 5; i++) { const t = performance.now(), r = await fetch(`${at}/${path}`, { headers: { ...(path.startsWith('api') ? json : {}), cookie: who(path) } }); size = (await r.arrayBuffer()).byteLength; status = r.status; times.push(performance.now() - t); if (times[0] > 8000) break; }
    times.sort((a, b) => a - b);
    const most = /^api\/(patients|find)/.test(path) ? 300 : 1000, bad = times.at(-1) > most || status >= 400;
    slow += bad ? 1 : 0;
    console.log(`${bad ? 'SLOW' : 'ok  '} ${times[times.length >> 1].toFixed(0).padStart(6)} ${times.at(-1).toFixed(0).padStart(6)} ms ${String(status)} ${(size / 1024).toFixed(0).padStart(5)} KB  ${decodeURIComponent(path)}`);
}
process.exit(slow ? 1 : 0);
