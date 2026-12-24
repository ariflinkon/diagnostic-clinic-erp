// docs/guide/DESKS.md from the guides inside the tool, so both always say the same: node tools/desks.mjs
import { writeFileSync, readFileSync } from 'node:fs';
import { stripTypeScriptTypes } from 'node:module';
const source = readFileSync('resources/js/lib/guides.ts', 'utf8').replace(/^import .*$/m, 'const t = (bn) => bn;');
const { GUIDES } = await import('data:text/javascript;base64,' + Buffer.from(stripTypeScriptTypes(source)).toString('base64'));
const bn = (n) => String(n).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[+d]);
let out = '# প্রতি ডেস্কের এক পাতার নির্দেশ\n\nএই লেখাগুলো সফটওয়্যারের "২ মিনিটে শিখুন" পাতা থেকে নেওয়া। ছবির সব রোগী বানানো।\n';
for (const [key, make] of Object.entries(GUIDES)) {
    const g = make();
    out += `\n## ${g.title}\n\n${g.why}\n\n![${g.title}](../../public/learn/${key}.webp)\n\n${g.steps.map((s, i) => `${bn(i + 1)}. ${s}`).join('  \n')}\n\n**আটকে গেলে**\n\n${g.stuck.map(([a, b]) => `- **${a}** ${b}`).join('\n')}\n`;
}
writeFileSync('docs/guide/DESKS.md', out);
