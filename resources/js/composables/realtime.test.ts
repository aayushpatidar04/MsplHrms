import { expect, it, vi } from 'vitest';
import { createBatcher, createDeduper } from './realtime';

it('ignores an event that arrives on a second channel', () => {
    const fresh = createDeduper(2);
    expect([fresh('a'), fresh('a'), fresh('b'), fresh('c'), fresh('a')]).toEqual([true, false, true, true, true]);
});

it('turns a burst into one refresh', () => {
    vi.useFakeTimers();
    const run = vi.fn();
    const push = createBatcher(run, 500);
    push('attendance');
    push('attendance');
    push('leave');
    expect(run).not.toHaveBeenCalled();
    vi.advanceTimersByTime(500);
    expect(run).toHaveBeenCalledExactlyOnceWith(['attendance', 'leave']);
    vi.useRealTimers();
});
