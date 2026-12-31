# Admin manual

## Moving from the KPI software

The import copies; it never changes the KPI software. Rehearse first, then do the final run.

### Rehearsal

1. In phpMyAdmin export the KPI database as SQL. Copy the file and the folder `public/Proof` to the server.
2. Check `config/legacy_kpi.php`: which old branch, department and role becomes which in HRMS.
3. ```bash
   php artisan kpi:import --sql=/path/msplkpi.sql --proof=/path/Proof
   ```
4. Read the messages. With the data supplied, 17 people had no department and 17 had no manager. Fix those in the KPI software or afterwards in HRMS.
5. Compare ten people's months with the old screens.

You can repeat this as often as you like. Nothing is duplicated.

### Cut-over day

1. Tell everyone, then put the KPI website into read-only or maintenance mode.
2. Export again, and run the same command with `--final`. Later imports are then refused, so they cannot overwrite new entries.
3. People sign in to HRMS with their old password.
4. Delete the export and the `kpi_staging` database. Keep one encrypted copy of the old database.
5. Keep the old site closed. After three months, delete it.

**Roles after import:** old Admin becomes Management, Branch Manager becomes Department Head, Service Manager and Manager become Functional Manager, everyone else Executive. Employee codes are created as KPI plus the old number: replace them with your real codes.

Ask everyone to choose a new password after cut-over, because the old site allowed anyone to reset one.

## First set-up

Administration > **Set-up guide** shows the steps and what is still open. The branches, departments, leave quotas, shifts and approval chains that came installed are starting values: check each one. Faridabad was added because your KPI data uses it.

Most lists have **Import**: download the template and fill it in. If any row has a problem, nothing is imported and the rows are named.

## People and access

- **New employee:** People > Employees > New, then the action **Create login**. They receive an e-mail to set a password.
- **Change of manager:** add a new Reporting line with its start date. Do not overwrite the old one.
- **Role and reach** are both set under Users & access. The role says what a person may do, the reach says for whom. A department head sees the department; to see a second branch, add reach.
- **Temporary permission:** gives access until a date and then ends.
- **Lost authenticator phone:** Users & access > the person > Reset two-step sign-in. Check who is asking first.

## Policies without code

| To change | Go to |
|---|---|
| Location or selfie required, late marks, offline limit | Policy settings > Attendance |
| Quota, monthly credit, carry forward | Leave policies |
| Days allowed for late KPI entry, proof required | Policy settings > KPI |
| Who approves, deadlines, escalation | Approval workflows > Create new version |
| Wording and channels of notifications | Notification templates |
| Rating bands and payout percentages | Rating & payout schemes |

Every setting can differ by company or branch. Changes to policy settings are recorded in the audit log.

The payout percentage for each rating band (0, 0, 50, 75, 90, 100) is a suggestion. Management must decide it before variable pay is used.

## Regular work

| When | What |
|---|---|
| Daily | Live attendance; offline punches to verify; overdue approvals |
| Monthly | Finish KPI reviews and lock sheets; lock attendance; payroll; compliance calendar |
| Quarterly | Review access; rehearse a restore |
| Yearly | Holidays, leave policies, tax table, KPI templates, appraisal cycle |

Disciplinary cases never move by themselves: a person must record each decision.

## When something looks wrong

| Problem | Look at |
|---|---|
| Someone cannot see a record | Their role, then their reach, both under Users & access |
| No approver found | Reporting line and department head; HR receives it meanwhile |
| Notification did not arrive | Delivery attempts, then `php artisan hrms:health` |
| Wrong attendance day | The punches of that day, the shift and the holiday list. Correct through a request, never in the database |
| Who changed something | Audit log |
