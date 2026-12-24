import { router } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';
import { t, url, useMay, useShared } from '../lib/base';
import { Shell } from '../parts/shell';
import { Icon } from '../parts/icon';
import { Things } from '../parts/things';
import { About, Counters, Papers, RulesOfWork, Screens, Tubes } from '../settings/centre';
import { People } from '../settings/people';
import { Imports, Prices } from '../settings/prices';
import { Tests } from '../settings/tests';
import { MORE } from '../settings/more';

export type Part = [key: string, name: string, icon: string, rights: string[], view: () => ReactNode, needs?: 'lab' | 'clinic'];
export function Settings({ part }: { part: string | null }) {
    const may = useMay(), { work } = useShared(), [small, setSmall] = useState(localStorage.getItem('side') === 'small');
    const lab = ['diagnostic', 'lab', 'both'].includes(work.org.kind), clinic = ['clinic', 'both'].includes(work.org.kind);
    const groups: [string, Part[]][] = [
        [t('প্রতিষ্ঠান', 'Centre'), [['about', t('নাম ও লোগো', 'Name and logo'), 'buildings', ['settings'], () => <About />], ['branches', t('শাখা', 'Branches'), 'house', ['settings'], () => <Things name="branches" hint={t('প্রতিটি শাখার লাইসেন্সে লেখা ঠিকানা দিতে হবে।', 'Each branch needs the address on its licence.')} />], ['counters', t('কাউন্টার', 'Counters'), 'monitor', ['settings'], () => <Counters />], ['people', t('কর্মী', 'Staff'), 'users', ['staff'], () => <People />], ['work', t('কাজের নিয়ম', 'Rules of work'), 'shield-check', ['settings', 'qc.manage'], () => <RulesOfWork />], ['screens', t('টিভি ও দামের পাতা', 'Television and prices'), 'megaphone', ['settings'], () => <Screens />]]],
        [t('টেস্ট ও দাম', 'Tests and prices'), [['tests', t('টেস্ট ও মাত্রা', 'Tests and ranges'), 'tube', ['settings', 'range.propose', 'range.approve'], () => <Tests />, 'lab'], ['panels', t('প্যানেল', 'Panels'), 'package', ['settings'], () => <Things name="panels" hint={t('একই টেস্ট দুবার পড়লে একবারই ধরা হবে।', 'A test counted twice is charged once.')} />, 'lab'], ['prices', t('দাম', 'Prices'), 'money', ['settings'], () => <Prices />], ['corporates', t('কর্পোরেট', 'Companies'), 'handshake', ['settings'], () => <Things name="corporates" />], ['company-people', t('কর্পোরেটের কর্মী', 'People of companies'), 'identification-card', ['settings'], () => <Things name="corporate_people" />], ['cards', t('সদস্য কার্ড ও তহবিল', 'Member cards'), 'certificate', ['staff'], () => <Things name="cards" show={['code', 'kind', 'name', 'percent', 'until']} />], ['referrers', t('কে পাঠান', 'Who sends patients'), 'stethoscope', ['settings'], () => <Things name="referrers" />], ['import', t('Excel থেকে আনা', 'From Excel'), 'upload-simple', ['settings'], () => <Imports />]]],
        [t('ল্যাব', 'Laboratory'), [['paper', t('প্যাড ও ছাপা', 'Pad and printing'), 'printer', ['settings'], () => <Papers />], ['machines', t('যন্ত্র', 'Machines'), 'analyser', ['machine.manage', 'qc.manage'], () => <Things name="machines" hint={t('যন্ত্রের পাঠানো কোড আমাদের কোন ঘরে বসবে তা এখানে লিখুন, যেমন WBC = WBC।', 'Which code of the machine goes in which field of ours.')} />, 'lab'], ['controls', t('কন্ট্রোল', 'Controls'), 'chart-line', ['qc.manage'], () => <Things name="controls" hint={t('Mean ও SD কন্ট্রোলের কাগজ বা নিজের হিসাব থেকে বসান।', 'Take mean and SD from the leaflet or your own runs.')} />, 'lab'], ['tubes', t('টিউবের রং', 'Colours of tubes'), 'rack', ['settings'], () => <Tubes />, 'lab'], ['outside', t('বাইরের ল্যাব', 'Outside laboratories'), 'truck', ['settings'], () => <Things name="outside_labs" />, 'lab']]],
        ...MORE(),
    ];
    const seen = groups.map(([g, ps]) => [g, ps.filter((p) => p[3].some((r) => may(r)) && (!p[5] || (p[5] === 'lab' ? lab : clinic)))] as [string, Part[]]).filter(([, ps]) => ps.length), now = seen.flatMap(([, ps]) => ps).find((p) => p[0] === part) ?? seen[0]?.[1][0];
    const side = (s: boolean) => { setSmall(s); localStorage.setItem('side', s ? 'small' : 'wide'); };
    return (
        <Shell desk="settings" title={t('সেটিংস', 'Settings')}>
            <div className="flex h-full">
                <nav className={`relative shrink-0 border-r border-line bg-sheet ${small ? 'w-14' : 'w-60 max-md:w-14'}`} aria-label={t('সেটিংস', 'Settings')}>
                    <div className="h-full overflow-y-auto py-2">{seen.map(([g, ps]) => <div key={g} className="mb-3">{!small && <div className="px-4 py-1 text-s text-soft max-md:hidden">{g}</div>}{ps.map((p) => <button key={p[0]} title={p[1]} aria-current={now?.[0] === p[0] ? 'page' : undefined} className={`flex min-h-10 w-full items-center gap-3 px-4 text-left ${now?.[0] === p[0] ? 'pick font-semibold' : 'hover:bg-ground'}`} onClick={() => router.visit(url('settings/' + p[0]), { preserveScroll: true })}><Icon name={p[2]} size={22} />{!small && <span className="max-md:hidden">{p[1]}</span>}</button>)}</div>)}</div>
                    <button className="absolute top-1/2 -right-3 z-10 grid h-12 w-6 -translate-y-1/2 place-items-center border border-field bg-sheet max-md:hidden" onClick={() => side(!small)} aria-label={small ? t('মেনু বড় করুন', 'Widen the menu') : t('মেনু ছোট করুন', 'Narrow the menu')}><Icon name={small ? 'caret-right' : 'caret-left'} plain size={14} /></button>
                </nav>
                <div className="min-w-0 flex-1 overflow-y-auto p-5 pl-7">{now ? <div key={now[0]} className="max-w-6xl">{now[4]()}</div> : <p>{t('আপনার জন্য এখানে কোনো সেটিংস নেই।', 'There is nothing here for you to set.')}</p>}</div>
            </div>
        </Shell>
    );
}
export default Settings;
