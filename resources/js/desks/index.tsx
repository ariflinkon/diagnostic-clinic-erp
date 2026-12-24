import { type ComponentType, lazy } from 'react';

const one = (load: () => Promise<any>, name: string) => lazy(() => load().then((m) => ({ default: m[name] as ComponentType })));
/** Each desk is a file of its own: a phone of a nurse does not fetch the laboratory. */
export const DESKS: Record<string, ComponentType> = {
    owner: one(() => import('./owner'), 'Owner'), quality: one(() => import('./owner'), 'Owner'),
    reception: one(() => import('./reception'), 'Reception'), samples: one(() => import('./samples'), 'Samples'), lab: one(() => import('./lab'), 'Lab'), sign: one(() => import('./sign'), 'Sign'), imaging: one(() => import('./imaging'), 'Imaging'), serials: one(() => import('./serials'), 'Serials'), doctor: one(() => import('./doctor'), 'Doctor'), delivery: one(() => import('./delivery'), 'Delivery'),
    stock: one(() => import('./stock'), 'Stock'), money: one(() => import('./money'), 'Money'), ward: one(() => import('./ward'), 'Ward'), law: one(() => import('./law'), 'Law'),
};
