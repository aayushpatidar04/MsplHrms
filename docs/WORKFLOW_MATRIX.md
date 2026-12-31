# Workflow matrix

Installed defaults. Each row is a versioned definition that can be changed under Administration > Approval workflows, with separate versions for a company, branch, department, designation, grade, level, amount or number of days.

| Request | Record | Approval | Final processing | Effect when complete |
|---|---|---|---|---|
| Leave | `leave_requests` | Reporting manager | HR Administrator | Balance debited, attendance updated |
| Attendance correction | `attendance_regularizations` | Reporting manager | HR Administrator | Day recalculated; raw punches unchanged |
| Outdoor duty / WFH | `outdoor_duties` | Reporting manager | none | Day marked as duty or WFH |
| Shift change | `shift_change_requests` | Reporting manager | HR Administrator | Roster updated |
| Expense | `expense_claims` | Reporting manager | Finance Administrator | Open advances settled; balance payable |
| Expense advance | `expense_advances` | Reporting manager | Finance Administrator | Ready to pay |
| Travel | `travel_requests` | Reporting manager | none | Recorded |
| Manpower request | `manpower_requisitions` | Department head, then Management | HR Administrator | Vacancy opened |
| Recruitment offer | `job_offers` | Management | HR Administrator | Offer letter issued |
| Probation confirmation | `confirmation_requests` | Department head | HR Administrator | Status, letter and salary updated, or probation extended |
| Appraisal | `appraisals` | Department head, then Management | HR Administrator | Increment applied, letter issued |
| Incentive | `incentive_payouts` | Department head, then Management | Finance Administrator | Paid through the next payroll |
| Asset request | `asset_requests` | Reporting manager | IT Administrator | Ready to issue |
| Transfer / promotion | `employee_movements` | Department head, then Management | HR Administrator | Applied on the effective date |
| Resignation | `resignations` | Reporting manager, then Department head, then Management | HR Administrator | Notice period and exit checklist started |
| Payroll | `payroll_periods` | Finance Administrator, then Management | Finance Administrator | Payslips frozen, loans and recoveries posted |
| Payroll adjustment | `payroll_adjustments` | Finance Administrator | none | Added to that month's payroll |
| Loan / salary advance | `loans` | Reporting manager, then HR Administrator | Finance Administrator | Ready to disburse |
| Training nomination | `training_nominations` | Reporting manager | HR Administrator | Seat confirmed |
| Disciplinary action | `disciplinary_cases` | HR Administrator, then Management | none | Decision recorded, letter issued |
| Full & final settlement | `settlements` | Finance Administrator, then Management | Finance Administrator | Ready to pay; exit can be completed |

## Rules that always apply

- Nobody approves their own request, including through delegation. If the approver would be the requester, or the post is vacant, the request moves up: second-level manager, department head, management, then HR.
- The first decision wins. Requests are locked while being decided.
- Reject, return and clarify need a reason. A returned request can be corrected and sent again.
- A reminder goes out at half the deadline; after the deadline the request is also given to the escalation approver.
- Requests in progress stay on the version they started with.
- KPI entries are approved per day in Review entries, not through this engine, as in the KPI software.
