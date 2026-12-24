import { OWN } from '../icons/own';
import phosphor from '../icons/phosphor.json';

const P = phosphor as unknown as Record<string, [string, string]>;
/** One family: duotone for things, regular for small actions. */
export function Icon({ name, size = 20, cap, plain = false, className = '', title }: { name: string; size?: number; cap?: string; plain?: boolean; className?: string; title?: string }) {
    const about = title ? { role: 'img', 'aria-label': title } : { 'aria-hidden': true };
    if (OWN[name]) {
        const [area, lines, lid] = OWN[name];
        return (
            <svg {...about} width={size} height={size} viewBox="0 0 32 32" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className={`shrink-0 ${className}`}>
                <path d={area} fill="currentColor" opacity=".2" stroke="none" /><path d={lines} />{lid && <path d={lid} fill={cap ?? 'none'} />}
            </svg>
        );
    }
    return <svg {...about} width={size} height={size} viewBox="0 0 256 256" fill="currentColor" className={`shrink-0 ${className}`} dangerouslySetInnerHTML={{ __html: P[name]?.[plain ? 0 : 1] ?? '' }} />;
}
const VESSEL: Record<string, string> = { urine: 'urine', stool: 'stool', sputum: 'sputum', swab: 'swab', tissue: 'tissue', fluid: 'reagent', semen: 'urine' };
export const Tube = ({ tube, specimen, colours, size = 24 }: { tube: string | null; specimen: string | null; colours: Record<string, { name: string; colour: string }>; size?: number }) =>
    tube ? <Icon name="tube" size={size} cap={colours[tube]?.colour} title={colours[tube]?.name} /> : <Icon name={VESSEL[specimen ?? ''] ?? 'tube'} size={size} />;
