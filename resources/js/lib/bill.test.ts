import { expect, test } from 'vitest';
import { ageFits, type Item, lines, promise, percent, split, total } from './bill';

const item = (id: number, price: number, kind: 'lab' | 'imaging' = 'lab'): Item => ({ type: 'test', id, code: 't' + id, name: 'T' + id, dept: 'x', kind, price });
const four = [item(1, 40000), item(2, 100000), item(3, 35000), item(4, 120000, 'imaging')];

test('1: the bill of the brief, ten percent on pathology only', () => {
    const b = total(lines(four, four), [{ kind: 'percent', value: '10', dept: 'pathology' }]);
    expect([b.gross, b.discount, b.net]).toEqual([295000, 17500, 277500]);
});
test('3: a hundred taka over three equal tests adds up', () => {
    expect(split(10000, [1, 1, 1])).toEqual([3334, 3333, 3333]);
});
test('a percent is rounded once and never a float', () => {
    expect(percent(33333, '12.5')).toBe(4167);
    expect(percent(100, 'x')).toBe(0);
});
test('a test inside a panel is not charged again', () => {
    const panel: Item = { type: 'panel', id: 9, code: 'p', name: 'P', dept: 'x', price: 120000, tests: [1, 2] };
    expect(total(lines([four[0], panel], four), []).net).toBe(120000);
});
test('an age the server would refuse is refused before the bill is kept', () => {
    for (const a of ['', '34', '5m', '12 d', '6h', '3 বছর', '24/12/1990', '400d']) expect(ageFits(a), a).toBe(true);
    for (const a of ['34ন', 'abc', '126', '31/02/1990', '24/12/2090', '1/1/1800']) expect(ageFits(a), a).toBe(false);
});
test('the promised time knows the days and the hour of a batch, as the server does', () => {
    // 2026-12-24 is a Thursday, day 4; the hours are those of Dhaka.
    const at = (run_at: string | null, run_days: string, from: string) => {
        const item: Item = { type: 'test', id: 1, code: 'a', name: 'A', dept: 'x', price: 1, minutes: 60, run_at, run_days };
        return new Date(promise(lines([item], [item]), [item], false, 1, Date.parse(`2026-12-24T${from}:00+06:00`))!.getTime() + 6 * 36e5).toISOString().slice(5, 16);
    };
    expect([at(null, '1234567', '10:00'), at('15:00', '1234567', '10:00'), at('15:00', '1234567', '15:30')]).toEqual(['12-24T11:00', '12-24T16:00', '12-25T16:00']);
    expect([at(null, '6', '10:00'), at('15:00', '6', '10:00'), at('15:00', '4', '15:30')]).toEqual(['12-26T10:00', '12-26T16:00', '12-31T16:00']);
});
