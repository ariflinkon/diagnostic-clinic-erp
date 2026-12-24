import { expect, test } from 'vitest';
import { bare, hear, keep } from './cover';

test('only sentences of the software stand uncovered', () => {
    keep('রোগী');
    keep('ফল রাখুন');
    expect(bare('রোগী')).toBe(true);
    expect(bare('  ফল রাখুন ')).toBe(true);
    expect(bare('রহিমা বেগম')).toBe(false);
    expect(bare('·')).toBe(true);
});
test('a sentence with a name, a number or a typed word in it is covered', () => {
    hear({ patient: { name: 'রহিমা বেগম', phone: '01712345678' }, rows: [{ value: '7.9' }] });
    keep('রহিমা বেগম কি সামনে আছেন?');
    keep('আগের ফল ৭.৯');
    keep('Karim এই নামে কেউ নেই');
    expect(bare('রহিমা বেগম কি সামনে আছেন?')).toBe(false);
    expect(bare('আগের ফল ৭.৯')).toBe(false);
    expect(bare('Karim এই নামে কেউ নেই')).toBe(true);
    expect(bare('Karim এই নামে কেউ নেই', ['karim'])).toBe(false);
});
