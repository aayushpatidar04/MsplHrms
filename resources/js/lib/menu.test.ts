import { expect, it } from 'vitest';
import { groups, visibleItems } from './menu';

it('shows an ordinary employee only their own pages', () => {
    const labels = groups.flatMap((g) => visibleItems(g, [{ key: 'leave_requests', label: 'Leave requests', module: 'leave' }, { key: 'expense_items', label: 'Expense items', module: 'expenses' }], () => false, true)).map((i) => i.label);
    expect(labels).toEqual(['My attendance', 'Leave calendar', 'Leave requests', 'My KPI', 'My payslips', 'Organisation chart']);
});
