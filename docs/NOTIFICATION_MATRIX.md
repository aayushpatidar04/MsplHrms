# Notification matrix

Wording, channels and conditions can be edited under Administration > Notification templates. Conditions accept employee fields, for example `{"branch_id": [1, 2], "hierarchy_level": [4]}`.

| Event | Category | Priority | In app | Push | E-mail | Text |
|---|---|---|---|---|---|---|
| `announcement.published` | announcements | normal | yes | yes |  | Announcement: {title} |
| `appraisal.due` | appraisal | normal | yes | yes |  | Appraisal due: {employee}: appraisal due {date}. |
| `asset.assigned` | assets | normal | yes | yes |  | Asset issued to you: {asset}. Please acknowledge receipt. |
| `asset.calibration_due` | assets | normal | yes |  |  | Calibration due: {asset}: {date} |
| `asset.return_due` | assets | normal | yes | yes |  | Asset return due: {asset} is due back on {date}. |
| `attendance.late` | attendance | low | yes |  |  | Late arrival: {employee} arrived {minutes} minutes after shift start. |
| `attendance.missing` | attendance | normal | yes | yes |  | Attendance missing: {employee}: attendance for {date} is missing or incomplete. |
| `certification.expiring` | training | normal | yes | yes |  | Certificate expiring: {name} ({employee}) expires on {date}. |
| `checklist.assigned` | onboarding | normal | yes | yes |  | Checklist item for you: {title} ({employee}) |
| `compliance.due` | compliance | high | yes |  | yes | Compliance deadline: {item} for {period} is due on {date}. |
| `document.letter` | documents | normal | yes | yes | yes | New letter: {letter} is available. |
| `engagement.anniversary` | announcements | low | yes | yes |  | Happy work anniversary, {name}!: Thank you for {years} years with us. |
| `engagement.birthday` | announcements | low | yes | yes |  | Happy birthday, {name}!: Everyone at MSPL wishes you a wonderful year. |
| `expense.paid` | expenses | normal | yes | yes |  | Expense paid: {title} has been paid. |
| `interview.scheduled` | recruitment | normal | yes | yes | yes | Interview scheduled: {round} on {date} |
| `kpi.approved` | kpi | normal | yes | yes |  | KPI approved: Your KPI for {month} is approved with a rating of {rating}. |
| `kpi.assigned` | kpi | normal | yes | yes |  | KPI targets set: Your KPI targets for {month} are ready. |
| `kpi.daily_summary` | kpi | normal | yes |  | yes | KPI entries submitted on {date}: {count} people submitted entries: {names} |
| `kpi.declined` | kpi | high | yes | yes | yes | KPI entry declined: {parameter}, {date}: {note} |
| `kpi.pending` | kpi | normal | yes | yes |  | KPI to complete: {employee}: the KPI sheet for {month} is not closed yet. |
| `payroll.payslip` | payroll | normal | yes | yes | yes | Payslip available: Your payslip for {month} is available in the app. |
| `policy.pending` | policies | normal | yes | yes |  | Policy waiting for you: Please read and accept: {title} |
| `policy.published` | policies | normal | yes | yes | yes | New policy: {title}. Please read and accept. |
| `probation.due` | probation | normal | yes | yes | yes | Probation review due: {employee}: {mark}-day review due {date}. |
| `recognition.received` | announcements | normal | yes | yes |  | You were appreciated: {title} |
| `report.ready` | reports | low | yes |  |  | Report ready: {title} |
| `task.assigned` | tasks | normal | yes | yes |  | New task: {title}, due {date} |
| `task.overdue` | tasks | high | yes | yes |  | Task overdue: {title} ({employee}) was due on {date}. |
| `ticket.assigned` | helpdesk | normal | yes | yes |  | Ticket assigned: {number}: {subject} |
| `ticket.escalated` | helpdesk | critical | yes | yes |  | Ticket overdue: {number} has passed its turnaround time. |
| `ticket.resolved` | helpdesk | normal | yes | yes |  | Ticket resolved: {number} is resolved. Please confirm. |
| `workflow.approved` | approvals | normal | yes | yes | yes | Approved: {title} |
| `workflow.clarification` | approvals | high | yes | yes | yes | Question about your request: {title}: {comments} |
| `workflow.escalated` | approvals | critical | yes | yes | yes | Escalated approval: {title} has passed its deadline. |
| `workflow.pending` | approvals | high | yes | yes | yes | Approval needed: {title} |
| `workflow.rejected` | approvals | high | yes | yes | yes | Not approved: {title}. {comments} |
| `workflow.reminder` | approvals | high | yes | yes |  | Reminder: approval waiting: {title} |
| `workflow.returned` | approvals | high | yes | yes | yes | Returned for correction: {title}. {comments} |

Check-in and check-out update dashboards over WebSockets and send no push. Salary, bank, medical and disciplinary details never appear in a message; the recipient opens the app to see them.
