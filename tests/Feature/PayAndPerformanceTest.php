<?php

namespace Tests\Feature;

use App\Domain\Attendance\AttendanceService;
use App\Domain\Kpi\KpiService;
use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Payroll\PayrollService;
use App\Domain\Payroll\Statutory;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\IncentivePayout;
use App\Models\IncentiveScheme;
use App\Models\KpiEntry;
use App\Models\KpiSheet;
use App\Models\KpiTemplate;
use App\Models\Loan;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\Resignation;
use App\Models\Settlement;
use App\Models\User;
use App\Support\Dec;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayAndPerformanceTest extends TestCase
{
    /** Marks a whole month present except the given dates. */
    private function present(Employee $e, string $month, array $absent = [], int $overtime = 0): void
    {
        foreach (app(AttendanceService::class)->employedDates($e, $month) as $d) {
            AttendanceDay::query()->create(['employee_id' => $e->id, 'work_date' => $d, 'status' => in_array($d, $absent, true) ? 'absent' : 'present', 'payable_fraction' => in_array($d, $absent, true) ? 0 : 1, 'overtime_minutes' => $d === "$month-05" ? $overtime : 0, 'is_locked' => true]);
        }
        DB::table('attendance_periods')->updateOrInsert(['company_id' => 1, 'month' => $month], ['locked_at' => now()]);
    }

    private function slip(Employee $e, string $month): array
    {
        $r = app(PayrollService::class)->compute($e->refresh(), app(PayrollService::class)->salaryOn($e->id, CarbonImmutable::parse("$month-01")->endOfMonth()->toDateString()), $month);

        return ['lines' => collect($r['lines'])->pluck('amount', 'component_code')->all()] + $r['slip'];
    }

    public function test_payslip_worked_by_hand(): void
    {
        // CTC 6,00,000: monthly 50,000; basic 25,000; HRA 10,000; employer reserve 13% of basic 3,250; special 11,750; gross 46,750.
        $e = $this->person()->employee;
        $this->salary($e, '600000');
        $this->present($e, '2026-11', ['2026-11-10', '2026-11-11', '2026-11-12']);
        $s = $this->slip($e, '2026-11');
        // 27 of 30 days: basic 22,500; HRA 9,000; special 10,575; gross 42,075.
        $this->assertSame(['22500.00', '9000.00', '10575.00'], [$s['lines']['BASIC'], $s['lines']['HRA'], $s['lines']['SPECIAL']]);
        // Basic is more than half of pay, so nothing is added back. PF 12% of 22,500 = 2,700 (new 25,000 ceiling not reached).
        $this->assertSame('2700.00', $s['lines']['PF']);
        // Employer 2,700 = pension 8.33% (1,874) + PF 826.
        $this->assertSame(['1874.00', '826.00'], [$s['lines']['EPS_ER'], $s['lines']['PF_ER']]);
        $this->assertArrayNotHasKey('ESIC', $s['lines']);
        $this->assertSame('200.00', $s['lines']['PT']);
        $this->assertSame(['42075.00', '2900.00', '39175.00', '3.00'], [$s['gross_earnings'], $s['total_deductions'], $s['net_pay'], $s['lop_days']]);
    }

    public function test_statutory_rules_follow_their_dates(): void
    {
        $st = app(Statutory::class);
        $this->assertSame('1800.00', $st->pf(Dec::of('40000'), '2026-08-31', false)['employee']);
        $this->assertSame('3000.00', $st->pf(Dec::of('40000'), '2026-10-31', false)['employee']);
        $this->assertSame('4800.00', $st->pf(Dec::of('40000'), '2026-10-31', true)['employee']);
        // Wages 10,000 of 30,000: excluded 20,000 exceeds half by 5,000, which is added back.
        $this->assertSame('15000.00', Dec::round($st->wages(Dec::of('10000'), Dec::of('30000'), '2026-10-31')));
        $this->assertSame('10000.00', Dec::round($st->wages(Dec::of('10000'), Dec::of('30000'), '2025-10-31')));
        $this->assertSame(['employee' => '151.00', 'employer' => '652.00'], $st->esic(Dec::of('20050'), Dec::of('20050'), '2026-10-31', false));
        $this->assertNull($st->esic(Dec::of('21001'), Dec::of('21001'), '2026-10-31', false));
        $this->assertNotNull($st->esic(Dec::of('24000'), Dec::of('24000'), '2026-10-31', true));
        $this->assertSame('300.00', $st->professionalTax(Dec::of('30000'), 'Maharashtra', 'male', '2027-02-28'));
        $this->assertSame('0.00', $st->professionalTax(Dec::of('24000'), 'Maharashtra', 'female', '2027-01-31'));
        $this->assertSame('200.00', $st->professionalTax(Dec::of('12000'), 'Gujarat', 'male', '2027-01-31'));
        $this->assertSame(['employee' => '25.00', 'employer' => '75.00'], $st->lwf('Maharashtra', '2026-12-31'));
        $this->assertSame('0.00', $st->lwf('Maharashtra', '2026-11-30')['employee']);
    }

    #[DataProvider('taxes')]
    public function test_income_tax_new_regime(string $salary, string $tax): void
    {
        $this->assertSame($tax, app(Statutory::class)->annualTax(Dec::of($salary), '2026-12-31'));
    }

    public static function taxes(): array
    {
        return [['1275000', '0.00'], ['1300000', '26000.00'], ['1575000', '109200.00'], ['2475000', '312000.00'], ['3075000', '499200.00']];
    }

    public function test_gratuity(): void
    {
        $st = app(Statutory::class);
        $this->assertSame('0.00', $st->gratuity(Dec::of('26000'), 59, '2026-12-01'));
        $this->assertSame('75000.00', $st->gratuity(Dec::of('26000'), 60, '2026-12-01'));
        $this->assertSame('90000.00', $st->gratuity(Dec::of('26000'), 66, '2026-12-01'));
        $this->assertSame('15000.00', $st->gratuity(Dec::of('26000'), 12, '2026-12-01', true));
        $this->assertSame('2000000.00', $st->gratuity(Dec::of('300000'), 240, '2026-12-01'));
    }

    public function test_mid_month_joiner_and_overtime(): void
    {
        $e = $this->person('executive', null, ['joining_date' => '2026-11-16'])->employee;
        $this->salary($e, '600000', statutory: ['pf_applicable' => false, 'pt_applicable' => false]);
        $this->present($e, '2026-11');
        $this->assertSame(['12500.00', '15.00', '0.00'], [$this->slip($e, '2026-11')['lines']['BASIC'], $this->slip($e, '2026-11')['payable_days'], $this->slip($e, '2026-11')['lop_days']]);
        $f = $this->person()->employee;
        $this->salary($f, '600000');
        $this->present($f, '2026-11', [], 120);
        // 2 hours x (25,000 / (30 x 8)) x 2
        $this->assertSame('416.67', $this->slip($f, '2026-11')['lines']['OVERTIME']);
        AttendanceDay::query()->where('employee_id', $f->id)->whereIn('work_date', ['2026-11-03', '2026-11-04'])->update(['shift_id' => $this->id('shifts', 'NGT')]);
        $this->assertSame('300.00', $this->slip($f, '2026-11')['lines']['SHIFT_ALLOWANCE']);
    }

    private function kpiSheet(User $u, string $month, array $values): KpiSheet
    {
        $t = KpiTemplate::query()->with('items')->where('name', 'Sales Executive (standard)')->firstOrFail();
        app(KpiService::class)->assign($t, [$u->employee_id], $month, $t->items->mapWithKeys(fn ($i) => [$i->id => ['target' => '100', 'weightage' => $i->weightage]])->all());
        $sheet = KpiSheet::query()->where(['employee_id' => $u->employee_id, 'month' => $month])->firstOrFail();
        foreach ($sheet->lines()->orderBy('sequence')->get() as $n => $line) {
            KpiEntry::query()->create(['kpi_sheet_line_id' => $line->id, 'day' => 5, 'entry_date' => "$month-05", 'value' => (string) $values[$n], 'status' => 'approved']);
        }

        return app(KpiService::class)->recalculate($sheet)->refresh();
    }

    public function test_kpi_daily_entry_approval_decline_and_payout_reach_payroll(): void
    {
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00', 'Asia/Kolkata'));
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $this->salary($u->employee, '600000', 'Standard with KPI variable pay');
        $t = KpiTemplate::query()->with('items')->where('name', 'Sales Executive (standard)')->firstOrFail();
        $values = $t->items->mapWithKeys(fn ($i) => [$i->id => ['target' => '100', 'weightage' => $i->weightage]])->all();
        $this->actingAs($m)->post('/kpi/assign', ['kpi_template_id' => $t->id, 'employees' => [$u->employee_id], 'month' => '2026-11', 'values' => $values])->assertSessionHasNoErrors();
        $sheet = KpiSheet::query()->firstOrFail();
        $lines = $sheet->lines()->orderBy('sequence')->pluck('id');
        $entries = [$lines[0] => ['value' => '90', 'files' => [UploadedFile::fake()->create('invoice.pdf', 30, 'application/pdf')]], $lines[1] => ['value' => '100'], $lines[2] => ['value' => '100'], $lines[3] => ['value' => '20']];
        $this->actingAs($u)->post('/kpi/entries', ['date' => '2026-11-05', 'entries' => $entries])->assertSessionHasNoErrors();
        $this->post('/kpi/entries', ['date' => '2026-11-06', 'entries' => [$lines[0] => ['value' => '1']]])->assertSessionHasErrors('date');
        $this->assertSame('0.00', $sheet->refresh()->total_score);
        $ids = KpiEntry::query()->orderBy('id')->pluck('id')->all();
        $this->post('/kpi/review', ['ids' => $ids, 'approve' => true])->assertForbidden();
        $this->actingAs($m)->post('/kpi/review', ['ids' => [$ids[0], $ids[1], $ids[2]], 'approve' => true])->assertSessionHasNoErrors();
        $this->post('/kpi/review', ['ids' => [$ids[3]], 'approve' => false])->assertSessionHasErrors('note');
        $this->post('/kpi/review', ['ids' => [$ids[3]], 'approve' => false, 'note' => 'Attach the order copies'])->assertSessionHasNoErrors();
        // 40.5 + 20 + 20 = 80.5, rating 3.99 as in the old software.
        $this->assertSame(['80.50', '3.99'], [$sheet->refresh()->total_score, $sheet->rating]);
        $this->assertDatabaseHas('hrms_notifications', ['user_id' => $u->id, 'event' => 'kpi.declined']);
        $this->present($u->employee, '2026-11');
        $this->assertArrayNotHasKey('KPI_PAYOUT', $this->slip($u->employee, '2026-11')['lines'], 'An unapproved sheet must not pay.');
        $this->actingAs($u)->post("/kpi/sheets/$sheet->id/status", ['status' => 'approved'])->assertForbidden();
        $this->actingAs($m)->post("/kpi/sheets/$sheet->id/status", ['status' => 'approved'])->assertSessionHasNoErrors();
        // Variable base 10% of 50,000 = 5,000; 75% payout for the 80-90 band.
        $this->assertSame('3750.00', $this->slip($u->employee, '2026-11')['lines']['KPI_PAYOUT']);
        $this->actingAs($u)->post('/kpi/entries', ['date' => '2026-11-05', 'entries' => [$lines[0] => ['value' => '999']]])->assertSessionHasErrors();
        $this->get("/kpi/sheets/$sheet->id/export")->assertOk();
    }

    public function test_weightage_must_be_exactly_100(): void
    {
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $t = KpiTemplate::query()->with('items')->firstOrFail();
        $this->actingAs($m)->post('/kpi/assign', ['kpi_template_id' => $t->id, 'employees' => [$u->employee_id], 'month' => '2026-11', 'values' => $t->items->mapWithKeys(fn ($i) => [$i->id => ['target' => '1', 'weightage' => '20']])->all()])->assertSessionHasErrors('weightage');
    }

    public function test_incentive_eligibility_collection_and_kpi_gate(): void
    {
        $u = $this->person();
        $scheme = IncentiveScheme::query()->where('code', 'REV-STD')->firstOrFail();
        $scheme->update(['is_active' => true, 'min_kpi_score' => 70]);
        $add = fn (string $ref, int $revenue, int $collected) => DB::table('incentive_transactions')->insert(['employee_id' => $u->employee_id, 'incentive_scheme_id' => $scheme->id, 'month' => '2026-11', 'reference' => $ref, 'revenue' => $revenue, 'collected' => $collected, 'transaction_date' => '2026-11-10', 'source' => 'manual']);
        DB::table('incentive_targets')->insert(['employee_id' => $u->employee_id, 'incentive_scheme_id' => $scheme->id, 'month' => '2026-11', 'target' => 2000000]);
        $add('INV-1', 1200000, 1200000);
        $add('INV-2', 600000, 100000);
        $hr = $this->person('hr_admin');
        $run = fn () => $this->actingAs($hr)->post('/incentives/run', ['incentive_scheme_id' => $scheme->id, 'month' => '2026-11'])->assertSessionHasNoErrors();
        $run();
        $p = IncentivePayout::query()->firstOrFail();
        $this->assertStringContainsString('KPI score', $p->ineligible_reason);
        $sheet = $this->kpiSheet($u, '2026-11', [100, 100, 100, 100]);
        $sheet->update(['status' => 'approved']);
        $run();
        $p->refresh();
        // 90% of target; only INV-1 is collected: 12,00,000 at 0.50%.
        $this->assertSame([null, '90.00', '1200000.00', '6000.00'], [$p->ineligible_reason, $p->achievement_percent, $p->eligible_value, $p->payable_amount]);
        $this->assertSame('600000.00', $p->breakdown['held_for_collection']);
    }

    public function test_full_payroll_run_with_maker_checker_loan_and_publication(): void
    {
        $this->person('management');
        $maker = $this->person('payroll_admin');
        $checker = $this->person('finance_admin');
        $this->person('finance_admin');
        $u = $this->person('executive', $this->person('functional_manager')->employee);
        foreach (User::query()->with('employee')->get() as $x) {
            $this->salary($x->employee, '600000');
            $this->present($x->employee, '2026-11');
        }
        $loan = Loan::query()->create(['employee_id' => $u->employee_id, 'loan_type_id' => $this->id('loan_types', 'ADV'), 'amount' => '10000', 'instalments' => 3, 'start_month' => '2026-11', 'purpose' => 'x', 'status' => 'approved']);
        $this->actingAs($checker)->post("/r/loans/$loan->id/actions/disburse")->assertSessionHasNoErrors();
        $this->assertSame(['3333.00', '3333.00', '3334.00'], $loan->instalments()->getQuery()->orderBy('number')->pluck('amount')->all());

        $this->actingAs($maker)->post('/payroll', ['company_id' => 1, 'month' => '2026-11'])->assertRedirect();
        $period = PayrollPeriod::query()->firstOrFail();
        DB::table('attendance_periods')->update(['locked_at' => null]);
        $this->post("/payroll/$period->id/calculate")->assertSessionHasErrors();
        DB::table('attendance_periods')->update(['locked_at' => now()]);
        $this->post("/payroll/$period->id/calculate")->assertSessionHasNoErrors();
        $this->assertSame(6, Payslip::query()->count());
        $slip = Payslip::query()->where('employee_id', $u->employee_id)->firstOrFail();
        $this->assertSame('3333.00', $slip->lines()->where('component_code', 'LOAN')->value('amount'));
        $this->post("/payroll/$period->id/verify")->assertSessionHasErrors();
        $this->actingAs($checker)->post("/payroll/$period->id/verify")->assertSessionHasNoErrors();
        $this->actingAs($maker)->post("/payroll/$period->id/submit")->assertSessionHasErrors();
        DB::table('statutory_rules')->update(['verified_at' => now()]);
        $this->post("/payroll/$period->id/submit")->assertSessionHasNoErrors();
        $this->assertSame('completed', $this->approveAll('payroll_periods', $period->id)->status);
        $this->assertSame('locked', $period->refresh()->status);
        $this->assertSame('6667.00', $loan->refresh()->outstanding);
        $this->actingAs($maker)->post("/payroll/$period->id/calculate")->assertSessionHasErrors();
        $this->actingAs($u)->get("/payslips/$slip->id")->assertNotFound();
        $this->actingAs($checker)->post("/payroll/$period->id/publish")->assertSessionHasNoErrors();
        $this->actingAs($u)->get("/payslips/$slip->id")->assertOk();
        $this->assertStringStartsWith('%PDF', $this->get("/payslips/$slip->id/pdf")->assertOk()->getContent());
        $this->assertStringNotContainsString($slip->net_pay, DB::table('hrms_notifications')->pluck('body')->implode(' '));
        $this->actingAs($checker)->get("/payroll/$period->id/bank-file")->assertOk();
        $this->expectException(\LogicException::class);
        $slip->refresh()->update(['net_pay' => 1]);
    }

    public function test_salary_revision_is_effective_dated(): void
    {
        $e = $this->person()->employee;
        $this->salary($e, '600000');
        app(LifecycleService::class)->reviseSalary($e, '720000', '2026-10-01', 'Increment');
        $p = app(PayrollService::class);
        $this->assertSame(['600000.00', '720000.00'], [$p->salaryOn($e->id, '2026-09-30')->annual_ctc, $p->salaryOn($e->id, '2026-10-31')->annual_ctc]);
        $this->assertSame('2026-09-30', $p->salaryOn($e->id, '2026-09-30')->effective_to->toDateString());
    }

    public function test_expense_limits_duplicates_and_advance_settlement(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', 'Asia/Kolkata'));
        $fin = $this->person('finance_admin');
        $u = $this->person('executive', $this->person('functional_manager')->employee);
        DB::table('expense_advances')->insert(['employee_id' => $u->employee_id, 'amount' => 300, 'purpose' => 'x', 'status' => 'approved', 'paid_at' => now()]);
        DB::table('expense_limits')->insert(['expense_category_id' => $this->id('expense_categories', 'CONV'), 'per_claim_limit' => 1000]);
        $claim = function (array $items) use ($u) {
            $this->actingAs($u)->post('/r/expense_claims', ['title' => 'Visit', 'claim_date' => '2026-11-20'])->assertSessionHasNoErrors();
            $id = DB::table('expense_claims')->max('id');
            foreach ($items as $i) {
                $this->post('/r/expense_items', ['expense_claim_id' => $id, 'expense_date' => '2026-11-18', 'description' => 'x'] + $i)->assertSessionHasNoErrors();
            }

            return $id;
        };
        $id = $claim([['expense_category_id' => $this->id('expense_categories', 'KM2'), 'kilometres' => '37.5'], ['expense_category_id' => $this->id('expense_categories', 'CONV'), 'amount' => '250']]);
        $this->post("/r/expense_claims/$id/submit")->assertSessionHasNoErrors();
        $this->approveAll('expense_claims', $id);
        $this->assertDatabaseHas('expense_claims', ['id' => $id, 'total_amount' => 400, 'advance_adjusted' => 300, 'payment_status' => 'unpaid']);
        $this->post('/r/expense_claims/'.$claim([['expense_category_id' => $this->id('expense_categories', 'CONV'), 'amount' => '250']]).'/submit')->assertSessionHasErrors();
        $this->post('/r/expense_claims/'.$claim([['expense_category_id' => $this->id('expense_categories', 'CONV'), 'amount' => '1500']]).'/submit')->assertSessionHasErrors();
        $this->post('/r/expense_claims/'.$claim([['expense_category_id' => $this->id('expense_categories', 'HTL'), 'amount' => '900']]).'/submit')->assertSessionHasErrors();
        $this->actingAs($u)->post("/r/expense_claims/$id/actions/pay")->assertForbidden();
        $this->actingAs($fin)->post("/r/expense_claims/$id/actions/pay", ['payment_reference' => 'NEFT1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('expense_claims', ['id' => $id, 'payment_status' => 'paid']);
    }

    public function test_hire_to_exit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00', 'Asia/Kolkata'));
        $this->person('management');
        $hr = $this->person('hr_admin');
        $this->person('finance_admin');
        $this->person('it_admin');
        $head = $this->person('department_head');
        DB::table('departments')->where('code', 'SAL')->update(['head_employee_id' => $head->employee_id]);
        $this->actingAs($head)->post('/r/manpower_requisitions', ['company_id' => 1, 'branch_id' => $this->branch('MUM'), 'department_id' => $this->dept('SAL'), 'designation_id' => $this->id('designations', 'SEX'), 'positions' => 1, 'budget_annual_ctc' => '500000', 'justification' => 'Growth'])->assertSessionHasNoErrors();
        $req = DB::table('manpower_requisitions')->value('id');
        $this->post("/r/manpower_requisitions/$req/submit")->assertSessionHasNoErrors();
        $this->approveAll('manpower_requisitions', $req);
        $vacancy = DB::table('vacancies')->first();
        $this->assertSame('Sales Executive', $vacancy->title);
        $this->actingAs($hr)->post('/r/candidates', ['first_name' => 'Asha', 'last_name' => 'Verma', 'phone' => '9000000000', 'email' => 'asha@example.com'])->assertSessionHasNoErrors();
        $this->post('/r/job_applications', ['vacancy_id' => $vacancy->id, 'candidate_id' => DB::table('candidates')->value('id'), 'applied_on' => '2026-11-02'])->assertSessionHasNoErrors();
        $this->post('/r/job_offers', ['job_application_id' => DB::table('job_applications')->value('id'), 'annual_ctc' => '480000', 'joining_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $offer = DB::table('job_offers')->value('id');
        $this->post("/r/job_offers/$offer/submit")->assertSessionHasNoErrors();
        $this->approveAll('job_offers', $offer);
        $this->assertDatabaseHas('letters', ['job_offer_id' => $offer]);
        $this->actingAs($hr)->post("/r/job_offers/$offer/actions/accept")->assertSessionHasNoErrors();
        $e = Employee::query()->where('first_name', 'Asha')->firstOrFail();
        $this->assertSame(['pre_joining', 'MSPL0001'], [$e->status, $e->employee_code]);
        $this->assertDatabaseHas('checklists', ['employee_id' => $e->id, 'type' => 'onboarding']);
        $this->assertDatabaseHas('employee_salaries', ['employee_id' => $e->id, 'annual_ctc' => 480000]);

        $this->post("/r/employees/$e->id/actions/create_login", ['email' => 'asha@msplgroup.test', 'role' => 'executive'])->assertSessionHasNoErrors();
        $this->put("/r/employees/$e->id", ['status' => 'probation'])->assertSessionHasNoErrors();
        app(LifecycleService::class)->startProbation($e->refresh());
        $this->assertSame([30, 60, 90], DB::table('probation_reviews')->orderBy('day_mark')->pluck('day_mark')->all());
        DB::table('employee_statutory_details')->insert(['employee_id' => $e->id, 'pf_applicable' => 1]);

        // Transfer to Ahmedabad on a future date is applied by the scheduler on that day.
        $this->post('/r/employee_movements', ['employee_id' => $e->id, 'type' => 'transfer', 'effective_date' => '2027-01-01', 'to_branch_id' => $this->branch('AMD'), 'reason' => 'Need'])->assertSessionHasNoErrors();
        $mv = DB::table('employee_movements')->value('id');
        $this->post("/r/employee_movements/$mv/submit")->assertSessionHasNoErrors();
        $this->approveAll('employee_movements', $mv);
        $this->assertSame($this->branch('MUM'), $e->refresh()->branch_id);
        $this->travelTo(CarbonImmutable::parse('2027-01-01 12:00', 'Asia/Kolkata'));
        $this->artisan('hrms:daily')->assertSuccessful()->doesntExpectOutputToContain('SQLSTATE');
        $this->assertSame($this->branch('AMD'), $e->refresh()->branch_id);
        $this->assertSame(2, DB::table('employee_assignments')->where('employee_id', $e->id)->count());

        $login = User::query()->where('employee_id', $e->id)->firstOrFail();
        $this->actingAs($login)->post('/r/resignations', ['submitted_on' => '2027-01-01', 'reason' => 'Personal', 'requested_last_day' => '2027-01-20'])->assertSessionHasNoErrors()->assertRedirect();
        $r = Resignation::query()->firstOrFail();
        $this->post("/r/resignations/$r->id/submit")->assertSessionHasNoErrors();
        $this->approveAll('resignations', $r->id);
        $this->assertSame(['notice_period', '2027-01-20'], [$e->refresh()->status, $e->last_working_day->toDateString()]);
        $this->travelTo(CarbonImmutable::parse('2027-01-21 12:00', 'Asia/Kolkata'));
        $this->actingAs($hr)->post("/r/resignations/$r->id/actions/settle")->assertSessionHasNoErrors();
        $s = Settlement::query()->firstOrFail();
        $this->assertNotNull($s->lines()->where('name', 'Notice period shortfall')->first());
        $this->post("/r/settlements/$s->id/submit")->assertSessionHasNoErrors();
        $this->approveAll('settlements', $s->id);
        $fin = User::role('finance_admin')->first();
        $this->actingAs($fin)->post("/r/settlements/$s->id/actions/pay")->assertSessionHasErrors();
        DB::table('checklists')->where('employee_id', $e->id)->update(['status' => 'completed']);
        $this->post("/r/settlements/$s->id/actions/pay")->assertSessionHasNoErrors();
        $this->assertSame('resigned', $e->refresh()->status);
        $this->assertFalse($login->refresh()->is_active);
        $this->assertDatabaseHas('letters', ['employee_id' => $e->id, 'subject' => 'Relieving letter']);
    }

    public function test_confirmation_and_appraisal_use_kpi_history(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'Asia/Kolkata'));
        $this->person('management');
        $hr = $this->person('hr_admin');
        $m = $this->person('functional_manager');
        $u = $this->person('executive', $m->employee);
        $this->salary($u->employee, '600000');
        $this->kpiSheet($u, '2026-11', [100, 100, 100, 100]);
        $this->kpiSheet($u, '2026-12', [100, 100, 0, 0]);
        $cycle = DB::table('appraisal_cycles')->insertGetId(['company_id' => 1, 'name' => 'FY27', 'from_month' => '2026-10', 'to_month' => '2026-12', 'kpi_weight' => 70, 'competency_weight' => 30, 'due_date' => '2027-01-31', 'status' => 'draft']);
        $this->actingAs($hr)->post("/admin/appraisal-cycles/$cycle/open")->assertSessionHasNoErrors();
        $a = DB::table('appraisals')->where('employee_id', $u->employee_id)->first();
        $this->assertSame('82.50', $a->kpi_average_score);
        DB::table('appraisal_scores')->insert(['appraisal_id' => $a->id, 'competency_id' => DB::table('competencies')->value('id'), 'manager_score' => 4]);
        $this->actingAs($m)->put("/r/appraisals/$a->id", ['manager_comments' => 'Good', 'increment_percent' => '10'])->assertSessionHasNoErrors();
        // 82.5 x 70% + 80 x 30%
        $this->assertSame('81.75', DB::table('appraisals')->where('id', $a->id)->value('final_score'));
        $this->post("/r/appraisals/$a->id/submit")->assertSessionHasNoErrors();
        $this->approveAll('appraisals', $a->id);
        $this->assertDatabaseHas('employee_salaries', ['employee_id' => $u->employee_id, 'annual_ctc' => 660000]);
    }
}
