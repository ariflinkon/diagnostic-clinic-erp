import { Suspense } from 'react';
import { DESKS } from '../desks';
import { t } from '../lib/base';
import { Shell } from '../parts/shell';

export default function Desk({ desk }: { desk: string }) {
    const Now = DESKS[desk];
    return <Shell desk={desk}><Suspense fallback={<p className="p-8 text-soft" aria-busy="true">{t('ডেস্ক খুলছে', 'Opening the desk')}</p>}><Now key={desk} /></Suspense></Shell>;
}
