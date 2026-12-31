<?php

namespace App\Http\Controllers;

use App\Domain\Kpi\KpiService;
use App\Domain\Security\DataScope;
use App\Exports\KpiSheetExport;
use App\Models\Employee;
use App\Models\KpiEntry;
use App\Models\KpiSheet;
use App\Models\KpiTemplate;
use App\Models\User;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class KpiController extends Controller
{
    public function __construct(private KpiService $kpi, private DataScope $scope) {}

    public static function month(Request $request): string
    {
        return preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month')) ? $request->input('month') : Clock::month();
    }

    public static function present(KpiSheet $s): array
    {
        $s->loadMissing(['lines.kpiParameter', 'lines.kpiEntries', 'kpiTemplate', 'employee']);

        return $s->only(['id', 'month', 'total_score', 'rating', 'legacy_rating', 'status', 'source']) + ['employee' => ['id' => $s->employee_id, 'name' => $s->employee->full_name], 'template' => $s->kpiTemplate->name,
            'lines' => $s->lines->sortBy('sequence')->values()->map(fn ($l) => $l->only(['id', 'target', 'weightage', 'achieved_value', 'achieved_text', 'achievement_percent', 'score']) + ['parameter' => $l->kpiParameter->name, 'unit' => $l->kpiParameter->unit,
                'entries' => $l->kpiEntries->mapWithKeys(fn ($e) => [$e->day => ['id' => $e->id, 'value' => $e->value, 'status' => $e->status, 'note' => $e->decline_note, 'seen' => $e->note_seen_at !== null,
                    'proof' => collect($e->proof ?? [])->map(fn ($p, $i) => ['name' => $p['name'] ?? 'Link', 'url' => ($p['type'] ?? '') === 'link' ? $p['url'] : route('files.proof', [$e->id, $i], false)])->values()]])])];
    }

    /** My KPI: targets, daily entry and progress. */
    public function mine(Request $request): Response
    {
        $e = $request->user()->employee;
        abort_unless($e !== null, 403, 'Your login is not linked to an employee.');
        $month = self::month($request);

        return Inertia::render('kpi/Mine', ['month' => $month, 'sheets' => fn () => KpiSheet::query()->where(['employee_id' => $e->id, 'month' => $month])->get()->map(self::present(...)),
            'history' => Inertia::defer(fn () => $this->history($e->id)), 'today' => Clock::today()]);
    }

    public function entries(Request $request): RedirectResponse
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'entries' => 'required|array', 'entries.*.value' => 'nullable|string|max:250', 'entries.*.link' => 'nullable|url:https|max:500', 'entries.*.files' => 'nullable|array|max:5', 'entries.*.files.*' => 'file|max:'.config('hrms.max_upload_kb').'|mimes:'.config('hrms.upload_mimes')]);
        $count = $this->kpi->submitEntries($request->user()->employee, $data['date'], self::withProof($request, $data['entries']));

        return back()->with($count ? 'success' : 'error', $count ? "$count entries sent for approval." : 'Nothing new to save.');
    }

    public static function withProof(Request $request, array $entries): array
    {
        foreach ($entries as $line => $entry) {
            $proof = ! empty($entry['link']) ? [['type' => 'link', 'url' => $entry['link'], 'name' => 'Link']] : [];
            foreach ($request->file("entries.$line.files", []) as $file) {
                $proof[] = ['type' => 'file', 'path' => $file->storeAs('kpi-proof', Str::uuid().'.'.$file->extension(), 'local'), 'name' => Str::limit(basename($file->getClientOriginalName()), 150, '')];
            }
            $entries[$line] = ['value' => $entry['value'] ?? null, 'proof' => $proof];
        }

        return $entries;
    }

    /** People this user reviews: everyone in reach except themselves. */
    private function reviewable(User $user)
    {
        abort_unless($user->allows('kpi.approve'), 403);

        return $this->scope->employees($user)->where('employees.id', '!=', $user->employee_id ?? 0);
    }

    public static function pendingQuery($employeeIds)
    {
        return KpiEntry::query()->with(['kpiSheetLine.kpiParameter', 'kpiSheetLine.kpiSheet.employee'])->where('status', 'pending')->whereHas('kpiSheetLine.kpiSheet', fn ($q) => $q->whereIn('employee_id', $employeeIds)->whereIn('status', ['active', 'submitted']));
    }

    public static function presentEntry(KpiEntry $e): array
    {
        $l = $e->kpiSheetLine;

        return ['id' => $e->id, 'employee_id' => $l->kpiSheet->employee_id, 'employee' => $l->kpiSheet->employee->full_name, 'parameter' => $l->kpiParameter->name, 'date' => $e->entry_date->toDateString(), 'value' => $e->value, 'target' => $l->target, 'weightage' => $l->weightage, 'achieved' => $l->achieved_value,
            'proof' => collect($e->proof ?? [])->map(fn ($p, $i) => ['name' => $p['name'] ?? 'Link', 'url' => ($p['type'] ?? '') === 'link' ? $p['url'] : route('files.proof', [$e->id, $i], false)])->values()];
    }

    public function review(Request $request): Response
    {
        $ids = $this->reviewable($request->user())->select('employees.id');

        return Inertia::render('kpi/Review', [
            'people' => fn () => self::pendingQuery($ids)->get()->groupBy('kpiSheetLine.kpiSheet.employee_id')->map(fn ($rows, $id) => ['id' => $id, 'name' => $rows[0]->kpiSheetLine->kpiSheet->employee->full_name, 'count' => $rows->count(), 'months' => $rows->pluck('kpiSheetLine.kpiSheet.month')->unique()->sort()->values()])->sortBy('name')->values(),
            'employee' => $request->integer('employee') ?: null,
            'entries' => fn () => $request->integer('employee') ? self::pendingQuery($ids)->whereHas('kpiSheetLine.kpiSheet', fn ($q) => $q->where('employee_id', $request->integer('employee')))->orderBy('entry_date')->limit(200)->get()->map(self::presentEntry(...)) : [],
        ]);
    }

    public function decide(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'approve' => 'required|boolean', 'note' => 'nullable|string|max:1000']);
        $ids = self::pendingQuery($this->reviewable($request->user())->select('employees.id'))->whereIn('id', $data['ids'])->pluck('id')->all();
        abort_if($ids === [], 403);
        $count = $this->kpi->review($request->user(), $ids, $data['approve'], $data['note'] ?? null);

        return back()->with('success', "$count ".($data['approve'] ? 'approved.' : 'declined; the employee has been told why.'));
    }

    public function noteSeen(Request $request, int $id): RedirectResponse
    {
        KpiEntry::query()->whereKey($id)->whereHas('kpiSheetLine.kpiSheet', fn ($q) => $q->where('employee_id', $request->user()->employee_id))->update(['note_seen_at' => now()]);

        return back();
    }

    /** Team results for a month with assignment gaps. */
    public function team(Request $request): Response
    {
        abort_unless($request->user()->allows('kpi.view'), 403);
        $month = self::month($request);
        $unit = $request->session()->get('unit', []);
        $people = fn () => $this->scope->employees($request->user())->working()->when($unit['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))->when($unit['department_id'] ?? null, fn ($q, $d) => $q->where('department_id', $d));

        return Inertia::render('kpi/Team', ['month' => $month, 'rows' => function () use ($people, $month) {
            $sheets = KpiSheet::query()->with('kpiTemplate:id,name')->where('month', $month)->whereIn('employee_id', $people()->select('employees.id'))->withCount(['lines'])->get()->groupBy('employee_id');
            $pending = DB::table('kpi_entries as e')->join('kpi_sheet_lines as l', 'l.id', '=', 'e.kpi_sheet_line_id')->join('kpi_sheets as s', 's.id', '=', 'l.kpi_sheet_id')->where('s.month', $month)->where('e.status', 'pending')->groupBy('s.id')->selectRaw('s.id, count(*) c')->pluck('c', 'id');

            return $people()->with(['department:id,name', 'branch:id,name'])->orderBy('first_name')->get()->map(fn ($e) => ['id' => $e->id, 'name' => $e->full_name, 'department' => $e->department?->name, 'branch' => $e->branch?->name,
                'sheets' => ($sheets[$e->id] ?? collect())->map(fn ($s) => $s->only(['id', 'total_score', 'rating', 'status', 'lines_count']) + ['template' => $s->kpiTemplate->name, 'pending' => $pending[$s->id] ?? 0])->values()]);
        }, 'can' => ['assign' => $request->user()->allows('kpi.create'), 'export' => $request->user()->allows('kpi.export') || $request->user()->allows('analytics.view')]]);
    }

    public function sheet(Request $request, int $id): Response
    {
        $sheet = $this->visibleSheet($request->user(), $id);
        $others = $sheet->employee_id !== $request->user()->employee_id;

        return Inertia::render('kpi/Sheet', ['sheet' => self::present($sheet), 'history' => Inertia::defer(fn () => $this->history($sheet->employee_id)), 'payout' => $this->kpi->payoutPercent($sheet->employee_id, $sheet->month),
            'can' => ['approve' => $others && $request->user()->allows('kpi.approve'), 'lock' => $others && $request->user()->allows('kpi.lock'), 'edit' => $others && $request->user()->allows('kpi.edit') && in_array($sheet->status, ['active', 'submitted'], true), 'submit' => ! $others && $sheet->status === 'active']]);
    }

    public function updateLines(Request $request, int $id): RedirectResponse
    {
        $sheet = $this->visibleSheet($request->user(), $id);
        abort_unless($request->user()->allows('kpi.edit') && $sheet->employee_id !== $request->user()->employee_id && in_array($sheet->status, ['active', 'submitted'], true), 403);
        $lines = $request->validate(['lines' => 'required|array', 'lines.*.target' => 'nullable|string|max:255', 'lines.*.weightage' => 'required|decimal:0,2|between:0,100'])['lines'];
        DB::transaction(function () use ($sheet, $lines) {
            foreach ($sheet->lines as $line) {
                isset($lines[$line->id]) && $line->update($lines[$line->id]);
            }
            $total = Dec::sum($sheet->lines()->pluck('weightage'));
            if (! $total->isEqualTo(100)) {
                throw new BusinessRuleException("KPI weightage must total 100%. It would be {$total}%.", 'KPI_WEIGHTAGE', 'lines');
            }
            $this->kpi->recalculate($sheet->refresh());
        });

        return back()->with('success', 'Targets updated and score recalculated.');
    }

    public function status(Request $request, int $id): RedirectResponse
    {
        $sheet = $this->visibleSheet($request->user(), $id);
        $status = $request->validate(['status' => 'required|in:submitted,approved,locked,active'])['status'];
        abort_unless($status === 'submitted' ? $sheet->employee_id === $request->user()->employee_id : $request->user()->allows($status === 'locked' || $sheet->status === 'locked' ? 'kpi.lock' : 'kpi.approve'), 403);
        $this->kpi->setStatus($sheet, $status, $request->user());

        return back()->with('success', 'KPI sheet '.($status === 'active' ? 'reopened' : $status).'.');
    }

    public function assignForm(Request $request): Response
    {
        abort_unless($request->user()->allows('kpi.create'), 403);
        $ids = $this->scope->employees($request->user())->select('employees.id');

        return Inertia::render('kpi/Assign', [
            'templates' => KpiTemplate::query()->with(['items.kpiParameter', 'department:id,name'])->where('is_active', true)->orderBy('name')->get()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'department' => $t->department?->name, 'items' => $t->items->sortBy('sequence')->values()->map(fn ($i) => ['id' => $i->id, 'category' => $i->category, 'parameter' => $i->kpiParameter->name, 'target' => $i->default_target, 'weightage' => $i->weightage])]),
            'people' => Employee::query()->working()->whereIn('id', $ids)->where('id', '!=', $request->user()->employee_id ?? 0)->with('department:id,name')->orderBy('first_name')->get()->map(fn ($e) => ['id' => $e->id, 'name' => $e->full_name, 'department' => $e->department?->name]),
            'month' => self::month($request), 'employee' => $request->integer('employee') ?: null,
        ]);
    }

    public function previous(Request $request): JsonResponse
    {
        $d = $request->validate(['template' => 'required|integer', 'employee' => 'required|integer', 'month' => 'required|date_format:Y-m']);
        abort_unless($request->user()->allows('kpi.create') && $this->scope->canSeeEmployee($request->user(), (int) $d['employee']), 403);

        return response()->json((object) $this->kpi->previousMonthValues(KpiTemplate::query()->findOrFail($d['template']), (int) $d['employee'], $d['month']));
    }

    public function assign(Request $request): RedirectResponse
    {
        abort_unless($request->user()->allows('kpi.create'), 403);
        $d = $request->validate(['kpi_template_id' => 'required|exists:kpi_templates,id', 'employees' => 'required|array|min:1|max:200', 'employees.*' => 'integer', 'month' => 'required|date_format:Y-m', 'values' => 'required|array', 'values.*.target' => 'nullable|string|max:255', 'values.*.weightage' => 'required|decimal:0,2|between:0,100']);
        foreach ($d['employees'] as $id) {
            abort_unless($this->scope->canSeeEmployee($request->user(), $id) && $id !== $request->user()->employee_id, 403);
        }
        $count = $this->kpi->assign(KpiTemplate::query()->findOrFail($d['kpi_template_id']), $d['employees'], $d['month'], $d['values']);

        return redirect("/kpi/team?month={$d['month']}")->with('success', "KPI assigned to $count employee(s).");
    }

    public function export(Request $request, int $id): BinaryFileResponse
    {
        $sheet = $this->visibleSheet($request->user(), $id);

        return Excel::download(new KpiSheetExport($sheet), 'performance_'.Str::slug($sheet->employee->full_name).'-'.$sheet->month.'.xlsx');
    }

    private function visibleSheet(User $user, int $id): KpiSheet
    {
        $sheet = KpiSheet::query()->with('employee')->findOrFail($id);
        abort_unless($sheet->employee_id === $user->employee_id || ($user->allows('kpi.view') && $this->scope->canSeeEmployee($user, $sheet->employee_id)), 404);

        return $sheet;
    }

    private function history(int $employeeId)
    {
        return DB::table('kpi_sheets')->where('employee_id', $employeeId)->where('month', '<=', Clock::month())->groupBy('month')->orderByDesc('month')->limit(18)->selectRaw('month, round(avg(total_score), 2) score, round(avg(rating), 2) rating')->get()->reverse()->values();
    }
}
