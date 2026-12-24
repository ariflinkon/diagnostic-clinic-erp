import { useCallback, useEffect, useRef, useState } from 'react';
import { t, url } from './base';
import { hear } from './cover';

export class Refusal extends Error {
    constructor(message: string, public reason: string, public status: number, public data: Record<string, any> = {}) { super(message); }
}
const cookie = (name: string) => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(name + '='))?.split('=')[1] ?? '');

export async function api<T = any>(path: string, body?: unknown): Promise<T> {
    let answer: Response;
    try {
        answer = await fetch(url('api/' + path), {
            method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin', cache: 'no-store',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN'), ...(body === undefined || body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
            body: body === undefined ? undefined : body instanceof FormData ? body : JSON.stringify(body),
        });
    } catch {
        window.dispatchEvent(new CustomEvent('net', { detail: false }));
        throw new Refusal(t('ইন্টারনেট নেই। সংযোগ এলে আবার চেষ্টা করুন।', 'No internet. Try again when it is back.'), 'OFFLINE', 0);
    }
    window.dispatchEvent(new CustomEvent('net', { detail: true }));
    const data = await answer.json().catch(() => ({}));
    hear(data);
    if (answer.ok) return data as T;
    if (answer.status === 423) window.dispatchEvent(new Event('locked'));
    if (answer.status === 401 || answer.status === 419) location.reload();
    const first = data.errors ? (Object.values(data.errors)[0] as string[])[0] : null;
    throw new Refusal(first ?? (data.message && answer.status < 500 ? data.message : t('কাজটি হয়নি। একটু পরে আবার চেষ্টা করুন।', 'It did not work. Try again in a moment.')), data.reason ?? (data.errors ? 'FORM' : 'ERROR'), answer.status, data);
}

export type Loaded<T> = { data: T | null; error: Refusal | null; loading: boolean; again: () => Promise<void>; set: (d: T) => void };
/** Reads a list, and reads it again every few seconds while the page is in front. */
export function useLoad<T>(path: string | null, every = 0): Loaded<T> {
    const [state, setState] = useState<{ data: T | null; error: Refusal | null; loading: boolean }>({ data: null, error: null, loading: path !== null });
    const now = useRef(path);
    now.current = path;
    const again = useCallback(async () => {
        if (!path) return;
        try {
            const data = await api<T>(path);
            if (now.current === path) setState({ data, error: null, loading: false });
        } catch (e) {
            if (now.current === path) setState((s) => ({ data: s.data, error: e as Refusal, loading: false }));
        }
    }, [path]);
    useEffect(() => {
        setState((s) => ({ ...s, loading: path !== null, error: null, ...(path === null ? { data: null } : {}) }));
        again();
        if (!every || !path) return;
        const timer = setInterval(() => document.visibilityState === 'visible' && again(), every * 1000);
        return () => clearInterval(timer);
    }, [again, every, path]);
    return { ...state, again, set: (data) => setState({ data, error: null, loading: false }) };
}
