// Keeps the desk open without internet. Only the shell and files with a hash in the name; never an answer about a patient.
const FILES = 'desk-files-1', PAGES = 'desk-pages-1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil((async () => { for (const n of await caches.keys()) if (n.startsWith('desk-') && ![FILES, PAGES].includes(n)) await caches.delete(n); await self.clients.claim(); })()));
self.addEventListener('fetch', (e) => {
    const { request } = e, base = new URL(self.registration.scope), url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== base.origin || !url.pathname.startsWith(base.pathname)) return;
    const path = url.pathname.slice(base.pathname.length);
    if (path.startsWith('build/') || path.startsWith('fonts/') || path.startsWith('brand-fonts/') || path.startsWith('mark/') || path === 'mark.svg') {
        e.respondWith(caches.open(FILES).then(async (c) => (await c.match(request)) || fetch(request).then((r) => { if (r.ok) c.put(request, r.clone()); return r; })));
    } else if (request.mode === 'navigate' && path.startsWith('desk/')) {
        e.respondWith(fetch(request).then(async (r) => { if (r.ok && !r.redirected) (await caches.open(PAGES)).put(url.pathname, r.clone()); return r; }).catch(async () => (await (await caches.open(PAGES)).match(url.pathname)) || new Response('<!doctype html><meta charset="utf-8"><title>ইন্টারনেট নেই</title><body style="font:18px sans-serif;padding:3rem">ইন্টারনেট নেই। সংযোগ এলে পেজটি আবার খুলুন।</body>', { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
    }
});
