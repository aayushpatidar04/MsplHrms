<?php

namespace App\Domain\Kpi;

use App\Domain\Notifications\Outbox;
use App\Models\Employee;
use App\Models\KpiEntry;
use App\Models\KpiRatingScheme;
use App\Models\KpiSheet;
use App\Models\KpiSheetLine;
use App\Models\KpiTemplate;
use App\Models\User;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class KpiService
{
    public function __construct(private Outbox $outbox) {}

    /**
     * Assign (or re-assign) a template to employees for a month.
     *
     * @param  list<int>  $employeeIds
     * @param  array<int, array{target: ?string, weightage: string}>  $values  keyed by kpi_template_item id
     */
    public function assign(KpiTemplate $template, array $employeeIds, string $month, array $values = []): int
    {
        $items = $template->items()->orderBy('sequence')->orderBy('id')->get();
        if ($items->isEmpty()) {
            throw new BusinessRuleException('Add at least one parameter to this KPI template first.', 'KPI_EMPTY', 'kpi_template_id');
        }
        $weights = $items->map(fn ($i) => $values[$i->id]['weightage'] ?? $i->weightage);
        $total = Dec::sum($weights);
        if (! $total->isEqualTo(100)) {
            throw new BusinessRuleException("KPI weightage must total 100%. It is currently {$total}%.", 'KPI_WEIGHTAGE', 'weightage');
        }

        return DB::transaction(function () use ($template, $employeeIds, $month, $values, $items) {
            foreach (Employee::query()->with('user')->whereIn('id', $employeeIds)->get() as $employee) {
                $sheet = KpiSheet::query()->firstOrCreate(['employee_id' => $employee->id, 'kpi_template_id' => $template->id, 'month' => $month], ['department_id' => $template->department_id ?? $employee->department_id]);
                $this->assertOpen($sheet);
                foreach ($items as $item) {
                    $line = $sheet->lines()->where('kpi_parameter_id', $item->kpi_parameter_id)->where('sequence', $item->sequence)->first() ?? $sheet->lines()->make(['kpi_parameter_id' => $item->kpi_parameter_id, 'sequence' => $item->sequence]);
                    $line->fill(['target' => $values[$item->id]['target'] ?? $item->default_target, 'weightage' => $values[$item->id]['weightage'] ?? $item->weightage])->save();
                }
                $this->recalculate($sheet);
                $this->outbox->notify('kpi.assigned', [$employee->user?->id], ['month' => $this->monthLabel($month)], "/kpi?month=$month", 'kpi_sheets', $sheet->id);
            }

            return count($employeeIds);
        });
    }

    /** "Same as previous month": targets and weightage the employee had last month for this template. */
    public function previousMonthValues(KpiTemplate $template, int $employeeId, string $month): array
    {
        $previous = CarbonImmutable::parse("$month-01")->subMonth()->format('Y-m');
        $sheet = KpiSheet::query()->with('lines')->where(['employee_id' => $employeeId, 'kpi_template_id' => $template->id, 'month' => $previous])->first();

        return $sheet ? $template->items->mapWithKeys(function ($item) use ($sheet) {
            $line = $sheet->lines->firstWhere('kpi_parameter_id', $item->kpi_parameter_id);

            return [$item->id => ['target' => $line?->target ?? $item->default_target, 'weightage' => $line?->weightage ?? $item->weightage]];
        })->all() : [];
    }

    /** @param array<int, array{value: ?string, proof?: array}> $values keyed by sheet line id */
    public function submitEntries(Employee $employee, string $date, array $values): int
    {
        $day = CarbonImmutable::parse($date);
        if ($date > Clock::today()) {
            throw new BusinessRuleException('Achievement cannot be entered for a future date.', 'KPI_FUTURE_DATE', 'date');
        }
        $limit = (int) Setting::get('kpi.allow_backdated_days', $employee->company_id);
        if ($day->lt(CarbonImmutable::parse(Clock::today())->subDays($limit))) {
            throw new BusinessRuleException("Entries older than $limit days are closed.", 'KPI_TOO_OLD', 'date');
        }

        return DB::transaction(function () use ($employee, $day, $values) {
            $count = 0;
            $lines = KpiSheetLine::query()->with(['kpiSheet', 'kpiParameter'])->whereIn('id', array_keys($values))
                ->whereHas('kpiSheet', fn ($q) => $q->where('employee_id', $employee->id)->where('month', $day->format('Y-m')))->get();
            foreach ($lines as $line) {
                $this->assertOpen($line->kpiSheet);
                $value = trim((string) ($values[$line->id]['value'] ?? ''));
                if ($value === '') {
                    continue;
                }
                $proof = array_values(array_filter($values[$line->id]['proof'] ?? []));
                if ($proof === [] && Setting::get('kpi.require_proof', $employee->company_id)) {
                    throw new BusinessRuleException("Attach proof for \"{$line->kpiParameter->name}\".", 'KPI_PROOF', "entries.$line->id");
                }
                $entry = KpiEntry::query()->lockForUpdate()->firstOrNew(['kpi_sheet_line_id' => $line->id, 'day' => $day->day]);
                if ($entry->exists && $entry->status === 'approved' && $entry->value === $value && $proof === []) {
                    continue;
                }
                // Changing an approved value sends it back for approval, exactly as before.
                $entry->fill(['entry_date' => $day->toDateString(), 'value' => $value, 'proof' => $proof ?: $entry->proof, 'status' => 'pending', 'submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'decline_note' => null, 'note_seen_at' => null])->save();
                $this->recalculate($line->kpiSheet);
                $count++;
            }
            if ($count > 0) {
                $this->outbox->changed('kpi', 'kpi_sheets', $lines->first()->kpi_sheet_id, $employee->id, array_filter([$employee->reportingManager?->user?->id]));
            }

            return $count;
        });
    }

    /** @param list<int> $entryIds */
    public function review(User $reviewer, array $entryIds, bool $approve, ?string $note = null): int
    {
        if (! $approve && trim((string) $note) === '') {
            throw new BusinessRuleException('Please say why the entry is declined.', 'COMMENT_REQUIRED', 'note');
        }

        return DB::transaction(function () use ($reviewer, $entryIds, $approve, $note) {
            $entries = KpiEntry::query()->with(['kpiSheetLine.kpiSheet.employee.user', 'kpiSheetLine.kpiParameter'])->whereIn('id', $entryIds)->where('status', 'pending')->lockForUpdate()->get();
            foreach ($entries as $entry) {
                $sheet = $entry->kpiSheetLine->kpiSheet;
                $this->assertOpen($sheet);
                if ($sheet->employee_id === $reviewer->employee_id) {
                    throw new BusinessRuleException('You cannot approve your own KPI entries.', 'SELF_APPROVAL');
                }
                $entry->update(['status' => $approve ? 'approved' : 'declined', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'decline_note' => $approve ? null : $note]);
                if (! $approve) {
                    $this->outbox->notify('kpi.declined', [$sheet->employee->user?->id], ['parameter' => $entry->kpiSheetLine->kpiParameter->name, 'date' => $entry->entry_date->format('d/m/Y'), 'note' => $note], "/kpi?month=$sheet->month", 'kpi_sheets', $sheet->id);
                }
            }
            foreach ($entries->pluck('kpiSheetLine.kpiSheet')->unique('id') as $sheet) {
                $this->recalculate($sheet);
                $this->outbox->changed('kpi', 'kpi_sheets', $sheet->id, $sheet->employee_id, array_filter([$sheet->employee->user?->id]));
            }

            return $entries->count();
        });
    }

    public function recalculate(KpiSheet $sheet): KpiSheet
    {
        $sheet->load(['lines.kpiParameter', 'lines.kpiEntries', 'kpiTemplate.kpiRatingScheme.kpiRatingBands']);
        foreach ($sheet->lines as $line) {
            $approved = $line->kpiEntries->where('status', 'approved')->sortBy('day')->pluck('value')->values()->all();
            $line->update(KpiScorer::line($line->target, $line->weightage, $approved, $line->kpiParameter->aggregation, $line->kpiParameter->direction));
        }
        $result = $this->rate($sheet);
        $sheet->update(['total_score' => $result['total'], 'rating' => $result['rating']]);

        return $sheet;
    }

    /** @return array{total: string, rating: string, payout_percent: string} */
    public function rate(KpiSheet $sheet): array
    {
        $scheme = $this->schemeFor($sheet);

        return KpiScorer::sheet(
            $sheet->lines->map(fn ($l) => ['target' => $l->target, 'score' => $l->score])->all(),
            $scheme->kpiRatingBands->sortByDesc('min_score')->map->only(['min_score', 'max_score', 'rating', 'payout_percent'])->values()->all(),
            $scheme->zero_target_gives_zero,
        );
    }

    public function schemeFor(KpiSheet $sheet): KpiRatingScheme
    {
        static $default = null;
        $scheme = $sheet->kpiTemplate?->kpiRatingScheme;
        if ($scheme) {
            return $scheme;
        }
        $default = app()->runningUnitTests() ? null : $default;

        return $default ??= KpiRatingScheme::query()->with('kpiRatingBands')->where('is_default', true)->first()
            ?? throw new BusinessRuleException('Create a default KPI rating scheme first.', 'KPI_NO_SCHEME');
    }

    /** Average rating across the employee's sheets for a month, the figure the old monthly report used. */
    public function monthlyRating(int $employeeId, string $month, bool $finalOnly = false): ?string
    {
        $rows = KpiSheet::query()->where('employee_id', $employeeId)->where('month', $month)->when($finalOnly, fn ($q) => $q->whereIn('status', ['approved', 'locked']))->pluck('rating');

        return $rows->isEmpty() ? null : Dec::round(Dec::div(Dec::sum($rows), $rows->count()));
    }

    /** Payout % of the variable bonus for payroll. Only approved or locked sheets pay out. */
    public function payoutPercent(int $employeeId, string $month): ?array
    {
        $sheets = KpiSheet::query()->with(['lines', 'kpiTemplate.kpiRatingScheme.kpiRatingBands'])->where('employee_id', $employeeId)->where('month', $month)->whereIn('status', ['approved', 'locked'])->get();
        if ($sheets->isEmpty()) {
            return null;
        }
        $percents = $sheets->map(function ($sheet) {
            $scheme = $this->schemeFor($sheet);

            return Dec::of($sheet->total_score)->isLessThan($scheme->min_score_for_payout) ? '0' : $this->rate($sheet)['payout_percent'];
        });

        return ['percent' => Dec::round(Dec::div(Dec::sum($percents), $percents->count())), 'score' => Dec::round(Dec::div(Dec::sum($sheets->pluck('total_score')), $sheets->count())), 'sheets' => $sheets->modelKeys()];
    }

    public function setStatus(KpiSheet $sheet, string $status, User $user): void
    {
        $allowed = ['active' => ['submitted', 'approved'], 'submitted' => ['approved', 'active'], 'approved' => ['locked', 'active'], 'locked' => ['approved']];
        if (! in_array($status, $allowed[$sheet->status], true)) {
            throw new BusinessRuleException("A sheet cannot go from $sheet->status to $status.", 'KPI_STATUS');
        }
        if ($status !== 'submitted' && $sheet->employee_id === $user->employee_id) {
            throw new BusinessRuleException('You cannot approve your own KPI sheet.', 'SELF_APPROVAL');
        }
        if ($status === 'approved' && $sheet->status !== 'locked' && KpiEntry::query()->where('status', 'pending')->whereIn('kpi_sheet_line_id', $sheet->lines()->select('id'))->exists()) {
            throw new BusinessRuleException('Approve or decline the pending daily entries first.', 'KPI_PENDING');
        }
        $sheet->update(['status' => $status] + match ($status) {
            'approved' => ['approved_by' => $user->id, 'approved_at' => now(), 'locked_at' => null],
            'locked' => ['locked_at' => now()], default => [],
        });
        if ($status === 'approved') {
            $this->outbox->notify('kpi.approved', [$sheet->employee->user?->id], ['month' => $this->monthLabel($sheet->month), 'rating' => $sheet->rating], "/kpi?month=$sheet->month", 'kpi_sheets', $sheet->id);
        }
    }

    public function monthLabel(string $month): string
    {
        return CarbonImmutable::parse("$month-01")->format('F Y');
    }

    private function assertOpen(KpiSheet $sheet): void
    {
        if (in_array($sheet->status, ['approved', 'locked'], true)) {
            throw new BusinessRuleException('This KPI sheet is '.$sheet->status.' and can no longer be changed.', 'KPI_LOCKED');
        }
    }
}
