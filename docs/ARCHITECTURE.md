# Architecture

A modular monolith: one Laravel application, one database, clear folders per business area. Web pages, API and background jobs all call the same domain services, so a rule exists once.

```
Browser (Vue/Inertia)  ─┐
Mobile app (Flutter)   ─┼─ Controllers ─ Domain services ─ MariaDB
Devices, SAP, CRM ...  ─┘                      │
                                     outbox_events (same transaction)
                                               │  Horizon
                      in-app + live (Reverb) ──┼── push (Firebase) ── e-mail
```

## Main ideas

**Records from configuration.** `config/hrms_schema.php` describes the tables and `config/hrms_resources.php` how each of the 138 record types is listed, filtered, edited and approved. `Domain/Resources` turns that into web forms, API endpoints, Excel import and export. To add a field: write a migration, add the column to both files and the model, then run `php artisan hrms:docs`.

**Two separate access questions.** A *role* says what you may do (`leave.approve`). A *data scope* says for whom (self, team, department, branch, company). `Domain/Security/DataScope` applies the second to every query, and protected fields such as salary and bank need a third permission. See `PERMISSION_MATRIX.md`.

**Approvals are data.** `WorkflowEngine` reads versioned definitions from the database. A request keeps the version it started with. What happens at the end (debit leave, freeze payslips) lives in `Domain/Effects`, runs in the same transaction and runs once.

**Events cannot be lost.** A business change and its event are saved in one transaction. Horizon relays the event to in-app, push and e-mail; `hrms:chase` sweeps up anything left behind. Every step is safe to repeat.

**History by date.** Reporting lines, salaries, shifts and statutory rates have effective dates, so an old month is always calculated with the values of that month.

**Exact money.** Amounts are decimal strings through `App\Support\Dec`, never floating-point numbers.

**Time.** Stored in UTC, shown in India time. Attendance uses the server's clock; the phone's clock counts only for offline punches, which wait for verification.

## The KPI module

| KPI software | HRMS |
|---|---|
| `users` | `users` + `employees` + dated reporting lines |
| `kpi_masters`, `kpi_params` | `kpi_templates`, `kpi_template_parameters`, versioned |
| `kpi_goals` with one JSON column per month | `kpi_sheets`, `kpi_sheet_lines`, one `kpi_entries` row per day |
| Score calculated in the browser and in SQL | `Domain/Kpi/KpiScorer`, the only place |
| OTP and admin links | Laravel sign-in, two-step sign-in, permissions |

The scoring formula is the one in your current code: achievement capped at 100%, zero-target and lower-is-better parameters handled as before. KPI results feed appraisals (`appraisal_cycles`), incentives (KPI-linked schemes) and dashboards.

## Where to change common things

| Change | Place |
|---|---|
| A policy value | Administration > Policy settings, no code |
| Who approves | Administration > Approval workflows, no code |
| Statutory rate | Statutory rules, new row with its date |
| A new report | `Domain/Reports` |
| A new external system | `Domain/Integrations`, see `INTEGRATION_GUIDE.md` |
