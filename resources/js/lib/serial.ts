/** Reads an analyser on the serial port of this computer (Chrome or Edge). ASTM is answered with ACK as the machine expects; HL7 comes framed by VT and FS. Only listens for results. */
export type Port = { stop: () => Promise<void> };
export const hasSerial = () => typeof navigator !== 'undefined' && 'serial' in navigator;
const [STX, ETX, EOT, ENQ, ACK, NAK, VT, FS, CR] = [2, 3, 4, 5, 6, 21, 11, 28, 13];

/** Cuts a stream of bytes into whole messages. Pure, so it is tested without a machine. */
export class Cutter {
    private astm: number[] = [];
    private frame: number[] = [];
    private hl7: number[] | null = null;
    private open = false;
    constructor(private done: (raw: Uint8Array) => void, private reply: (byte: number) => void) {}
    feed(bytes: Uint8Array) {
        for (const b of bytes) {
            if (this.hl7) { this.hl7.push(b); if (b === CR && this.hl7.at(-2) === FS) { this.done(Uint8Array.from(this.hl7)); this.hl7 = null; } continue; }
            if (b === VT && !this.open) { this.hl7 = [VT]; continue; }
            if (b === ENQ) { this.astm = [ENQ]; this.frame = []; this.open = true; this.reply(ACK); continue; }
            if (!this.open) continue;
            if (b === EOT) { this.astm.push(EOT); this.done(Uint8Array.from(this.astm)); this.open = false; continue; }
            this.frame.push(b);
            if (b === 10 && this.frame.includes(ETX) || (b === 10 && this.frame.includes(23))) {
                const from = this.frame.indexOf(STX), end = this.frame.findIndex((x) => x === ETX || x === 23), sum = this.frame.slice(from + 1, end + 1).reduce((a, x) => a + x, 0) & 255;
                const said = parseInt(String.fromCharCode(...this.frame.slice(end + 1, end + 3)), 16);
                // A frame with a wrong sum is asked for again and is not kept.
                if (from >= 0 && said === sum) { this.astm.push(...this.frame.slice(from)); this.reply(ACK); } else this.reply(NAK);
                this.frame = [];
            }
        }
    }
}
export async function listenTo(baud: number, message: (raw: Uint8Array) => void, lost: () => void): Promise<Port> {
    const port = await (navigator as any).serial.requestPort();
    await port.open({ baudRate: baud });
    const writer = port.writable.getWriter(), cutter = new Cutter(message, (b) => void writer.write(Uint8Array.of(b)));
    let reader = port.readable.getReader(), stopped = false;
    void (async () => { try { for (;;) { const { value, done } = await reader.read(); if (done) break; cutter.feed(value); } } catch { /* the cable was pulled */ } if (!stopped) lost(); })();
    return { stop: async () => { stopped = true; await reader.cancel().catch(() => {}); reader.releaseLock(); writer.releaseLock(); await port.close().catch(() => {}); } };
}
export const base64 = (raw: Uint8Array) => { let s = ''; for (let i = 0; i < raw.length; i += 8192) s += String.fromCharCode(...raw.subarray(i, i + 8192)); return btoa(s); };
