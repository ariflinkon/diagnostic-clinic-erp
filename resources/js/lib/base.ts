import { keep } from './cover';
import { usePage } from '@inertiajs/react';

export type Desk = { key: string; name: string; name_en: string };
export type Work = {
    me: { id: number; name: string; roles: string[]; may: string[]; has_pin: boolean; discount_limit: string };
    org: { id: number; name: string; kind: string; demo: boolean; walk: string | null; share: boolean; lock_minutes: number; home: boolean; referral: boolean; steps: number; setup_done: boolean };
    support: string | null;
    counter: { id: number; letter: string; name: string; next_bill: number; branch_id: number } | null;
    desks: Desk[];
    access: { state: 'active' | 'grace' | 'ended' | 'none'; ends_at: number | null; trial: boolean; plan: string | null; over: { used: number; limit: number } | null };
};
export type Words = { depts: Record<string, string>; tubes: Record<string, { name: string; colour: string }>; specimens: Record<string, string>; reasons: Record<string, string> };
export type Shared = { brand: { name: string; name_en: string; font: string; pictures: Record<string, string | null> }; base: string; locale: 'bn' | 'en'; locked: boolean; work: Work; words: Words };
export type Person = { id: number; code: string; name: string; phone: string | null; age: string; sex: string | null; allergies: string | null; conditions: string | null };

let locale: 'bn' | 'en' = 'bn';
let base = '';
export const remember = (p: Shared) => { locale = p.locale; base = p.base; };
export const lang = () => locale;
/** Both languages stand beside each other in the code, so none is forgotten. */
export const t = (bn: string, en: string) => keep(locale === 'en' ? en : bn);
export const url = (path: string) => `${base}/${path.replace(/^\//, '')}`;
export const useShared = () => usePage().props as unknown as Shared;
export const useWork = () => useShared().work;
export const useMay = () => { const may = useWork().me.may; return (a: string) => may.includes(a); };

const BN = '০১২৩৪৫৬৭৮৯';
export const digits = (v: string | number) => (locale === 'en' ? String(v) : String(v).replace(/\d/g, (d) => BN[+d]));
export const en = (v: string) => v.replace(/[০-৯]/g, (d) => String(BN.indexOf(d)));
/** Whole paisa in, ৳১২,৩৪,৫৬৭ out. */
export const money = (paisa: number) => {
    const abs = Math.abs(paisa), whole = String(Math.trunc(abs / 100)), rest = abs % 100;
    const tail = whole.slice(-3), head = whole.slice(0, -3).replace(/\B(?=(\d\d)+$)/g, ',');
    return (paisa < 0 ? '−' : '') + '৳' + digits((head ? head + ',' : '') + tail + (rest ? '.' + String(rest).padStart(2, '0') : ''));
};
/** Typed taka to paisa, without a float. null when it is not an amount. */
export const paisa = (typed: string): number | null => {
    const m = /^(\d{1,9})(?:\.(\d{1,2}))?$/.exec(en(typed).replace(/[,৳\s]/g, ''));
    return m ? +m[1] * 100 + +(m[2] ?? '').padEnd(2, '0') : null;
};
export const taka = (p: number | null | undefined) => (p == null ? '' : p % 100 ? `${Math.trunc(p / 100)}.${String(p % 100).padStart(2, '0')}` : String(p / 100));
export const day = (d: string | Date) => digits(new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'numeric', year: 'numeric', timeZone: 'Asia/Dhaka' }).format(new Date(d)));
export const clock = (d: string | Date) => digits(new Intl.DateTimeFormat('en-US', { hour: 'numeric', minute: '2-digit', hour12: false, timeZone: 'Asia/Dhaka' }).format(new Date(d)).replace(/^24/, '0'));
export const today = (d: string | Date) => day(d) === day(new Date());
export const when = (d: string | Date) => (today(d) ? clock(d) : `${day(d).replace(/\/\d+$|\/[০-৯]+$/, '')} ${clock(d)}`);
export const minutes = (n: number) => (n < 60 ? t(`${digits(n)} মিনিট`, `${n} min`) : n < 1440 ? t(`${digits(Math.floor(n / 60))} ঘ ${digits(n % 60)} মি`, `${Math.floor(n / 60)} h ${n % 60} m`) : t(`${digits(Math.floor(n / 1440))} দিন`, `${Math.floor(n / 1440)} days`));
export const isoDay = (d = new Date()) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(d);
export const sexName = (s: string | null) => (s === 'male' ? t('পুরুষ', 'Male') : s === 'female' ? t('নারী', 'Female') : s === 'other' ? t('অন্য', 'Other') : '');
export const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (+c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (+c / 4)))).toString(16)));
