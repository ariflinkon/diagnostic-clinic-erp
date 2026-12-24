import { useEffect, useRef } from 'react';

export type Keys = Record<string, [label: string, go: (e: KeyboardEvent) => void]>;
const stack: { current: Keys }[] = [];
/** What the keyboard can do now, for the help. The one on top wins. */
export const known = () => { const all: Record<string, string> = {}; for (const s of stack) for (const [k, [label]] of Object.entries(s.current)) label && (all[k] = label); return all; };
const name = (e: KeyboardEvent) => (e.ctrlKey || e.metaKey ? 'Ctrl+' : '') + (e.altKey ? 'Alt+' : '') + (e.key.length === 1 ? e.key.toUpperCase() : e.key);
const typing = (el: Element | null) => el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement;

export function useKeys(keys: Keys, on = true) {
    const ref = useRef(keys);
    ref.current = keys;
    useEffect(() => { if (!on) return; stack.push(ref); return () => { stack.splice(stack.indexOf(ref), 1); }; }, [on]);
}
let buffer = '', last = 0;
export function listen() {
    const down = (e: KeyboardEvent) => {
        // A barcode scanner types like a very fast person.
        const now = performance.now();
        if (e.key.length === 1) { buffer = now - last < 40 ? buffer + e.key : e.key; last = now; }
        if (e.key === 'Enter' && buffer.length >= 8 && now - last < 60 && !typing(document.activeElement)) {
            e.preventDefault();
            dispatchEvent(new CustomEvent('scan', { detail: buffer }));
            buffer = '';
            return;
        }
        const k = name(e), plain = k.length === 1 || k === 'Enter' || k.startsWith('Arrow') || k === 'Escape';
        if ((plain && typing(document.activeElement)) || (document.querySelector('dialog[open]') && k !== 'Escape')) return;
        for (let i = stack.length - 1; i >= 0; i--) {
            const hit = stack[i].current[k];
            if (hit) { e.preventDefault(); hit[1](e); return; }
        }
    };
    addEventListener('keydown', down);
    return () => removeEventListener('keydown', down);
}
export function useScan(go: (code: string) => void) {
    const ref = useRef(go);
    ref.current = go;
    useEffect(() => { const f = (e: Event) => ref.current((e as CustomEvent).detail); addEventListener('scan', f); return () => removeEventListener('scan', f); }, []);
}
