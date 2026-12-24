import { useState } from 'react';
import { api } from '../lib/api';
import { t } from '../lib/base';
import { Companies } from '../parts/special';
import { Things } from '../parts/things';
import { Field, Form, State, tell, useBusy } from '../parts/ui';
import type { Part } from '../Pages/Settings';
import { useAll } from './centre';

export const MORE = (): [string, Part[]][] => [
    [t('ডাক্তার ও ইমেজিং', 'Doctors and imaging'), [
        ['doctors', t('ডাক্তারের সময় ও ফি', 'Doctors, hours and fees'), 'stethoscope', ['staff', 'settings'], () => <><Things name="doctors" show={['member_id', 'speciality', 'fee_new', 'fee_old', 'centre_percent', 'online', 'active']} hint={t('আগে কর্মী তালিকায় ডাক্তারকে যোগ করুন। কেন্দ্রের ভাগ বাদ দিয়ে বাকিটা ডাক্তারের পাওনা হয়।', 'Add the doctor under Staff first. What the centre does not keep is owed to the doctor.')} /><SerialPage /></>],
        ['templates', t('রিপোর্টের template', 'Report templates'), 'note-pencil', ['imaging.write', 'settings'], () => <Things name="report_templates" hint={t('লেখা আপনার রেডিওলজিস্টের। মাপের জায়গায় {CBD} এর মতো নাম দিলে মাপ না বসা পর্যন্ত সই হবে না।', 'The words are those of your radiologist. A name such as {CBD} marks a measurement, and nothing is signed until it is filled.')} />, 'lab'],
        ['pacs', 'PACS', 'monitor', ['settings'], () => <Pacs />, 'lab'],
    ]],
    [t('টাকা', 'Money'), [['company-bills', t('কোম্পানির মাসিক বিল', 'Bills of companies'), 'receipt', ['settings', 'pay'], () => <Companies />]]],
];
function SerialPage() {
    const all = useAll(), link = (all.data as any)?.serial_page as string | undefined;
    return link ? <div className="mt-6 bg-sheet p-5"><h3 className="mb-1 text-m">{t('রোগীর সিরিয়াল নেওয়ার পাতা', 'Page where patients take a serial')}</h3><p className="mb-2 text-soft">{t('যে ডাক্তারের "অনলাইনে সিরিয়াল" চালু, শুধু তাঁকেই দেখা যাবে। লিংকটি ফেসবুক পাতায় বা দরজায় QR করে দিতে পারেন।', 'Only doctors with online serials are shown. Put the link on your Facebook page or by the door.')}</p><div className="flex gap-2"><input readOnly className="in num" aria-label={t('লিংক', 'Link')} value={link} onFocus={(e) => e.target.select()} /><button className="can" onClick={() => navigator.clipboard.writeText(link).then(() => tell(t('কপি হয়েছে', 'Copied')))}>{t('কপি', 'Copy')}</button></div></div> : null;
}
function Pacs() {
    const all = useAll(), [v, set] = useState<string | null>(null), [busy, run] = useBusy();
    if (!all.data) return <State of={all} empty="" />;
    return <><h2 className="mb-3">PACS</h2><Form className="grid max-w-2xl gap-3 bg-sheet p-5" go={() => run(async () => { all.set(await api('settings', { settings: { pacs: v || null } })); set(null); tell(t('রাখা হয়েছে', 'Saved')); })}><p className="text-soft">{t('ছবি এখানে জমা হয় না। আপনার PACS থাকলে তার দেখার ঠিকানা দিন, রিপোর্টের পাশে "ছবি দেখুন" আসবে। {id} এর জায়গায় পরীক্ষার নম্বর বসবে।', 'Pictures are not stored here. Give the viewer address of your PACS and the report gets a button to it. {id} becomes the number of the study.')}</p><Field label={t('ঠিকানা', 'Address')}>{(i) => <input id={i} className="in num" placeholder="https://pacs.example/viewer?study={id}" value={v ?? all.data!.settings.pacs ?? ''} onChange={(e) => set(e.target.value)} />}</Field><button className="do justify-self-start" disabled={busy || v === null}>{t('রাখুন', 'Save')}</button></Form></>;
}
