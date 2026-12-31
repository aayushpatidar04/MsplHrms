<?php

namespace App\Domain\Kpi;

use App\Domain\Security\ReportingService;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\KpiParameter;
use App\Models\KpiRatingScheme;
use App\Models\KpiSheet;
use App\Models\KpiTemplate;
use App\Models\User;
use App\Support\Dec;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Copies the old KPI database into HRMS. Safe to run repeatedly: rows are matched on their old ids,
 * so the final run on cut-over day only brings across what changed. The old database is only read.
 */
class LegacyKpiImporter
{
    public array $stats = [];

    public array $warnings = [];

    private array $userMap = [];

    public function __construct(private ReportingService $reporting) {}

    public function run(ConnectionInterface $old, ?callable $progress = null): void
    {
        DB::disableQueryLog();
        $this->people($old);
        $progress && $progress('people');
        $this->masters($old);
        $progress && $progress('masters');
        $this->sheets($old, $progress);
    }

    private function people(ConnectionInterface $old): void
    {
        $company = Company::query()->where('code', config('legacy_kpi.company_code'))->firstOrFail();
        $branches = Branch::query()->where('company_id', $company->id)->pluck('id', 'code');
        $defaultDepartment = Department::query()->where('company_id', $company->id)->where('code', config('legacy_kpi.default_department'))->firstOrFail();
        $departments = [];
        foreach ($old->table('departments')->get() as $row) {
            $parent = Department::query()->where('company_id', $company->id)->where('code', config('legacy_kpi.departments')[$row->name] ?? config('legacy_kpi.default_department'))->first();
            $department = Department::query()->updateOrCreate(['legacy_id' => $row->id], ['company_id' => $company->id, 'parent_id' => $parent?->id, 'code' => 'K'.$row->id, 'name' => $row->name]);
            $departments[$row->name] = $department->id;
            if ($row->branch && $branchId = $branches[config('legacy_kpi.branches')[$row->branch] ?? ''] ?? null) {
                DB::table('department_branch')->updateOrInsert(['department_id' => $department->id, 'branch_id' => $branchId], ['updated_at' => now()]);
            }
        }
        $people = $old->table('users')->orderBy('id')->get();
        foreach ($people as $row) {
            [$role, $level] = config('legacy_kpi.roles')[$row->role] ?? [null, 4];
            [$first, $last] = array_pad(explode(' ', Str::squish($row->name), 2), 2, null);
            $employee = Employee::query()->where('legacy_id', $row->id)->first();
            if (! $employee) {
                $employee = Employee::query()->create([
                    'legacy_id' => $row->id, 'company_id' => $company->id, 'employee_code' => config('legacy_kpi.employee_code_prefix').str_pad($row->id, 4, '0', STR_PAD_LEFT),
                    'branch_id' => $branches[config('legacy_kpi.branches')[$row->branch] ?? 'MUM'] ?? $branches->first(),
                    'department_id' => $departments[$row->department] ?? $defaultDepartment->id, 'hierarchy_level' => $level,
                    'first_name' => Str::title($first), 'last_name' => $last ? Str::title($last) : null, 'work_email' => Str::lower($row->email), 'phone' => $row->phone, 'status' => 'active',
                ]);
                EmployeeAssignment::query()->create(['employee_id' => $employee->id, 'branch_id' => $employee->branch_id, 'department_id' => $employee->department_id, 'effective_from' => substr($row->created_at ?? '2023-11-01', 0, 10), 'reason' => 'Imported from KPI software']);
                if (! $row->department && $row->role !== 'Admin') {
                    $this->warnings[] = "$row->name has no department in the KPI software; placed in $defaultDepartment->name.";
                }
                $this->count('employees');
            }
            $this->userMap[$row->id] = $employee->id;
            $user = User::query()->where('legacy_id', $row->id)->first();
            if (! $user) {
                $email = Str::lower($row->email);
                if (User::query()->where('email', $email)->exists()) {
                    $this->warnings[] = "$row->name: $email already has an HRMS login; no second login was created.";

                    continue;
                }
                $user = User::query()->create(['legacy_id' => $row->id, 'name' => $employee->full_name, 'email' => $email, 'phone' => $row->phone, 'employee_id' => $employee->id, 'password' => Str::random(40), 'is_active' => $role !== null]);
                $role && $user->syncRoles([$role]);
                if ($row->role === 'Admin') {
                    $user->dataScopes()->create(['scope_type' => 'company_all']);
                }
                if ($row->role === 'Branch Manager') {
                    $user->dataScopes()->create(['scope_type' => 'branch', 'scope_id' => $employee->branch_id]);
                    if (! in_array($row->department, config('legacy_kpi.branch_wide_departments'), true)) {
                        $user->dataScopes()->create(['scope_type' => 'department', 'scope_id' => $employee->department_id]);
                    }
                    DB::table('department_branch')->updateOrInsert(['department_id' => $employee->department_id, 'branch_id' => $employee->branch_id], ['head_employee_id' => $employee->id, 'updated_at' => now()]);
                }
                $this->count('logins');
            }
            // Existing bcrypt hashes are moved as they are, so people sign in with the password they already use.
            if (password_get_info($row->password)['algoName'] === 'bcrypt' && ! $user->last_login_at) {
                DB::table('users')->where('id', $user->id)->update(['password' => $row->password]);
            }
        }
        $this->reportingLines($people);
    }

    /** Same rule the old daily e-mail used: Employee -> Manager -> Branch Manager of the same department and branch. */
    private function reportingLines($people): void
    {
        $find = fn (string $role, object $row, bool $sameDepartment = true) => $people->first(fn ($p) => $p->role === $role && $p->branch === $row->branch && $p->id !== $row->id && (! $sameDepartment || $p->department === $row->department));
        foreach ($people as $row) {
            $employee = Employee::query()->find($this->userMap[$row->id]);
            if ($employee->reporting_manager_id || in_array($row->role, ['Admin', 'User'], true)) {
                continue;
            }
            $wide = $people->first(fn ($p) => $p->role === 'Branch Manager' && $p->branch === $row->branch && in_array($p->department, config('legacy_kpi.branch_wide_departments'), true) && $p->id !== $row->id);
            $manager = match ($row->role) {
                'Employee' => $find('Manager', $row) ?? $find('Branch Manager', $row) ?? $wide,
                'Co-ordinator' => $find('Service Manager', $row, false) ?? $find('Branch Manager', $row),
                'Manager', 'Service Manager' => $find('Branch Manager', $row) ?? $wide,
                default => null,
            };
            if ($manager) {
                $this->reporting->setManager($employee, $this->userMap[$manager->id], substr($row->created_at ?? '2023-11-01', 0, 10), reason: 'Imported from KPI software');
                $this->count('reporting lines');
            } elseif ($row->role !== 'Branch Manager') {
                $this->warnings[] = "$row->name has no manager in the same department and branch; set a reporting manager.";
            }
        }
    }

    private function masters(ConnectionInterface $old): void
    {
        $scheme = KpiRatingScheme::query()->where('is_default', true)->value('id');
        foreach ($old->table('parameters')->get() as $row) {
            KpiParameter::query()->firstOrCreate(['legacy_id' => $row->id], ['name' => Str::squish($row->name)]);
        }
        $parameters = KpiParameter::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $departments = Department::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $links = $old->table('kpi_parameters')->orderBy('id')->get()->groupBy('kpi_id');
        foreach ($old->table('kpis')->get() as $row) {
            $template = KpiTemplate::query()->firstOrCreate(['legacy_id' => $row->id], ['name' => Str::squish($row->name), 'department_id' => $departments[$row->department_id] ?? null, 'kpi_rating_scheme_id' => $scheme]);
            if ($template->items()->doesntExist()) {
                foreach ($links[$row->id] ?? [] as $n => $link) {
                    $latest = $old->table('goal_records')->where('kpi_id', $row->id)->where('parameter_id', $link->parameter_id)->orderByDesc('id')->first(['goal', 'weightage']);
                    $template->items()->create(['kpi_parameter_id' => $parameters[$link->parameter_id], 'sequence' => $n + 1, 'default_target' => $latest?->goal, 'weightage' => Dec::round(KpiScorer::number($latest?->weightage) ?? 0)]);
                }
            }
            $this->count('KPI templates', $template->wasRecentlyCreated ? 1 : 0);
        }
        $this->count('KPI parameters', $parameters->count());
    }

    private function sheets(ConnectionInterface $old, ?callable $progress): void
    {
        $parameters = KpiParameter::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $templates = KpiTemplate::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $departments = Department::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $notes = $old->table('decline_notes')->orderBy('id')->get()->groupBy(fn ($n) => $n->goal_id.'-'.(int) substr($n->date, 8, 2));
        $scheme = KpiRatingScheme::query()->with('kpiRatingBands')->where('is_default', true)->firstOrFail();
        $bands = $scheme->kpiRatingBands->sortByDesc('min_score')->map->only(['min_score', 'max_score', 'rating', 'payout_percent'])->values()->all();
        $current = CarbonImmutable::now(config('hrms.timezone'))->subMonth()->format('Y-m');
        $recent = CarbonImmutable::now(config('hrms.timezone'))->subMonths((int) config('legacy_kpi.open_months'))->format('Y-m');
        // The old data holds some months as "06/2024" and others as "2024-06"; both belong to one sheet.
        $groups = $old->table('goal_records')->selectRaw('user_id, kpi_id, month')->groupBy('user_id', 'kpi_id', 'month')->get()
            ->groupBy(fn ($g) => "$g->user_id|$g->kpi_id|".$this->month($g->month))->map(fn ($g) => (object) ['user_id' => $g[0]->user_id, 'kpi_id' => $g[0]->kpi_id, 'month' => $this->month($g[0]->month), 'months' => $g->pluck('month')->all()])->values();

        foreach ($groups as $n => $group) {
            $rows = $old->table('goal_records')->where('user_id', $group->user_id)->where('kpi_id', $group->kpi_id)->whereIn('month', $group->months)->orderBy('id')->get();
            if (! isset($this->userMap[$group->user_id]) || ! isset($templates[$group->kpi_id])) {
                $this->count(! isset($this->userMap[$group->user_id]) ? 'goal rows skipped (deleted user)' : 'goal rows skipped (deleted KPI)', $rows->count());

                continue;
            }
            $month = $group->month;
            DB::transaction(function () use ($rows, $group, $month, $parameters, $templates, $departments, $notes, $bands, $current, $recent) {
                $sheet = KpiSheet::query()->firstOrNew(['employee_id' => $this->userMap[$group->user_id], 'kpi_template_id' => $templates[$group->kpi_id], 'month' => $month]);
                if ($sheet->exists && $sheet->status === 'locked') {
                    return;
                }
                $sheet->fill(['department_id' => $departments[$rows[0]->department_id] ?? null, 'source' => 'legacy'])->save();
                $lineResults = [];
                // The old table had no unique key, so some goals were saved twice. Copies are merged day by day.
                $unique = $rows->groupBy('parameter_id')->map(fn ($copies) => $this->mergeCopies($copies));
                $this->count('duplicate goal rows merged', $rows->count() - $unique->count());
                foreach ($unique->values() as $i => $row) {
                    $line = $sheet->lines()->firstOrNew(['legacy_id' => $row->id]);
                    $weight = Dec::round(KpiScorer::number($row->weightage) ?? 0);
                    $entries = [];
                    $approved = [];
                    for ($day = 1; $day <= 31; $day++) {
                        $value = trim((string) $row->{"goal_$day"});
                        if ($value === '') {
                            continue;
                        }
                        $status = ['yes' => 'approved', 'no' => 'pending', 'decline' => 'declined'][$row->{"approval_$day"}] ?? 'pending';
                        $status === 'approved' && $approved[] = $value;
                        $note = $status === 'declined' ? ($notes[$row->id.'-'.$day] ?? collect())->last() : null;
                        $entries[] = ['day' => $day, 'entry_date' => $this->dateFor($month, $day), 'value' => Str::limit($value, 250, ''), 'proof' => json_encode($this->proof($row->{"proof_$day"})), 'status' => $status,
                            'submitted_at' => $row->updated_at, 'decline_note' => $note?->note, 'note_seen_at' => $note?->status === 'seen' ? $note->updated_at : null, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at];
                    }
                    $result = KpiScorer::line($row->goal, $weight, $approved);
                    $line->fill($result + ['kpi_parameter_id' => $parameters[$row->parameter_id], 'target' => $row->goal, 'weightage' => $weight, 'sequence' => $i + 1])->save();
                    $lineResults[] = ['target' => $row->goal, 'score' => $result['score']];
                    DB::table('kpi_entries')->upsert(array_map(fn ($e) => $e + ['kpi_sheet_line_id' => $line->id], $entries), ['kpi_sheet_line_id', 'day'], ['value', 'proof', 'status', 'decline_note', 'note_seen_at', 'updated_at']);
                    $this->count('goal lines');
                    $this->count('daily entries', count($entries));
                }
                $rated = KpiScorer::sheet($lineResults, $bands);
                $stored = Dec::round(KpiScorer::number($unique->max('kpi_rating')) ?? 0);
                $pending = $sheet->lines()->whereHas('kpiEntries', fn ($q) => $q->where('status', 'pending'))->exists();
                $closed = $month < $current && ! ($pending && $month >= $recent);
                $closed || $this->count('sheets left open (current, or recent with entries to approve)');
                // Closed months keep the rating people were actually given; the recomputed score sits beside it.
                $sheet->update(['total_score' => $rated['total'], 'legacy_rating' => $stored, 'rating' => $closed ? $stored : $rated['rating'], 'status' => $closed ? 'locked' : 'active', 'locked_at' => $closed ? now() : null]);
                $this->count('KPI sheets');
            });
            $progress && $n % 100 === 0 && $progress("sheets $n/".count($groups));
        }
    }

    /** The fullest copy is kept; days it lacks are filled from the others. A day present in both keeps the fuller copy's value. */
    private function mergeCopies($copies): object
    {
        $sorted = $copies->sortByDesc(fn ($r) => $this->filledDays($r))->values();
        $main = $sorted->shift();
        foreach ($sorted as $other) {
            for ($day = 1; $day <= 31; $day++) {
                $theirs = trim((string) $other->{"goal_$day"});
                $ours = trim((string) $main->{"goal_$day"});
                if ($theirs !== '' && $ours === '') {
                    foreach (['goal', 'proof', 'approval'] as $part) {
                        $main->{"{$part}_$day"} = $other->{"{$part}_$day"};
                    }
                    $this->count('days recovered from duplicate goals');
                } elseif ($theirs !== '' && $theirs !== $ours) {
                    $this->count('conflicting days in duplicate goals (fuller copy kept)');
                }
            }
        }

        return $main;
    }

    private function filledDays(object $row): int
    {
        $count = 0;
        for ($day = 1; $day <= 31; $day++) {
            $count += trim((string) $row->{"goal_$day"}) !== '' ? 1 : 0;
        }

        return $count;
    }

    private function month(string $value): string
    {
        return preg_match('#^(\d{2})/(\d{4})$#', $value, $m) ? "$m[2]-$m[1]" : $value;
    }

    private function dateFor(string $month, int $day): string
    {
        $first = CarbonImmutable::parse("$month-01");

        return $first->day(min($day, $first->daysInMonth))->toDateString();
    }

    /** Old proofs are JSON file lists, a bare file name or a Google Drive link. */
    private function proof(?string $value): array
    {
        if (! $value) {
            return [];
        }
        $files = json_decode($value, true);

        return collect(is_array($files) ? $files : [$value])->filter()->map(fn ($v) => str_starts_with($v, 'http') ? ['type' => 'link', 'url' => $v] : ['type' => 'file', 'path' => 'kpi-proof/legacy/'.basename($v), 'name' => basename($v)])->values()->all();
    }

    private function count(string $key, int $by = 1): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + $by;
    }
}
