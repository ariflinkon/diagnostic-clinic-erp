import { useState } from 'react';
import { api, useLoad } from '../lib/api';
import { digits, t, when } from '../lib/base';
import { Companies } from '../parts/special';
import { Things } from '../parts/things';
import { Field, Form, State, tell, useBusy } from '../parts/ui';
import type { Part } from '../Pages/Settings';
import { Consents, useAll } from './centre';

export const MORE = (): [string, Part[]][] => [
    [t('ডাক্তার ও ইমেজিং', 'Doctors and imaging'), [
        ['doctors', t('ডাক্তারের সময় ও ফি', 'Doctors, hours and fees'), 'stethoscope', ['staff', 'settings'], () => <><Things name="doctors" show={['member_id', 'speciality', 'fee_new', 'fee_old', 'centre_percent', 'online', 'active']} hint={t('আগে কর্মী তালিকায় ডাক্তারকে যোগ করুন। কেন্দ্রের ভাগ বাদ দিয়ে বাকিটা ডাক্তারের পাওনা হয়।', 'Add the doctor under Staff first. What the centre does not keep is owed to the doctor.')} /><SerialPage /></>],
        ['templates', t('রিপোর্টের template', 'Report templates'), 'note-pencil', ['imaging.write', 'settings'], () => <Things name="report_templates" hint={t('লেখা আপনার রেডিওলজিস্টের। মাপের জায়গায় {CBD} এর মতো নাম দিলে মাপ না বসা পর্যন্ত সই হবে না।', 'The words are those of your radiologist. A name such as {CBD} marks a measurement, and nothing is signed until it is filled.')} />, 'lab'],
        ['pacs', 'PACS', 'monitor', ['settings'], () => <Pacs />, 'lab'],
    ]],
    [t('ক্লিনিক', 'Clinic'), [
        ['beds', t('বেড ও কেবিন', 'Beds and cabins'), 'bed', ['settings'], () => <Things name="beds" show={['ward', 'label', 'kind', 'rate', 'active']} blank={{ kind: 'bed', col: 1, row: 1 }} hint={t('সারি ও কলামে ওয়ার্ডের আসল বিন্যাস বসান, ওয়ার্ডের পাতায় ঠিক সেভাবেই আঁকা হবে।', 'Row and column place the bed as it stands in the ward; the page draws it so.')} />, 'clinic'],
        ['packages', t('অপারেশনের প্যাকেজ', 'Packages'), 'package', ['settings'], () => <Things name="packages" show={['name', 'price', 'bed_days', 'active']} hint={t('কী নেই তা স্পষ্ট লিখুন। ভর্তির সময় স্বজনকে এই কাগজ ছেপে দেওয়া যায়।', 'Say clearly what is not included. It is printed for the relatives at admission.')} />, 'clinic'],
        ['consents', t('সম্মতিপত্রের লেখা', 'Words of the consents'), 'signature', ['settings'], () => <Consents />, 'clinic'],
    ]],
    [t('টাকা', 'Money'), [['company-bills', t('কোম্পানির মাসিক বিল', 'Bills of companies'), 'receipt', ['settings', 'pay'], () => <Companies />]]],
    [t('সাহায্য', 'Help'), [['support', t('সাপোর্টের অনুমতি', 'Support access'), 'lifebuoy', ['settings'], () => <Support />]]],
];
type Help = { until: string | null; phone: string | null; past: { at: string; until: string; by: string; looked: number }[] };
function Support() {
    const got = useLoad<Help>('support'), [busy, run] = useBusy(), d = got.data, set = (on: boolean) => run(async () => got.set(await api('support', { on })));
    if (!d) return <State of={got} empty="" />;
    return <><h2 className="mb-3">{t('সাপোর্টের অনুমতি', 'Support access')}</h2><div className="grid max-w-2xl gap-4 bg-sheet p-5">
        <p>{t('অনুমতি দিলে সাপোর্টের লোক ২৪ ঘণ্টা আপনার সেটআপ আর কাজ কোথায় আটকে আছে তা দেখতে পারবেন। কিছু বদলাতে পারবেন না। রোগীর নাম, ফোন, ফল বা রিপোর্ট তাঁদের দেখানো হয় না।', 'Support can look for 24 hours at how you are set up and where work is stuck. They cannot change anything, and never see a name, a phone, a result or a report of a patient.')}</p>
        {d.until ? <p className="text-l font-semibold">{t('অনুমতি চালু, শেষ হবে ', 'Allowed until ')}<span className="num">{when(d.until)}</span></p> : <p className="text-soft">{t('এখন কেউ দেখতে পারে না।', 'Nobody can look now.')}</p>}
        <button className={`${d.until ? 'can' : 'do'} justify-self-start`} disabled={busy} onClick={() => set(!d.until)}>{d.until ? t('এখনই বন্ধ করুন', 'Stop it now') : t('২৪ ঘণ্টার অনুমতি দিন', 'Allow for 24 hours')}</button>
        {d.phone && <p className="border-t border-line pt-3">{t('ফোন: ', 'Phone: ')}<a className="num font-semibold underline" href={`tel:${d.phone}`}>{digits(d.phone)}</a></p>}</div>
        {d.past.length > 0 && <table className="grid-table mt-6 max-w-2xl bg-sheet"><thead><tr><th>{t('কবে', 'When')}</th><th>{t('পর্যন্ত', 'Until')}</th><th>{t('কে দিয়েছেন', 'Allowed by')}</th><th>{t('কতবার দেখা হয়েছে', 'Times opened')}</th></tr></thead><tbody>{d.past.map((p) => <tr key={p.at}><td className="num">{when(p.at)}</td><td className="num">{when(p.until)}</td><td>{p.by}</td><td className="num">{digits(p.looked)}</td></tr>)}</tbody></table>}</>;
}
function SerialPage() {
    const all = useAll(), link = (all.data as any)?.serial_page as string | undefined;
    return link ? <div className="mt-6 bg-sheet p-5"><h3 className="mb-1 text-m">{t('রোগীর সিরিয়াল নেওয়ার পাতা', 'Page where patients take a serial')}</h3><p className="mb-2 text-soft">{t('যে ডাক্তারের "অনলাইনে সিরিয়াল" চালু, শুধু তাঁকেই দেখা যাবে। লিংকটি ফেসবুক পাতায় বা দরজায় QR করে দিতে পারেন।', 'Only doctors with online serials are shown. Put the link on your Facebook page or by the door.')}</p><div className="flex gap-2"><input readOnly className="in num" aria-label={t('লিংক', 'Link')} value={link} onFocus={(e) => e.target.select()} /><button className="can" onClick={() => navigator.clipboard.writeText(link).then(() => tell(t('কপি হয়েছে', 'Copied')))}>{t('কপি', 'Copy')}</button></div></div> : null;
}
function Pacs() {
    const all = useAll(), [v, set] = useState<string | null>(null), [busy, run] = useBusy();
    if (!all.data) return <State of={all} empty="" />;
    return <><h2 className="mb-3">PACS</h2><Form className="grid max-w-2xl gap-3 bg-sheet p-5" go={() => run(async () => { all.set(await api('settings', { settings: { pacs: v || null } })); set(null); tell(t('রাখা হয়েছে', 'Saved')); })}><p className="text-soft">{t('ছবি এখানে জমা হয় না। আপনার PACS থাকলে তার দেখার ঠিকানা দিন, রিপোর্টের পাশে "ছবি দেখুন" আসবে। {id} এর জায়গায় পরীক্ষার নম্বর বসবে।', 'Pictures are not stored here. Give the viewer address of your PACS and the report gets a button to it. {id} becomes the number of the study.')}</p><Field label={t('ঠিকানা', 'Address')}>{(i) => <input id={i} className="in num" placeholder="https://pacs.example/viewer?study={id}" value={v ?? all.data!.settings.pacs ?? ''} onChange={(e) => set(e.target.value)} />}</Field><button className="do justify-self-start" disabled={busy || v === null}>{t('রাখুন', 'Save')}</button></Form></>;
}
