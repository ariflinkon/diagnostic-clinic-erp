import 'fake-indexeddb/auto';
import { beforeEach, expect, test } from 'vitest';
import { Refusal } from './api';
import { add, answer, load, send, waiting, wipe } from './offline';

beforeEach(async () => { await wipe(); });
const forty = async () => { for (let i = 1; i <= 40; i++) await add(1, 'bills', { uuid: crypto.randomUUID(), seq: i }, 'bill ' + i); };

test('31: forty bills made without internet arrive once each and in order', async () => {
    await forty();
    const server = new Map<string, number>(), order: number[] = [];
    let line = 0;
    // The line drops after some bills have been saved but before their answer came back.
    const post = async (_: string, b: any) => {
        line++;
        if (!server.has(b.uuid)) { server.set(b.uuid, b.seq); order.push(b.seq); }
        if (line === 7 || line === 20) throw new Refusal('no internet', 'OFFLINE', 0);
    };
    await send(post);
    expect(waiting()).toBe(34);
    await load(1); // the browser was closed and opened again
    expect(waiting()).toBe(34);
    await send(post);
    await send(post);
    expect(waiting()).toBe(0);
    expect(order).toEqual(Array.from({ length: 40 }, (_, i) => i + 1));
});
test('a bill the server questions holds the bills behind it and nothing else', async () => {
    await add(1, 'bills', { uuid: 'a1' }, 'a');
    await add(1, 'bills', { uuid: 'a2' }, 'b');
    await add(1, 'samples/take', { uuid: 'a3' }, 'c');
    const sent: string[] = [];
    const post = async (_: string, b: any) => { if (b.uuid === 'a1' && !b.sure) throw new Refusal('?', 'ALIKE', 409, {}); sent.push(b.uuid); };
    await send(post);
    expect(sent).toEqual(['a3']);
    await answer('a1', { sure: true });
    await send(post);
    expect(sent).toEqual(['a3', 'a1', 'a2']);
});
test('leaving wipes everything', async () => {
    await forty();
    await wipe();
    await load(1);
    expect(waiting()).toBe(0);
});
