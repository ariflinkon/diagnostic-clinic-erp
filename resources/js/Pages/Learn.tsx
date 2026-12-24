import { router } from '@inertiajs/react';
import { digits, t, url, useWork } from '../lib/base';
import { GUIDES } from '../lib/guides';
import { Shell } from '../parts/shell';

/** One page for each desk, short enough to print and hang beside it. */
export default function Learn({ desk }: { desk: string | null }) {
    const { desks } = useWork(), key = desk && GUIDES[desk] ? desk : desks.find((d) => GUIDES[d.key])?.key, g = key ? GUIDES[key]() : null;
    return (
        <Shell title={t('নির্দেশনা', 'Guide')} desk={key}>
            <div className="mx-auto max-w-4xl p-6">
                {g ? <><h1 className="mb-1 text-xl">{g.title}</h1><p className="mb-5 max-w-prose">{g.why}</p><img src={url(`learn/${key}.png`)} alt="" className="mb-6 w-full border border-line" onError={(e) => ((e.target as HTMLImageElement).style.display = 'none')} /><ol className="max-w-prose">{g.steps.map((s, i) => <li key={i} className="flex gap-4 border-b border-line py-3"><strong className="num w-6 text-l">{digits(i + 1)}</strong><span>{s}</span></li>)}</ol><h2 className="mt-6 mb-2 text-m">{t('আটকে গেলে', 'When something stops you')}</h2><ul className="max-w-prose">{g.stuck.map(([a, b]) => <li key={a} className="py-1"><strong>{a}</strong> {b}</li>)}</ul></> : <p>{t('আপনার ডেস্কের নির্দেশনা নেই।', 'There is no guide for your desk.')}</p>}
                <button className="can mt-6" onClick={() => router.visit(url(''))}>{t('কাজে ফিরুন', 'Back to work')}</button>
            </div>
        </Shell>
    );
}
