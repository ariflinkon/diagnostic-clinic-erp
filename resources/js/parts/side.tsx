import { type ReactNode, useState } from 'react';
import { t } from '../lib/base';
import { Icon } from './icon';

export type Entry = [key: string, name: string, icon: string, view: () => ReactNode];
/** The one place with a sidebar: settings and books, where somebody sits for long. The button that narrows it stays in the middle of its edge. */
export function Side({ groups, now, go, label }: { groups: [string, Entry[]][]; now?: string; go: (key: string) => void; label: string }) {
    const [small, setSmall] = useState(localStorage.getItem('side') === 'small'), side = (s: boolean) => { setSmall(s); localStorage.setItem('side', s ? 'small' : 'wide'); };
    const all = groups.flatMap(([, es]) => es), here = all.find((e) => e[0] === now) ?? all[0];
    return (
        <div className="flex h-full">
            <nav className={`relative shrink-0 border-r border-line bg-sheet ${small ? 'w-14' : 'w-60 max-md:w-14'}`} aria-label={label}>
                <div className="h-full overflow-y-auto py-2">{groups.map(([g, es]) => <div key={g} className="mb-3">{!small && g && <div className="px-4 py-1 text-s text-soft max-md:hidden">{g}</div>}{es.map((e) => <button key={e[0]} title={e[1]} aria-label={e[1]} aria-current={here?.[0] === e[0] ? 'page' : undefined} className={`flex min-h-10 w-full items-center gap-3 px-4 text-left ${here?.[0] === e[0] ? 'pick font-semibold' : 'hover:bg-ground'}`} onClick={() => go(e[0])}><Icon name={e[2]} size={22} />{!small && <span className="max-md:hidden">{e[1]}</span>}</button>)}</div>)}</div>
                <button className="absolute top-1/2 -right-3 z-10 grid h-12 w-6 -translate-y-1/2 place-items-center border border-field bg-sheet max-md:hidden" onClick={() => side(!small)} aria-label={small ? t('মেনু বড় করুন', 'Widen the menu') : t('মেনু ছোট করুন', 'Narrow the menu')}><Icon name={small ? 'caret-right' : 'caret-left'} plain size={14} /></button>
            </nav>
            <div className="min-w-0 flex-1 overflow-y-auto p-5 pl-7 max-md:p-3 max-md:pl-4">{here ? <div key={here[0]} className="max-w-6xl">{here[3]()}</div> : <p>{t('আপনার জন্য এখানে কিছু নেই।', 'There is nothing here for you.')}</p>}</div>
        </div>
    );
}
/** The part of a desk, kept in the address so that Back works. */
export function usePart(): [string, (k: string) => void] {
    const [k, set] = useState(location.hash.slice(1));
    return [k, (n) => { history.replaceState(history.state, '', '#' + n); set(n); }];
}
