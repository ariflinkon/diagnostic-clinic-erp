import { useState } from 'react';
import { api } from '../lib/api';
import { t } from '../lib/base';
import { Icon } from '../parts/icon';
import { Things } from '../parts/things';
import { Dialog, tell, useBusy } from '../parts/ui';

export function People() {
    const [link, set] = useState<{ link: string; text: string } | null>(null), [busy, run] = useBusy();
    return <><Things name="members" show={['name', 'roles', 'title', 'bmdc_no', 'discount_limit']} hint={t('প্রত্যেকে নিজের অ্যাকাউন্টে ঢুকে নিজের PIN বসাবেন। অনুমোদনের যোগ্যতা দিতে ডিগ্রি লিখতে হবে।', 'Everyone signs in with an own account and sets a PIN. The right to approve needs a degree.')} extra={(r) => !r.joined && r.active !== false ? <button className="quiet" disabled={busy} onClick={() => run(async () => set(await api(`members/${r.id}/invite`, {})))}><Icon name="link-simple" />{t('যোগ দেওয়ার লিংক', 'Invitation')}</button> : null} />
        {link && <Dialog title={t('যোগ দেওয়ার লিংক', 'Invitation')} close={() => set(null)}><p className="mb-3">{t('লিংকটি শুধু ওই কর্মীকে পাঠান। একবারই চলবে।', 'Send it only to that person. It works once.')}</p><p className="mb-4 bg-ground p-3 break-all">{link.link}</p><div className="flex gap-2"><button className="do" onClick={() => navigator.clipboard.writeText(link.text).then(() => tell(t('কপি হয়েছে', 'Copied')))}>{t('কপি করুন', 'Copy')}</button><a className="can" target="_blank" rel="noreferrer" href={'https://wa.me/?text=' + encodeURIComponent(link.text)}><Icon name="whatsapp-logo" />WhatsApp</a></div></Dialog>}</>;
}
