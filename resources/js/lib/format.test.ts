import { describe, expect, it } from 'vitest';
import { date, hours, money, month, shiftMonth, short, time, words } from './format';

describe('format', () => {
    it('shows Indian dates and times', () => {
        expect(date('2027-01-31')).toBe('31/01/2027');
        expect(date('2027-01-31T20:00:00Z')).toBe('01/02/2027');
        expect(time('2027-01-31T04:00:00Z')).toBe('09:30');
        expect(month('2026-12')).toBe('Dec 2026');
    });
    it('groups rupees without rounding through floats', () => {
        expect(money('12345678.90')).toBe('₹1,23,45,678.90');
        expect(money('999')).toBe('₹999.00');
        expect(money('-1500.5')).toBe('-₹1,500.50');
        expect(money('99999999999.99')).toBe('₹99,99,99,99,999.99');
        expect(short(12500000)).toBe('₹1.25 Cr');
    });
    it('moves between months across years', () => {
        expect(shiftMonth('2026-12', 1)).toBe('2027-01');
        expect(shiftMonth('2026-01', -1)).toBe('2025-12');
    });
    it('makes codes readable', () => {
        expect(words('missing_punch')).toBe('Missing punch');
        expect(hours(545)).toBe('9h 05m');
    });
});
