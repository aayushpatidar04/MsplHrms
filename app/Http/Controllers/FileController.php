<?php

namespace App\Http\Controllers;

use App\Domain\Lifecycle\LetterService;
use App\Domain\Resources\Access;
use App\Domain\Resources\Registry;
use App\Domain\Security\DataScope;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\KpiEntry;
use App\Models\Letter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files live outside the web root. The first request checks access and redirects to a link that
 * expires in minutes and only works for the same signed-in person.
 */
class FileController extends Controller
{
    public function __construct(private Access $access) {}

    public function record(Request $request, Registry $registry, string $resource, int $id, string $column): RedirectResponse
    {
        $record = $this->access->find($request->user(), $resource, $id);
        abort_unless($registry->describe($resource, $column)['type'] === 'file' && $this->access->mayReadField($request->user(), $resource, $column, $record), 404);

        return $this->link($request, (string) $record->{$column}, $record->original_name ?? basename((string) $record->{$column}));
    }

    public function attachment(Request $request, int $id): RedirectResponse
    {
        $a = Attachment::query()->findOrFail($id);
        $this->access->find($request->user(), $a->subject_type, $a->subject_id);

        return $this->link($request, $a->path, $a->original_name);
    }

    public function proof(Request $request, DataScope $scope, int $entry, int $index): RedirectResponse
    {
        $e = KpiEntry::query()->with('kpiSheetLine.kpiSheet')->findOrFail($entry);
        $owner = $e->kpiSheetLine->kpiSheet->employee_id;
        abort_unless($owner === $request->user()->employee_id || ($request->user()->allows('kpi.view') && $scope->canSeeEmployee($request->user(), $owner)), 404);
        $file = $e->proof[$index] ?? abort(404);

        return $this->link($request, $file['path'] ?? '', $file['name'] ?? 'proof');
    }

    public function letter(Request $request, LetterService $letters, int $id): Response
    {
        $letter = $this->access->find($request->user(), 'letters', $id);
        abort_unless($letter instanceof Letter, 404);

        return response($letters->pdf($letter), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.str_replace('/', '-', $letter->letter_number).'.pdf"']);
    }

    public function download(Request $request): Response
    {
        abort_unless((int) $request->query('u') === $request->user()->id, 403);
        $path = decrypt($request->query('p'));
        abort_unless(Storage::disk('local')->exists($path), 404, 'This file is not on the server.');

        return Storage::disk('local')->download($path, (string) $request->query('n'), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function link(Request $request, string $path, string $name): RedirectResponse
    {
        abort_if($path === '' || str_contains($path, '..'), 404);
        AuditLog::record('file_opened', 'files', null, [], ['name' => $name], 'documents');

        return redirect(URL::temporarySignedRoute('files.download', now()->addMinutes(config('hrms.document_link_minutes')), ['p' => encrypt($path), 'n' => $name, 'u' => $request->user()->id]));
    }
}
