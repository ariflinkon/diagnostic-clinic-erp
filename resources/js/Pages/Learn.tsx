import { router } from '@inertiajs/react';
import { useState } from 'react';
import { api } from '../lib/api';
import { digits, t, url, useMay, useWork } from '../lib/base';
import { GUIDES } from '../lib/guides';
import { Icon } from '../parts/icon';
import { Shell } from '../parts/shell';
import { useBusy } from '../parts/ui';

/** Trying it out without a patient: a practice bill or tube here, everything else in the demonstration. */
function Practice({ desk, demo }: { desk: string; demo: boolean }) {
    const { org } = useWork(), may = useMay(), [tube, set] = useState<{ barcode: string } | null>(null), [busy, run] = useBusy();
    const tubes = desk === 'samples' ? may('sample.take') : ['lab', 'sign'].includes(desk) && may('result.write'), to = desk === 'sign' ? 'lab' : desk;
    if (org.demo) return <p className="mt-6 border-t border-line pt-4">{t('এটি ডেমো প্রতিষ্ঠান। যা খুশি চাপুন, আসল কোথাও কিছু হবে না।', 'This is the demonstration. Press anything, nothing real happens.')}</p>;
    if (desk !== 'reception' && !tubes && !demo) return null;
    return (
        <section className="mt-6 border-t border-line pt-4 print:hidden"><h2 className="mb-2 text-m">{t('হাতে করে দেখুন', 'Try it')}</h2>
            {desk === 'reception' && <><p className="mb-3 max-w-prose">{t('অনুশীলনের বিলে টাকা, বার্তা বা হিসাব কিছুই হয় না। রসিদে বড় করে "অনুশীলন" লেখা থাকে।', 'A practice bill moves no money, message or figure, and its receipt says "practice".')}</p><button className="do" onClick={() => { sessionStorage.setItem('practice', '1'); router.visit(url('desk/reception')); }}><Icon name="receipt" />{t('অনুশীলনের বিল করুন', 'Make a practice bill')}</button></>}
            {tubes && (tube ? <><p className="mb-3 max-w-prose">{t('টিউব তৈরি। ডেস্কে গিয়ে এই নম্বর লিখে Enter চাপুন, যেন স্ক্যান করলেন: ', 'The tube is ready. At the desk type this number and press Enter, as if you scanned it: ')}<strong className="num text-l">{tube.barcode}</strong></p><button className="do" onClick={() => router.visit(url('desk/' + to))}>{t('ডেস্কে যান', 'Go to the desk')}</button></>
                : <><p className="mb-3 max-w-prose">{t('একটি বানানো টিউব নিন। ফল লেখা, যাচাই, সই পর্যন্ত আসলের মতোই চলবে, কিন্তু হিসাবে, মজুদে বা রোগীর লিংকে যাবে না, আর কাগজে "অনুশীলন" লেখা থাকবে।', 'Take an invented tube. It goes through results, verifying and signing like a real one, but into no figure, stock or link, and its paper says "practice".')}</p><button className="do" disabled={busy} onClick={() => run(async () => set(await api('practice', { desk: to })))}><Icon name="scan" />{t('অনুশীলনের টিউব নিন', 'Take a practice tube')}</button></>)}
            {demo && <p className="mt-4 max-w-prose">{t('সব ডেস্ক ঘুরে দেখতে চাইলে ', 'To walk through every desk, open ')}<a className="underline" href={url('demo/owner?kind=' + (org.kind === 'lab' ? 'diagnostic' : org.kind))}>{t('ডেমো প্রতিষ্ঠান খুলুন', 'the demonstration')}</a>{t('। তখন নিজের প্রতিষ্ঠান থেকে বের হয়ে যাবেন, পরে আবার ঢুকতে হবে।', '. You leave your own organisation and sign in again later.')}</p>}
        </section>
    );
}

/** One page for each desk, short enough to print and hang beside it. */
export default function Learn({ desk, demo }: { desk: string | null; demo: boolean }) {
    const { desks } = useWork(), key = desk && GUIDES[desk] ? desk : desks.find((d) => GUIDES[d.key])?.key, g = key ? GUIDES[key]() : null;
    return (
        <Shell title={t('নির্দেশনা', 'Guide')} desk={key}>
            <div className="mx-auto max-w-4xl p-6">
                {g ? <><h1 className="mb-1 text-xl">{g.title}</h1><p className="mb-5 max-w-prose">{g.why}</p><img src={url(`learn/${key}.webp`)} alt="" className="mb-6 w-full border border-line" onError={(e) => ((e.target as HTMLImageElement).style.display = 'none')} /><ol className="max-w-prose">{g.steps.map((s, i) => <li key={i} className="flex gap-4 border-b border-line py-3"><strong className="num w-6 text-l">{digits(i + 1)}</strong><span>{s}</span></li>)}</ol><h2 className="mt-6 mb-2 text-m">{t('আটকে গেলে', 'When something stops you')}</h2><ul className="max-w-prose">{g.stuck.map(([a, b]) => <li key={a} className="py-1"><strong>{a}</strong> {b}</li>)}</ul></> : <p>{t('আপনার ডেস্কের নির্দেশনা নেই।', 'There is no guide for your desk.')}</p>}
                {g && key && <Practice key={key} desk={key} demo={demo} />}
                <button className="can mt-6" onClick={() => router.visit(url(''))}>{t('কাজে ফিরুন', 'Back to work')}</button>
            </div>
        </Shell>
    );
}
