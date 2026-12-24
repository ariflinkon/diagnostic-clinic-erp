import { t } from '../lib/base';
import { Shell } from '../parts/shell';

export default function None() {
    return <Shell><div className="mx-auto max-w-md p-10"><h1 className="mb-2 text-xl">{t('আপনার জন্য কোনো ডেস্ক খোলা নেই', 'No desk is open for you')}</h1><p>{t('মালিককে বলুন "সেটিংস → কর্মী" থেকে আপনার ভূমিকা ঠিক করে দিতে।', 'Ask the owner to give you a role under Settings, Staff.')}</p></div></Shell>;
}
