# Payroll configuration

Payroll follows your settings and rate tables; it does not decide what the law is. **Have your payroll consultant check the rate tables and compare at least two months side by side with your present payroll before paying from HRMS.**

## Order of set-up

1. **Salary components and structures.** Two samples are installed, one with a KPI-linked variable part. Each component says whether it counts as wages for PF, whether it is taxable and whether it reduces with unpaid days.
2. **Statutory rate tables.** Open each, compare it with the official notification and press **Confirm against official source**. Payroll cannot be approved while a table it uses is unconfirmed.
3. **Employees.** Bank account, statutory details, state of work, and a salary with its start date. Nobody can enter their own.
4. **Policy settings > Payroll.** Days basis, overtime rate, cut-off day, pay day, attendance lock required.

## Installed rate tables

| Table | Values | Status |
|---|---|---|
| PF | 12% + 12%; ceiling ₹15,000 until 16/09/2026, ₹25,000 from 17/09/2026 (S.O. 5109(E)) | Confirm |
| Wage definition | Allowances above 50% of pay are added back, from 21/11/2025 | Confirm |
| ESIC | 0.75% + 3.25%; ceiling ₹21,000, ₹25,000 for employees with disability | Confirm |
| Income tax | New regime, FY 2026-27 slabs, standard deduction ₹75,000 | Confirm |
| Gratuity | 15/26 days per year, limit ₹20,00,000 | Confirm |
| Professional tax, labour welfare fund | Maharashtra, Gujarat, Karnataka | **Sample values only** |

A new rate is a new row with its own start date. Never edit an old row: earlier months would no longer be explainable. Haryana and other states need a row if they apply.

## Monthly run

| Step | Who | Where |
|---|---|---|
| Correct missing punches, finish approvals | Managers, HR | Live attendance, Approvals |
| Lock the month | HR or Payroll | Monthly attendance lock |
| Add one-off payments and recoveries | Payroll, approved by Finance | Payroll adjustments |
| Calculate. People left out are listed with the reason | Payroll | Payroll runs |
| Verify, as a different person from whoever calculated | Finance | Same page |
| Send for approval: Finance, then Management | | Approvals |
| Publish payslips and download the bank file | Finance | Same page |

Calculation can be repeated until approval. After approval the payslips are frozen; corrections go into the next month as adjustments.

## How amounts are made

- Payable days = days paid ÷ days in the month (or 26 or 30, by setting).
- Overtime = eligible hourly pay × multiplier. A shift's allowance is paid per day worked in that shift.
- KPI-linked variable pay = variable amount × the payout percentage of the rating band.
- Approved incentives, loan instalments and advance recoveries are added automatically.
- Each payslip keeps the days, rates and tables it used.

## Not calculated

- September 2026 PF, when the ceiling changed in mid-month. Use an adjustment.
- Income tax surcharge (above ₹50 lakh) and the old tax regime. Enter the monthly tax by hand on the employee's statutory details.
- Annual bonus: pay it as an adjustment.
- Government return files (ECR, ESIC, Form 24Q). The figures are in the reports; the portal files are not produced.
- The bank file is a general CSV. Your bank may need its own layout.
