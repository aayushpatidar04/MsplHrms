<?php

namespace App\Http\Controllers;

use App\Domain\Reports\ReportService;
use App\Jobs\GenerateReport;
use App\Models\AuditLog;
use App\Models\ReportRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReportController extends Controller
{
    private const FILTERS = ['month', 'from', 'to', 'company_id', 'branch_id', 'department_id', 'employee_id', 'status'];

    public function __construct(private ReportService $reports) {}

    public function index(Request $request): Response
    {
        return Inertia::render('reports/Index', ['reports' => $this->reports->catalogue($request->user()), 'runs' => $request->user()->id ? ReportRun::query()->where('user_id', $request->user()->id)->latest('id')->limit(10)->get() : []]);
    }

    public function show(Request $request, string $key): Response
    {
        $filters = array_filter($request->only(self::FILTERS)) + array_filter($request->session()->get('unit', []));
        $report = $this->reports->build($request->user(), $key, $filters);
        $rows = $this->reports->rows($report, 501);

        return Inertia::render('reports/Show', ['key' => $key, 'title' => $report['title'], 'columns' => $report['columns'], 'rows' => array_slice($rows, 0, 500), 'more' => count($rows) > 500, 'filters' => (object) $filters]);
    }

    /** Always queued, so a large export never holds up a web worker. */
    public function export(Request $request, string $key): RedirectResponse
    {
        abort_unless($this->reports->allowed($request->user(), $key), 403);
        $format = $request->validate(['format' => 'required|in:xlsx,pdf'])['format'];
        $run = ReportRun::query()->create(['user_id' => $request->user()->id, 'report_key' => $key, 'filters' => array_filter($request->only(self::FILTERS)) + array_filter($request->session()->get('unit', [])), 'format' => $format, 'expires_at' => now()->addDays(3)]);
        GenerateReport::dispatch($run->id);
        AuditLog::record('exported', 'reports', $run->id, [], ['report' => $key], 'analytics');

        return redirect('/reports')->with('success', 'Your report is being prepared. It appears under Recent files.');
    }

    public function download(Request $request, int $id): HttpResponse
    {
        $run = ReportRun::query()->where('user_id', $request->user()->id)->where('status', 'ready')->where('expires_at', '>', now())->findOrFail($id);

        return response()->download(storage_path("app/private/$run->path"), "$run->report_key.$run->format");
    }
}
