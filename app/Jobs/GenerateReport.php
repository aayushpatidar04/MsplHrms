<?php

namespace App\Jobs;

use App\Domain\Notifications\Outbox;
use App\Domain\Reports\ReportService;
use App\Exports\ReportExport;
use App\Models\ReportRun;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class GenerateReport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(public int $runId)
    {
        $this->onConnection(config('queue.default') === 'redis' ? 'redis-long' : null)->onQueue('reports');
    }

    public function handle(ReportService $reports, Outbox $outbox): void
    {
        $run = ReportRun::query()->with('user')->findOrFail($this->runId);
        $run->update(['status' => 'running']);
        // Permissions are evaluated again here: access may have changed since the request.
        $report = $reports->build($run->user, $run->report_key, $run->filters ?? []);
        $rows = $reports->rows($report, $run->format === 'pdf' ? 2000 : null);
        $path = 'reports/'.Str::uuid().".$run->format";
        $run->format === 'pdf'
            ? Storage::disk('local')->put($path, Pdf::loadView('pdf.report', ['report' => $report, 'rows' => $rows, 'filters' => $run->filters ?? []])->setPaper('a4', count($report['columns']) > 6 ? 'landscape' : 'portrait')->output())
            : Excel::store(new ReportExport($report['title'], array_keys($report['columns']), $rows), $path, 'local');
        $run->update(['status' => 'ready', 'path' => $path, 'rows' => count($rows)]);
        $outbox->notify('report.ready', [$run->user_id], ['title' => $report['title']], '/reports', 'report_runs', $run->id);
    }

    public function failed(?Throwable $e): void
    {
        ReportRun::query()->whereKey($this->runId)->update(['status' => 'failed', 'error' => Str::limit((string) $e?->getMessage(), 500)]);
    }
}
