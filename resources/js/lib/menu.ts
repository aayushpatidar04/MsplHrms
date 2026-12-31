/** Sidebar structure. Items appear only when the server says the person may use them. */
export type Item = { label: string; href: string; needs?: string; employee?: boolean };
export type Group = { label: string; icon: string; modules: string[]; items: Item[] };

export const groups: Group[] = [
    { label: 'Attendance & leave', icon: 'clock', modules: ['attendance', 'leave', 'shifts', 'field'], items: [{ label: 'My attendance', href: '/attendance', employee: true }, { label: 'Live attendance', href: '/attendance/live', needs: 'attendance.view' }, { label: 'Monthly register', href: '/attendance/register', needs: 'attendance.view' }, { label: 'Leave calendar', href: '/leave/calendar', employee: true }] },
    { label: 'KPI & performance', icon: 'target', modules: ['kpi', 'appraisal', 'incentives'], items: [{ label: 'My KPI', href: '/kpi', employee: true }, { label: 'Team results', href: '/kpi/team', needs: 'kpi.view' }, { label: 'Review entries', href: '/kpi/review', needs: 'kpi.approve' }, { label: 'Assign KPI', href: '/kpi/assign', needs: 'kpi.create' }, { label: 'Calculate incentives', href: '/incentives', needs: 'incentives.create' }] },
    { label: 'Pay & expenses', icon: 'rupee', modules: ['payroll', 'expenses', 'loans', 'compliance'], items: [{ label: 'My payslips', href: '/payslips', employee: true }, { label: 'Payroll runs', href: '/payroll', needs: 'payroll.view' }] },
    { label: 'People', icon: 'people', modules: ['employees', 'recruitment', 'onboarding', 'probation', 'movements', 'exit', 'disciplinary', 'documents'], items: [{ label: 'Organisation chart', href: '/org-chart' }] },
    { label: 'Work & support', icon: 'work', modules: ['tasks', 'helpdesk', 'assets', 'training', 'policies', 'engagement'], items: [] },
    { label: 'Planning & masters', icon: 'building', modules: ['organization', 'planning'], items: [] },
    { label: 'Administration', icon: 'settings', modules: ['access', 'workflow', 'integrations', 'analytics', 'audit'], items: [{ label: 'Set-up guide', href: '/admin/setup', needs: 'settings.edit' }, { label: 'Users & access', href: '/admin/users', needs: 'access.view' }, { label: 'Roles', href: '/admin/roles', needs: 'access.view' }, { label: 'Policy settings', href: '/admin/settings', needs: 'settings.view' }, { label: 'Connections', href: '/admin/integrations', needs: 'integrations.view' }] },
];

/** Child tables are reached from their parent record, so they stay out of the menu. */
export const hidden = new Set(['department_branch', 'employee_assignments', 'employee_additional_units', 'employee_status_histories', 'employee_emergency_contacts', 'employee_educations', 'employee_experiences', 'employee_salary_items', 'checklist_template_items', 'checklist_items', 'salary_structure_items', 'expense_items', 'expense_limits', 'kpi_template_items', 'kpi_rating_bands', 'incentive_slabs', 'task_members', 'task_milestones', 'task_dependencies', 'settlement_lines', 'loan_instalments', 'survey_questions', 'workflow_steps', 'appraisal_scores', 'disciplinary_events', 'exit_interviews', 'probation_reviews', 'candidate_communications', 'user_data_scopes', 'attendance_periods', 'hierarchy_levels']);

export function visibleItems(group: Group, nav: { key: string; label: string; module: string }[], can: (p: string) => boolean, isEmployee: boolean): Item[] {
    return [...group.items.filter((i) => (i.needs ? can(i.needs) : i.employee ? isEmployee : true)), ...nav.filter((n) => group.modules.includes(n.module) && !hidden.has(n.key)).map((n) => ({ label: n.label, href: `/r/${n.key}` }))];
}
