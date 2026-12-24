import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { remember } from './lib/base';

const pages = import.meta.glob<{ default: ComponentType<any> }>('./Pages/*.tsx');
void createInertiaApp({
    title: (title) => title || document.title,
    resolve: async (name) => (await pages[`./Pages/${name}.tsx`]()).default,
    setup({ el, App, props }) {
        remember(props.initialPage.props as any);
        const { base, brand } = props.initialPage.props as any;
        if (brand.font && brand.font !== 'own') document.documentElement.style.setProperty('--own-font', brand.font === 'store' ? 'Store' : `'${brand.font}'`);
        createRoot(el!).render(<App {...props} />);
        if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === '127.0.0.1' || location.hostname === 'localhost')) void navigator.serviceWorker.register(`${base}/sw.js`, { scope: `${base}/` }).catch(() => {});
    },
    progress: { color: 'var(--wine)', delay: 200 },
});
