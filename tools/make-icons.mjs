// Copies the Phosphor icons (MIT) that the screens use into one small file. node tools/make-icons.mjs
import { readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
const names = new Set(['magnifying-glass', 'notebook', 'lifebuoy', 'x', 'check', 'caret-left', 'caret-right', 'caret-down', 'plus', 'printer', 'lock-simple', 'gear-six', 'question', 'sun', 'moon', 'warning', 'phone', 'user', 'users', 'wifi-slash', 'cloud-arrow-up', 'receipt', 'clock', 'arrow-counter-clockwise', 'file-pdf', 'whatsapp-logo', 'link-simple', 'signature', 'scan', 'money', 'chart-line', 'wallet', 'stethoscope', 'prescription', 'package', 'book-open', 'shield-check', 'download-simple', 'upload-simple', 'sign-out', 'trash', 'pencil-simple', 'eye', 'house', 'list', 'calendar-blank', 'truck', 'buildings', 'handshake', 'certificate', 'translate', 'hand-coins', 'monitor', 'megaphone', 'note-pencil', 'arrows-left-right', 'identification-card', 'dots-three']);
const walk = (d) => readdirSync(d).flatMap((f) => (statSync(`${d}/${f}`).isDirectory() ? walk(`${d}/${f}`) : /\.tsx?$/.test(f) ? [`${d}/${f}`] : []));
const have = new Set(readdirSync('node_modules/@phosphor-icons/core/assets/regular').map((f) => f.replace('.svg', '')));
for (const f of walk('resources/js')) for (const m of readFileSync(f, 'utf8').matchAll(/(?:icon|name)[=:]\s*\{?['"]([a-z-]+)['"]/g)) have.has(m[1]) && names.add(m[1]);
const out = {};
for (const n of [...names].sort()) {
    if (!have.has(n)) throw new Error('Phosphor has no ' + n);
    out[n] = ['regular', 'duotone'].map((w) => readFileSync(`node_modules/@phosphor-icons/core/assets/${w}/${n}${w === 'regular' ? '' : '-' + w}.svg`, 'utf8').replace(/^.*?<svg[^>]*>|<\/svg>\s*$/gs, ''));
}
writeFileSync('resources/js/icons/phosphor.json', JSON.stringify(out));
console.log(Object.keys(out).length, 'icons');
