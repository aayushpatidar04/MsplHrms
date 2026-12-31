<?php

namespace App\Console\Commands;

use App\Domain\Lifecycle\LifecycleService;
use App\Domain\Notifications\Outbox;
use App\Domain\Resources\DomainHooks;
use App\Models\Announcement;
use App\Models\Appraisal;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Certification;
use App\Models\ChecklistItem;
use App\Models\ComplianceFiling;
use App\Models\ComplianceItem;
use App\Models\Employee;
use App\Models\KpiEntry;
use App\Models\KpiSheet;
use App\Models\Policy;
use App\Models\ProbationReview;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Clock;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class DailyDuties extends Command
{
    protected $signature = 'hrms:daily';

    protected $description = 'Reminders, due movements, compliance calendar, celebrations and the KPI entry summary.';

    public function __construct(private Outbox $outbox, private LifecycleService $lifecycle)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        foreach (['movements', 'complianceCalendar', 'complianceReminders', 'probation', 'appraisals', 'tasks', 'certificates', 'assets', 'checklists', 'policies', 'celebrations', 'kpiSummary', 'kpiPending', 'tickets'] as $duty) {
            try {
                // One failing duty must not stop the others.
                $this->line(sprintf('%-22s %d', $duty, DB::transaction(fn () => $this->{$duty}())));
            } catch (Throwable $e) {
                report($e);
                $this->error("$duty: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function hr(): array
    {
        return User::role('hr_admin')->where('is_active', true)->pluck('id')->all();
    }

    private function in(int $days): string
    {
        return Clock::now()->addDays($days)->toDateString();
    }

    private function movements(): int
    {
        return $this->lifecycle->applyDueMovements();
    }

    private function complianceCalendar(): int
    {
        $count = 0;
        $month = Clock::now()->startOfMonth();
        foreach (ComplianceItem::query()->where('is_active', true)->get() as $item) {
            $applies = match ($item->frequency) {
                'monthly' => true, 'quarterly' => in_array($month->month, [3, 6, 9, 12], true), 'half_yearly' => in_array($month->month, [6, 12], true), default => $month->month === 3,
            };
            if ($applies) {
                $due = $month->addMonths($item->due_month_offset);
                $filing = ComplianceFiling::query()->firstOrCreate(['compliance_item_id' => $item->id, 'period' => $month->format('Y-m')], ['due_date' => $due->day(min($item->due_day, $due->daysInMonth))->toDateString()]);
                $count += $filing->wasRecentlyCreated ? 1 : 0;
            }
        }
        ComplianceFiling::query()->where('status', 'pending')->where('due_date', '<', Clock::today())->update(['status' => 'overdue']);

        return $count;
    }

    private function complianceReminders(): int
    {
        $to = User::query()->where('is_active', true)->whereHas('roles', fn ($q) => $q->whereIn('name', ['hr_admin', 'finance_admin', 'payroll_admin']))->pluck('id')->all();
        $rows = ComplianceFiling::query()->with('complianceItem')->whereIn('status', ['pending', 'overdue'])->get()->filter(fn ($f) => $f->due_date->toDateString() <= $this->in($f->complianceItem->remind_days_before));
        $rows->each(fn ($f) => $this->outbox->notify('compliance.due', $to, ['item' => $f->complianceItem->name, 'period' => $f->period, 'date' => $f->due_date->format('d/m/Y')], "/r/compliance_filings/$f->id", 'compliance_filings', $f->id));

        return $rows->count();
    }

    private function probation(): int
    {
        $rows = ProbationReview::query()->with(['probation.employee', 'reviewer.user'])->whereNull('submitted_at')->whereIn('due_date', [$this->in(7), $this->in(0), $this->in(-3)])->get();
        $rows->each(fn ($r) => $this->outbox->notify('probation.due', [$r->reviewer?->user?->id, ...$this->hr()], ['employee' => $r->probation->employee->full_name, 'mark' => $r->day_mark, 'date' => $r->due_date->format('d/m/Y')], "/r/probations/$r->probation_id", 'probations', $r->probation_id));

        return $rows->count();
    }

    private function appraisals(): int
    {
        $rows = Appraisal::query()->with(['employee.user', 'employee.reportingManager.user'])->where('stage', '!=', 'completed')->whereIn('appraisal_date', [$this->in(7), $this->in(1)])->get();
        $rows->each(fn ($a) => $this->outbox->notify('appraisal.due', [$a->employee->user?->id, $a->employee->reportingManager?->user?->id], ['employee' => $a->employee->full_name, 'date' => $a->appraisal_date->format('d/m/Y')], "/r/appraisals/$a->id", 'appraisals', $a->id));

        return $rows->count();
    }

    private function tasks(): int
    {
        $rows = Task::query()->with(['owner.user', 'owner.reportingManager.user'])->whereIn('status', ['open', 'in_progress', 'reopened'])->where('due_date', '<', Clock::today())->whereNull('escalated_at')->get();
        foreach ($rows as $t) {
            $t->forceFill(['escalated_at' => now()])->save();
            $this->outbox->notify('task.overdue', [$t->owner->user?->id, $t->owner->reportingManager?->user?->id], ['title' => $t->title, 'employee' => $t->owner->full_name, 'date' => $t->due_date->format('d/m/Y')], "/r/tasks/$t->id", 'tasks', $t->id);
        }

        return $rows->count();
    }

    private function certificates(): int
    {
        $rows = Certification::query()->with(['employee.user', 'employee.reportingManager.user'])->whereIn('expires_on', [$this->in(30), $this->in(7), $this->in(0)])->get();
        $rows->each(fn ($c) => $this->outbox->notify('certification.expiring', [$c->employee->user?->id, $c->employee->reportingManager?->user?->id], ['name' => $c->name, 'employee' => $c->employee->full_name, 'date' => $c->expires_on->format('d/m/Y')], "/r/certifications/$c->id", 'certifications', $c->id));

        return $rows->count();
    }

    private function assets(): int
    {
        $admin = User::role('it_admin')->where('is_active', true)->pluck('id')->all() ?: $this->hr();
        $rows = AssetAssignment::query()->with(['asset', 'employee.user'])->whereNull('returned_on')->whereIn('due_back_on', [$this->in(3), $this->in(0), $this->in(-3)])->get();
        $rows->each(fn ($a) => $this->outbox->notify('asset.return_due', [$a->employee->user?->id, ...$admin], ['asset' => $a->asset->name, 'date' => $a->due_back_on->format('d/m/Y')], "/r/asset_assignments/$a->id", 'asset_assignments', $a->id));
        $calibration = Asset::query()->whereIn('calibration_due', [$this->in(15), $this->in(0)])->get();
        $calibration->each(fn ($a) => $this->outbox->notify('asset.calibration_due', $admin, ['asset' => $a->name, 'date' => $a->calibration_due->format('d/m/Y')], "/r/assets/$a->id", 'assets', $a->id));

        return $rows->count() + $calibration->count();
    }

    private function checklists(): int
    {
        $rows = ChecklistItem::query()->with('checklist.employee')->whereIn('status', ['pending', 'in_progress'])->whereNotNull('owner_id')->whereIn('due_date', [$this->in(1), $this->in(-1)])->whereHas('checklist', fn ($q) => $q->where('status', 'open'))->get();
        $rows->each(fn ($i) => $this->outbox->notify('checklist.assigned', [$i->owner_id], ['title' => $i->title, 'employee' => $i->checklist->employee->full_name], "/r/checklists/$i->checklist_id", 'checklists', $i->checklist_id));

        return $rows->count();
    }

    /** Weekly nudge for mandatory policies that have not been accepted. */
    private function policies(): int
    {
        if (Clock::now()->dayOfWeekIso !== 1) {
            return 0;
        }
        $count = 0;
        foreach (Policy::query()->where('status', 'published')->where('is_mandatory', true)->get() as $policy) {
            $done = DB::table('policy_acknowledgements')->where('policy_id', $policy->id)->select('employee_id');
            $ids = array_intersect(app(DomainHooks::class)->audience($policy), User::query()->whereNotIn('employee_id', $done)->pluck('id')->all());
            $this->outbox->notify('policy.pending', $ids, ['title' => $policy->title], "/policies/$policy->id", 'policies', $policy->id);
            $count += count($ids);
        }

        return $count;
    }

    private function celebrations(): int
    {
        $day = Clock::now()->format('m-d');
        $count = 0;
        foreach (Employee::query()->working()->with('user')->where(fn ($q) => $q->whereRaw("date_format(date_of_birth, '%m-%d') = ?", [$day])->orWhereRaw("date_format(joining_date, '%m-%d') = ?", [$day]))->get() as $e) {
            $birthday = $e->date_of_birth?->format('m-d') === $day;
            $years = $e->joining_date ? Clock::now()->year - $e->joining_date->year : 0;
            if (! $birthday && $years < 1) {
                continue;
            }
            $this->outbox->notify($birthday ? 'engagement.birthday' : 'engagement.anniversary', [$e->user?->id], ['name' => $e->first_name, 'years' => $years], '/');
            Announcement::query()->create(['title' => $birthday ? "Happy birthday, $e->full_name!" : "$e->full_name completes $years year".($years > 1 ? 's' : '').' with us today', 'body' => 'Please join us in congratulating them.', 'branch_ids' => [$e->branch_id], 'publish_at' => now(), 'expires_at' => now()->endOfDay()]);
            $count++;
        }

        return $count;
    }

    /** Replaces the old software's 10 AM mail: who submitted KPI entries yesterday, one message per reviewer. */
    private function kpiSummary(): int
    {
        if (! Setting::get('kpi.daily_summary_email')) {
            return 0;
        }
        $from = CarbonImmutable::parse(Clock::today(), Clock::tz())->subDay();
        $people = KpiEntry::query()->with('kpiSheetLine.kpiSheet.employee.reportingManager.user')->whereBetween('submitted_at', [$from->utc(), $from->addDay()->utc()])->get()->pluck('kpiSheetLine.kpiSheet.employee')->unique('id');
        $groups = $people->groupBy(fn ($e) => $e->reportingManager?->user?->id ?? 0)->except(0);
        foreach ($groups as $userId => $team) {
            $this->outbox->notify('kpi.daily_summary', [$userId], ['date' => $from->format('d/m/Y'), 'count' => $team->count(), 'names' => $team->map->full_name->implode(', ')], '/kpi/review');
        }

        return $groups->count();
    }

    /** From the 3rd: people whose last-month sheet still has empty or unapproved lines. */
    private function kpiPending(): int
    {
        if (! in_array(Clock::now()->day, [1, 3], true)) {
            return 0;
        }
        $month = Clock::now()->subMonth()->format('Y-m');
        $rows = KpiSheet::query()->with(['employee.user', 'employee.reportingManager.user'])->where('month', $month)->where('status', 'active')->get();
        $rows->each(fn ($s) => $this->outbox->notify('kpi.pending', [$s->employee->user?->id, $s->employee->reportingManager?->user?->id], ['employee' => $s->employee->full_name, 'month' => CarbonImmutable::parse("$month-01")->format('F Y')], "/kpi?month=$month", 'kpi_sheets', $s->id));

        return $rows->count();
    }

    private function tickets(): int
    {
        return Ticket::query()->where('status', 'resolved')->where('resolved_at', '<', now()->subDays((int) Setting::get('helpdesk.auto_close_days')))->update(['status' => 'closed', 'closed_at' => now()]);
    }
}
