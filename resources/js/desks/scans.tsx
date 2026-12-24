import { useRef, useState } from 'react';
import { api } from '../lib/api';
import { t } from '../lib/base';
import { Icon } from '../parts/icon';
import { Dialog, useBusy } from '../parts/ui';

/** Finds the QR of the paper in a picture, whole and then in parts, at a few sizes. */
async function readCode(file: File): Promise<string | null> {
    const { default: jsQR } = await import('jsqr'), pic = await createImageBitmap(file), canvas = document.createElement('canvas'), c = canvas.getContext('2d', { willReadFrequently: true })!;
    const areas = [[0, 0, 1, 1], [0, 0.5, 0.6, 0.5], [0.4, 0.5, 0.6, 0.5], [0, 0, 0.6, 0.5], [0.4, 0, 0.6, 0.5]];
    for (const size of [1000, 1800]) for (const [x, y, w, h] of areas) {
        const f = Math.min(1.500, size / (pic.width * w));
        canvas.width = Math.round(pic.width * w * f);
        canvas.height = Math.round(pic.height * h * f);
        c.drawImage(pic, pic.width * x, pic.height * y, pic.width * w, pic.height * h, 0, 0, canvas.width, canvas.height);
        const hit = jsQR(c.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height);
        if (hit?.data) return hit.data;
    }
    return null;
}
/** Papers signed by hand come back as pictures. The QR says which report each belongs to. */
export function Scans({ close }: { close: () => void }) {
    const [rows, set] = useState<{ name: string; text: string; ok: boolean }[]>([]), [busy, run] = useBusy(), box = useRef<HTMLInputElement>(null);
    const take = (files: FileList | null) => files && run(async () => {
        for (const f of [...files]) {
            let row = { name: f.name, text: '', ok: false };
            try {
                const code = await readCode(f);
                if (!code) row.text = t('QR পড়া যায়নি। সোজা করে, পরিষ্কার আলোয় আবার ছবি নিন।', 'The QR cannot be read. Straighten it and try again.');
                else { const body = new FormData(); body.set('code', code); body.set('file', f); const r = await api('scans', body); row = { ...row, ok: true, text: `${r.no} · ${r.patient}` }; }
            } catch (e) { row.text = (e as Error).message; }
            set((l) => [row, ...l]);
        }
    });
    return <Dialog wide title={t('সই করা কাগজ যোগ করুন', 'Add signed papers')} close={close}><p>{t('স্ক্যানার বা ফোনের ক্যামেরা দিয়ে তোলা ছবি দিন। কোন রোগীর কাগজ তা QR থেকে নিজেই চেনা যাবে, হাতে বাছতে হবে না।', 'Give pictures from the scanner or the camera. The QR tells whose paper it is.')}</p><input ref={box} type="file" multiple accept="image/jpeg,image/png,image/webp" className="hidden" onChange={(e) => { take(e.target.files); e.target.value = ''; }} /><button autoFocus className="do glove my-4 w-full" disabled={busy} onClick={() => box.current?.click()}><Icon name="scan" />{busy ? t('পড়া হচ্ছে', 'Reading') : t('ছবি বাছুন', 'Choose pictures')}</button>{rows.map((r, i) => <div key={i} className="flex items-center gap-3 border-b border-line py-2"><Icon name={r.ok ? 'check' : 'warning'} plain /><span className="flex-1">{r.text}</span><span className="max-w-40 truncate text-s text-soft">{r.name}</span></div>)}</Dialog>;
}
