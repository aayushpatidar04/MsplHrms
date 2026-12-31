<?php

$actions = ['view', 'create', 'edit', 'deactivate', 'approve', 'reject', 'return', 'cancel', 'verify', 'lock', 'unlock', 'import', 'export'];
$all = fn (string ...$modules) => collect($modules)->flatMap(fn ($m) => array_map(fn ($a) => "$m.$a", $actions))->all();
$some = fn (string $verbs, string ...$modules) => collect($modules)->flatMap(fn ($m) => array_map(fn ($a) => "$m.$a", explode(',', $verbs)))->all();
$modules = [
    'organization' => 'Organization & Branches', 'employees' => 'Employee Master', 'access' => 'Roles & Permissions', 'attendance' => 'Attendance',
    'leave' => 'Leave', 'shifts' => 'Shifts & Holidays', 'field' => 'Field Employees', 'recruitment' => 'Recruitment', 'onboarding' => 'Onboarding',
    'probation' => 'Probation & Confirmation', 'payroll' => 'Payroll', 'expenses' => 'Expenses', 'kpi' => 'KPI', 'appraisal' => 'Performance Appraisal',
    'incentives' => 'Incentives', 'tasks' => 'Tasks', 'training' => 'Training & Skills', 'documents' => 'Documents & Letters', 'assets' => 'Assets',
    'helpdesk' => 'Helpdesk', 'policies' => 'Policies', 'disciplinary' => 'Disciplinary', 'movements' => 'Transfer & Promotion', 'exit' => 'Resignation & Exit',
    'planning' => 'Manpower Planning', 'engagement' => 'Engagement', 'loans' => 'Loans & Advances', 'compliance' => 'Statutory Compliance',
    'analytics' => 'Dashboards & Reports', 'workflow' => 'Workflow & Notifications', 'integrations' => 'Integrations', 'settings' => 'Settings', 'audit' => 'Audit Log',
];
$people = ['attendance', 'leave', 'field', 'expenses', 'kpi', 'appraisal', 'tasks', 'training'];

return [
    'timezone' => env('HRMS_TIMEZONE', 'Asia/Kolkata'),
    'two_factor_required' => env('HRMS_TWO_FACTOR_REQUIRED', true),
    'privileged_roles' => ['management', 'hr_admin', 'finance_admin', 'payroll_admin', 'it_admin', 'system_admin'],
    'api_rate_limit' => (int) env('API_RATE_LIMIT', 180),
    'trusted_proxies' => explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1')),
    'backup_enabled' => (bool) env('BACKUP_ENABLED', false),
    'document_link_minutes' => 10,
    'max_upload_kb' => 10240,
    'upload_mimes' => 'pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv',

    'modules' => $modules,
    'actions' => $actions,
    'field_permissions' => ['field.salary', 'field.bank', 'field.statutory', 'field.documents', 'field.disciplinary', 'field.grievance', 'field.payroll_reports'],

    // table.column (or table.*) => permission needed to read someone else's value
    'protected_fields' => [
        'employee_salaries.*' => 'field.salary', 'employee_salary_items.*' => 'field.salary', 'payslips.*' => 'field.payroll_reports', 'payslip_lines.*' => 'field.payroll_reports',
        'payroll_adjustments.*' => 'field.payroll_reports', 'employee_bank_accounts.*' => 'field.bank', 'employee_statutory_details.*' => 'field.statutory',
        'employee_documents.*' => 'field.documents', 'disciplinary_cases.*' => 'field.disciplinary', 'disciplinary_events.*' => 'field.disciplinary',
        'settlements.*' => 'field.salary', 'settlement_lines.*' => 'field.salary', 'loans.*' => 'field.salary', 'job_offers.annual_ctc' => 'field.salary', 'candidates.current_ctc' => 'field.salary',
        'employee_movements.new_annual_ctc' => 'field.salary', 'confirmation_requests.revised_annual_ctc' => 'field.salary',
    ],

    'roles' => [
        'management' => ['Management / Director', [...$some('view,approve,reject,return,export', ...array_keys($modules)), 'field.salary', 'field.payroll_reports', 'field.disciplinary', 'field.documents']],
        'department_head' => ['Department Head', [...$some('view,create,edit,approve,reject,return,export', ...$people), ...$some('view,approve,reject,return', 'employees', 'recruitment', 'probation', 'incentives', 'movements', 'exit', 'assets', 'loans', 'shifts'), 'recruitment.create', 'probation.edit', 'movements.create', 'analytics.view', 'analytics.export', 'planning.view', 'organization.view', 'engagement.create', 'helpdesk.view', 'kpi.lock', 'kpi.verify']],
        'functional_manager' => ['Functional Manager', [...$some('view,create,edit,approve,reject,return', ...$people), ...$some('view,approve,reject,return', 'employees', 'probation', 'movements', 'exit', 'assets', 'shifts', 'incentives', 'loans'), 'recruitment.view', 'recruitment.create', 'probation.edit', 'movements.create', 'analytics.view', 'engagement.create', 'kpi.verify']],
        'executive' => ['Executive', []],
        'field_engineer' => ['Field Engineer', []],
        'hr_admin' => ['HR Administrator', [...$all('organization', 'employees', 'attendance', 'leave', 'shifts', 'field', 'recruitment', 'onboarding', 'probation', 'kpi', 'appraisal', 'tasks', 'training', 'documents', 'assets', 'helpdesk', 'policies', 'disciplinary', 'movements', 'exit', 'planning', 'engagement', 'compliance', 'analytics'), ...$some('view,create,edit,export', 'payroll', 'loans', 'incentives', 'expenses', 'workflow'), 'settings.view', 'settings.edit', 'field.salary', 'field.bank', 'field.statutory', 'field.documents', 'field.disciplinary', 'field.grievance', 'field.payroll_reports']],
        'finance_admin' => ['Finance Administrator', [...$some('view,approve,reject,return,verify,lock,unlock,export,edit,create', 'payroll', 'expenses', 'loans', 'incentives', 'compliance'), ...$some('view,export', 'employees', 'attendance', 'planning', 'analytics', 'exit', 'assets'), 'planning.edit', 'planning.create', 'field.salary', 'field.bank', 'field.statutory', 'field.payroll_reports']],
        'payroll_admin' => ['Payroll Administrator', [...$some('view,create,edit,verify,export,import', 'payroll', 'compliance'), ...$some('view,export', 'employees', 'attendance', 'leave', 'loans', 'incentives', 'analytics'), 'attendance.lock', 'field.salary', 'field.bank', 'field.statutory', 'field.payroll_reports']],
        'it_admin' => ['IT Administrator', [...$all('integrations'), ...$some('view,create,edit,deactivate', 'access', 'assets', 'helpdesk', 'settings', 'workflow'), 'employees.view', 'audit.view']],
        'auditor' => ['Auditor', [...$some('view,export', ...array_keys($modules)), 'field.payroll_reports']],
        'system_admin' => ['System Administrator', ['*']],
    ],

    'audit_excluded_tables' => ['audit_logs', 'outbox_events', 'idempotency_keys', 'hrms_notifications', 'notification_deliveries', 'attendance_days', 'integration_logs', 'integration_records', 'report_runs', 'settings_cache', 'payslip_lines', 'workflow_actions'],

    // Defaults for company policy; every value can be overridden per company or branch in Settings.
    'settings' => [
        'attendance' => ['duplicate_window_seconds' => 60, 'require_geofence' => false, 'require_selfie' => false, 'late_marks_per_half_day' => 0, 'offline_max_hours' => 72, 'max_accuracy_m' => 200],
        'leave' => ['year_start_month' => 4, 'sandwich_rule' => false],
        'payroll' => ['salary_days_basis' => 'calendar', 'overtime_multiplier' => '2.00', 'overtime_hours_per_day' => 8, 'require_attendance_lock' => true, 'require_verified_statutory_rules' => true, 'cut_off_day' => 25, 'pay_day' => 7],
        'kpi' => ['allow_backdated_days' => 31, 'daily_summary_email' => true, 'require_proof' => false],
        'expenses' => ['max_claim_age_days' => 60],
        'helpdesk' => ['auto_close_days' => 5],
        'setup' => ['completed' => false],
    ],

    // On their own record a person may fill only these fields, whatever their role.
    'self_fields' => [
        'appraisals' => ['self_comments'], 'appraisal_scores' => ['self_score', 'comments'], 'resignations' => ['submitted_on', 'reason', 'requested_last_day'],
        'training_nominations' => ['training_session_id', 'employee_id', 'reason'], 'suggestions' => ['employee_id', 'title', 'details'], 'checklist_items' => ['status', 'remarks', 'evidence_path'],
        'interview_panelists' => ['technical_score', 'communication_score', 'culture_score', 'recommendation', 'feedback'], 'employee_documents' => ['employee_id', 'document_category_id', 'title', 'path', 'expires_on'],
        'tickets' => ['employee_id', 'ticket_category_id', 'subject', 'description', 'priority'], 'confirmation_requests' => [], 'employee_movements' => [], 'probation_reviews' => [],
    ],

    // Nobody may create or edit these for themselves (maker-checker).
    'no_self_service' => ['employee_salaries', 'employee_salary_items', 'payroll_adjustments', 'employee_bank_accounts', 'employee_statutory_details', 'incentive_transactions', 'incentive_targets', 'leave_ledger_entries', 'asset_recoveries'],

    'settlement' => ['encashment_days_basis' => 26],

    // Extra business actions shown on a record: label, permission, statuses in which it is offered, form fields.
    'record_actions' => [
        'employees.create_login' => ['Create login', 'employees.create', null, ['email' => 'string', 'role' => 'role']],
        'loans.disburse' => ['Mark disbursed', 'loans.verify', ['approved'], []],
        'loans.prepay' => ['Record early repayment', 'loans.verify', ['active'], ['amount' => 'money']],
        'expense_claims.pay' => ['Mark paid', 'expenses.verify', ['approved'], ['payment_reference' => 'string']],
        'expense_advances.pay' => ['Mark paid', 'expenses.verify', ['approved'], []],
        'assets.assign' => ['Assign to employee', 'assets.edit', ['available'], ['employee_id' => 'employee', 'due_back_on' => 'date', 'remarks' => 'text']],
        'asset_assignments.return' => ['Record return', 'assets.edit', null, ['return_condition' => 'string']],
        'asset_assignments.acknowledge' => ['Acknowledge receipt', 'self', null, []],
        'letters.acknowledge' => ['Acknowledge', 'self', null, []],
        'policies.publish' => ['Publish', 'policies.approve', ['draft'], []],
        'policies.new_version' => ['Create new version', 'policies.create', ['published'], []],
        'tickets.assign' => ['Assign', 'helpdesk.edit', ['open', 'in_progress', 'reopened'], ['assignee_id' => 'employee']],
        'tickets.resolve' => ['Resolve', 'helpdesk.edit', ['open', 'in_progress', 'reopened'], ['resolution' => 'text']],
        'tickets.close' => ['Confirm closure', 'self', ['resolved'], ['rating' => 'integer']],
        'tickets.reopen' => ['Reopen', 'self', ['resolved', 'closed'], []],
        'tasks.verify' => ['Verify completion', 'tasks.verify', ['completed'], []],
        'tasks.reopen' => ['Reopen', 'tasks.edit', ['completed', 'verified'], ['delay_reason' => 'text']],
        'probations.schedule' => ['Schedule 30/60/90 reviews', 'probation.edit', ['active', 'extended'], []],
        'employee_documents.verify' => ['Verify document', 'documents.verify', null, []],
        'job_offers.accept' => ['Candidate accepted: create employee', 'recruitment.edit', ['approved'], []],
        'attendance_punches.accept' => ['Accept punch', 'attendance.approve', ['pending'], []],
        'attendance_punches.refuse' => ['Reject punch', 'attendance.reject', ['pending'], ['remarks' => 'text']],
        'statutory_rules.verify' => ['Confirm against official source', 'compliance.verify', null, []],
        'resignations.settle' => ['Prepare full & final settlement', 'payroll.create', ['approved'], []],
        'settlements.pay' => ['Mark paid and close exit', 'payroll.verify', ['approved'], []],
        'incentive_payouts.recover' => ['Record recovery', 'incentives.verify', ['approved', 'paid'], ['amount' => 'money']],
        'appraisals.acknowledge' => ['Acknowledge', 'self', ['approved'], []],
        'compliance_filings.file' => ['Mark filed', 'compliance.edit', ['pending', 'overdue'], ['challan_number' => 'string', 'amount' => 'money']],
        'workflow_definitions.new_version' => ['Create new version', 'workflow.edit', null, []],
        'biometric_devices.rotate_key' => ['Issue device key', 'integrations.edit', null, []],
    ],

    // request type => [table, label, default approval chain, final processing role]
    'workflows' => [
        'leave' => ['leave_requests', 'Leave', [['reporting_manager']], 'hr_admin'],
        'attendance' => ['attendance_regularizations', 'Attendance correction', [['reporting_manager']], 'hr_admin'],
        'outdoor_duty' => ['outdoor_duties', 'Outdoor duty / WFH', [['reporting_manager']], null],
        'shift_change' => ['shift_change_requests', 'Shift change', [['reporting_manager']], 'hr_admin'],
        'expense' => ['expense_claims', 'Expense', [['reporting_manager']], 'finance_admin'],
        'expense_advance' => ['expense_advances', 'Expense advance', [['reporting_manager']], 'finance_admin'],
        'travel' => ['travel_requests', 'Travel', [['reporting_manager']], null],
        'manpower' => ['manpower_requisitions', 'Manpower request', [['department_head'], ['management']], 'hr_admin'],
        'offer' => ['job_offers', 'Recruitment offer', [['management']], 'hr_admin'],
        'confirmation' => ['confirmation_requests', 'Probation confirmation', [['department_head']], 'hr_admin'],
        'appraisal' => ['appraisals', 'Appraisal', [['department_head'], ['management']], 'hr_admin'],
        'incentive' => ['incentive_payouts', 'Incentive', [['department_head'], ['management']], 'finance_admin'],
        'asset' => ['asset_requests', 'Asset request', [['reporting_manager']], 'it_admin'],
        'movement' => ['employee_movements', 'Transfer / promotion', [['department_head'], ['management']], 'hr_admin'],
        'resignation' => ['resignations', 'Resignation', [['reporting_manager'], ['department_head'], ['management']], 'hr_admin'],
        'payroll' => ['payroll_periods', 'Payroll', [['role', 'finance_admin'], ['management']], 'finance_admin'],
        'payroll_adjustment' => ['payroll_adjustments', 'Payroll adjustment', [['role', 'finance_admin']], null],
        'loan' => ['loans', 'Loan / salary advance', [['reporting_manager'], ['role', 'hr_admin']], 'finance_admin'],
        'training' => ['training_nominations', 'Training nomination', [['reporting_manager']], 'hr_admin'],
        'disciplinary' => ['disciplinary_cases', 'Disciplinary action', [['role', 'hr_admin'], ['management']], null],
        'settlement' => ['settlements', 'Full & final settlement', [['role', 'finance_admin'], ['management']], 'finance_admin'],
    ],
];
