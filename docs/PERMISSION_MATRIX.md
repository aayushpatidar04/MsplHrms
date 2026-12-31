# Permission matrix

Default roles as installed. System Administrators can change roles under Administration > Roles; every change is audited.

A role says **what** someone may do. **Whose** records they may do it to is set separately (reach), and confidential fields need their own permission whatever the role or level.

Letters: V view, C create, E edit, D deactivate, A approve, R reject, T return, X cancel, Y verify, L lock, U unlock, I import, P export.

| Module | Management / Director | Department Head | Functional Manager | Executive | Field Engineer | HR Administrator | Finance Administrator | Payroll Administrator | IT Administrator | Auditor | System Administrator |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Organization & Branches | VARTP | V |  |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Employee Master | VARTP | VART | VART |  |  | VCEDARTXYLUIP | VP | VP | V | VP | all |
| Roles & Permissions | VARTP |  |  |  |  |  |  |  | VCED | VP | all |
| Attendance | VARTP | VCEARTP | VCEART |  |  | VCEDARTXYLUIP | VP | VLP |  | VP | all |
| Leave | VARTP | VCEARTP | VCEART |  |  | VCEDARTXYLUIP |  | VP |  | VP | all |
| Shifts & Holidays | VARTP | VART | VART |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Field Employees | VARTP | VCEARTP | VCEART |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Recruitment | VARTP | VCART | VC |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Onboarding | VARTP |  |  |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Probation & Confirmation | VARTP | VEART | VEART |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Payroll | VARTP |  |  |  |  | VCEP | VCEARTYLUP | VCEYIP |  | VP | all |
| Expenses | VARTP | VCEARTP | VCEART |  |  | VCEP | VCEARTYLUP |  |  | VP | all |
| KPI | VARTP | VCEARTYLP | VCEARTY |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Performance Appraisal | VARTP | VCEARTP | VCEART |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Incentives | VARTP | VART | VART |  |  | VCEP | VCEARTYLUP | VP |  | VP | all |
| Tasks | VARTP | VCEARTP | VCEART |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Training & Skills | VARTP | VCEARTP | VCEART |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Documents & Letters | VARTP |  |  |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Assets | VARTP | VART | VART |  |  | VCEDARTXYLUIP | VP |  | VCED | VP | all |
| Helpdesk | VARTP | V |  |  |  | VCEDARTXYLUIP |  |  | VCED | VP | all |
| Policies | VARTP |  |  |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Disciplinary | VARTP |  |  |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Transfer & Promotion | VARTP | VCART | VCART |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Resignation & Exit | VARTP | VART | VART |  |  | VCEDARTXYLUIP | VP |  |  | VP | all |
| Manpower Planning | VARTP | V |  |  |  | VCEDARTXYLUIP | VCEP |  |  | VP | all |
| Engagement | VARTP | C | C |  |  | VCEDARTXYLUIP |  |  |  | VP | all |
| Loans & Advances | VARTP | VART | VART |  |  | VCEP | VCEARTYLUP | VP |  | VP | all |
| Statutory Compliance | VARTP |  |  |  |  | VCEDARTXYLUIP | VCEARTYLUP | VCEYIP |  | VP | all |
| Dashboards & Reports | VARTP | VP | V |  |  | VCEDARTXYLUIP | VP | VP |  | VP | all |
| Workflow & Notifications | VARTP |  |  |  |  | VCEP |  |  | VCED | VP | all |
| Integrations | VARTP |  |  |  |  |  |  |  | VCEDARTXYLUIP | VP | all |
| Settings | VARTP |  |  |  |  | VE |  |  | VCED | VP | all |
| Audit Log | VARTP |  |  |  |  |  |  |  | V | VP | all |

## Confidential fields

| Permission | Management / Director | Department Head | Functional Manager | Executive | Field Engineer | HR Administrator | Finance Administrator | Payroll Administrator | IT Administrator | Auditor | System Administrator |
|---|---|---|---|---|---|---|---|---|---|---|---|
| `field.salary` | yes |  |  |  |  | yes | yes | yes |  |  | yes |
| `field.bank` |  |  |  |  |  | yes | yes | yes |  |  | yes |
| `field.statutory` |  |  |  |  |  | yes | yes | yes |  |  | yes |
| `field.documents` | yes |  |  |  |  | yes |  |  |  |  | yes |
| `field.disciplinary` | yes |  |  |  |  | yes |  |  |  |  | yes |
| `field.grievance` |  |  |  |  |  | yes |  |  |  |  | yes |
| `field.payroll_reports` | yes |  |  |  |  | yes | yes | yes |  | yes | yes |

## What everyone can do without a role permission

People always see their own records in these lists, and can raise the ones marked with a star:

- Employees
- Emergency contacts *
- Education *
- Previous employment *
- Bank accounts
- Statutory details
- Shift change requests *
- Daily attendance
- Raw punches
- Attendance corrections *
- Outdoor duty & WFH *
- Leave requests *
- Leave balances
- Leave ledger
- Field visits *
- Interview feedback
- Onboarding & exit checklists
- Checklist items
- Employee salaries
- Travel requests *
- Expense claims *
- Expense items *
- Expense advances *
- Appraisals
- Competency scores
- Improvement plans
- Incentive targets
- Incentive transactions
- Incentive payouts
- Tasks *
- Skill matrix
- Training nominations *
- Certifications
- Employee documents *
- Issued letters
- Asset requests *
- Asset allocation
- Asset recoveries
- Tickets *
- Policy acknowledgements
- Transfers, promotions & revisions
- Resignations *
- Suggestions *
- Loans & salary advances *
