import { useSyncExternalStore } from 'react';
import { api, Refusal } from './api';
import { url } from './base';

/**
 * Work that was done without internet. It waits here, encrypted with a key that this browser keeps and never shows, in the order it was done,
 * and goes to the server once. What the server questions stays, with its question, until a person answers.
 */
export type Job = { id: string; n: number; org: number; path: string; body: Record<string, any>; label: string; state: 'waiting' | 'ask'; ask?: { message: string; reason: string; data: Record<string, any> } };
type Row = { id: string; kind: string; iv: Uint8Array; data: ArrayBuffer };

const wait = <T>(r: IDBRequest<T>) => new Promise<T>((ok, no) => { r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
let opened: Promise<IDBDatabase> | null = null;
const db = () => (opened ??= new Promise((ok, no) => {
    // The open demonstration stands on the same website. Its waiting bills must never go to a real centre, nor the other way.
    const r = indexedDB.open('desk ' + url(''), 1);
    r.onupgradeneeded = () => { r.result.createObjectStore('keys'); r.result.createObjectStore('rows', { keyPath: 'id' }); };
    r.onsuccess = () => ok(r.result);
    r.onerror = () => no(r.error);
}));
let secret: Promise<CryptoKey> | null = null;
const key = () => (secret ??= (async () => {
    const d = await db(), old = await wait<CryptoKey | undefined>(d.transaction('keys').objectStore('keys').get('a'));
    if (old) return old;
    const made = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
    await wait(d.transaction('keys', 'readwrite').objectStore('keys').put(made, 'a'));
    return made;
})());
export async function keep(kind: string, id: string, value: unknown) {
    const iv = crypto.getRandomValues(new Uint8Array(12)), data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, await key(), new TextEncoder().encode(JSON.stringify(value)));
    await wait((await db()).transaction('rows', 'readwrite').objectStore('rows').put({ id: `${kind}:${id}`, kind, iv, data } satisfies Row));
}
const openRow = async <T>(r: Row): Promise<T> => JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: r.iv as any }, await key(), r.data)));
export async function kept<T>(kind: string, id: string): Promise<T | null> {
    const r = await wait<Row | undefined>((await db()).transaction('rows').objectStore('rows').get(`${kind}:${id}`));
    return r ? openRow<T>(r) : null;
}
async function every<T>(kind: string): Promise<T[]> {
    const rows = await wait<Row[]>((await db()).transaction('rows').objectStore('rows').getAll());
    return Promise.all(rows.filter((r) => r.kind === kind).map((r) => openRow<T>(r)));
}
export const forget = async (kind: string, id: string) => void (await wait((await db()).transaction('rows', 'readwrite').objectStore('rows').delete(`${kind}:${id}`)));

// ---------------------------------------------------------------- the line of work that waits
let jobs: Job[] = [], net = typeof navigator === 'undefined' ? true : navigator.onLine, running = false, shot = { jobs, net, running };
const heard = new Set<() => void>();
const tellAll = () => { shot = { jobs, net, running }; heard.forEach((f) => f()); };
export const useOffline = () => useSyncExternalStore((f) => { heard.add(f); return () => heard.delete(f); }, () => shot);
export const waiting = () => jobs.length;

export async function load(org: number) {
    jobs = (await every<Job>('job')).filter((j) => j.org === org).sort((a, b) => a.n - b.n);
    tellAll();
}
export async function add(org: number, path: string, body: Record<string, any>, label: string): Promise<Job> {
    const job: Job = { id: body.uuid ?? crypto.randomUUID(), n: Date.now() * 1000 + (jobs.length % 1000), org, path, body, label, state: 'waiting' };
    await keep('job', job.id, job);
    jobs = [...jobs, job];
    tellAll();
    return job;
}
/** Sends one after the other. A bill the server questions stops the bills behind it, for their numbers follow each other. */
export async function send(post: (path: string, body: any) => Promise<any> = api): Promise<number> {
    if (running || !jobs.length) return 0;
    running = true;
    tellAll();
    let done = 0, stopped = false;
    try {
        for (const job of [...jobs]) {
            if (job.state === 'ask') { stopped ||= job.path === 'bills'; continue; }
            if (stopped && job.path === 'bills') continue;
            try {
                await post(job.path, job.body);
                await forget('job', job.id);
                jobs = jobs.filter((j) => j.id !== job.id);
                done++;
            } catch (e) {
                const r = e as Refusal;
                if (!r.status || r.status >= 500 || [401, 419, 423, 429].includes(r.status)) break;
                const asked: Job = { ...job, state: 'ask', ask: { message: r.message, reason: r.reason, data: r.data } };
                await keep('job', job.id, asked);
                jobs = jobs.map((j) => (j.id === job.id ? asked : j));
                stopped ||= job.path === 'bills';
            }
            tellAll();
        }
    } finally {
        running = false;
        tellAll();
    }
    return done;
}
/** A person decided. */
export async function answer(id: string, change: Record<string, any> | null) {
    const job = jobs.find((j) => j.id === id);
    if (!job) return;
    if (change === null) {
        await forget('job', id);
        jobs = jobs.filter((j) => j.id !== id);
    } else {
        const next: Job = { ...job, body: { ...job.body, ...change }, state: 'waiting', ask: undefined };
        await keep('job', id, next);
        jobs = jobs.map((j) => (j.id === id ? next : j));
    }
    tellAll();
}
/** Everything about patients leaves this browser. */
export async function wipe() {
    await wait((await db()).transaction('rows', 'readwrite').objectStore('rows').clear());
    jobs = [];
    tellAll();
    if (typeof caches !== 'undefined') for (const name of await caches.keys()) name.startsWith('desk-pages') && (await caches.delete(name));
}
export function watch() {
    const set = (on: boolean) => { if (net !== on) { net = on; tellAll(); } if (on) void send(); };
    const online = () => void api('people').then(() => set(true)).catch(() => {}), offline = () => set(false), told = (e: Event) => set((e as CustomEvent).detail);
    addEventListener('online', online);
    addEventListener('offline', offline);
    addEventListener('net', told);
    const timer = setInterval(() => { if (!net || jobs.some((j) => j.state === 'waiting')) online(); }, 20000);
    return () => { removeEventListener('online', online); removeEventListener('offline', offline); removeEventListener('net', told); clearInterval(timer); };
}
