<?php

namespace App\Http\Controllers;

use App\Domain\Leave\LeaveService;
use App\Domain\Resources\Access;
use App\Domain\Resources\RecordActions;
use App\Domain\Resources\Registry;
use App\Domain\Resources\ResourceService;
use App\Domain\Workflow\WorkflowEngine;
use App\Exports\ResourceExport;
use App\Imports\ResourceImport;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\SavedFilter;
use App\Models\WorkflowInstance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ResourceController extends Controller
{
    public function __construct(private Registry $registry, private Access $access, private ResourceService $service) {}

    public function index(Request $request, string $resource): Response
    {
        $this->registry->get($resource);
        abort_unless($this->access->mayList($request->user(), $resource), 403);
        $input = $request->all() + array_filter($request->session()->get('unit', []));

        return Inertia::render('resource/Index', [
            'meta' => fn () => $this->service->meta($request->user(), $resource),
            'rows' => fn () => $this->service->page($request->user(), $resource, $input),
            'query' => $request->only(['q', 'filter', 'sort', 'per_page']),
            'savedFilters' => fn () => SavedFilter::query()->where(['user_id' => $request->user()->id, 'resource' => $resource])->get(['id', 'name', 'filters']),
        ]);
    }

    public function create(Request $request, string $resource): Response
    {
        abort_unless($this->access->mayCreate($request->user(), $resource), 403);

        return Inertia::render('resource/Form', ['meta' => $this->service->meta($request->user(), $resource), 'fields' => $this->service->form($request->user(), $resource), 'record' => null, 'prefill' => $request->query()]);
    }

    public function store(Request $request, string $resource): RedirectResponse
    {
        $record = $this->service->save($request->user(), $resource, $request->all());
        if ($back = $request->input('_back')) {
            return redirect(Str::startsWith($back, '/') && ! Str::startsWith($back, '//') ? $back : '/')->with('success', 'Saved.');
        }

        return redirect("/r/$resource/$record->id")->with('success', 'Saved.');
    }

    public function show(Request $request, string $resource, int $id): Response
    {
        $user = $request->user();
        $record = $this->access->find($user, $resource, $id);
        $d = $this->registry->get($resource);
        $parentKey = Str::singular($resource).'_id';

        return Inertia::render('resource/Show', $this->service->show($user, $resource, $record) + [
            'meta' => $this->service->meta($user, $resource),
            'children' => Inertia::defer(fn () => collect($d['children'] ?? [])->filter(fn ($c) => $this->access->mayList($user, $c))->map(function ($child) use ($user, $id, $resource, $parentKey, $record) {
                $fk = isset($this->registry->columns($child)[$parentKey]) ? $parentKey : collect($this->registry->columns($child))->search(fn ($c) => ($c['table'] ?? null) === $resource);
                $list = array_values(array_filter($this->registry->get($child)['list'], fn ($c) => $c !== $fk));
                $query = $this->access->query($user, $child)->where($fk, $id)->with($this->service->relations($child, $list));
                $meta = $this->service->meta($user, $child);
                $parentOpen = isset(Registry::PARENTS[$child]) ? $this->access->mayEdit($user, $resource, $record) : true;

                return ['key' => $child, 'label' => $meta['label'], 'fk' => $fk, 'can_create' => $parentOpen && (isset(Registry::PARENTS[$child]) || $meta['can']['create']), 'columns' => array_values(array_filter($meta['columns'], fn ($c) => $c['name'] !== $fk)),
                    'rows' => $query->orderBy('id')->limit(200)->get()->map(fn ($m) => $this->service->row($user, $child, $m, $list))];
            })->values()),
        ]);
    }

    public function edit(Request $request, string $resource, int $id): Response
    {
        $user = $request->user();
        $record = $this->access->find($user, $resource, $id);
        abort_unless($this->access->mayEdit($user, $resource, $record), 403);
        $fields = $this->service->form($user, $resource, $record);
        $values = $this->service->row($user, $resource, $record, array_column($fields, 'name'));
        foreach ($fields as $f) {
            // Someone allowed to edit a secret sees it in full, and that is recorded.
            if ($f['type'] === 'secret') {
                $values[$f['name']] = $record->{$f['name']};
            }
        }
        collect($fields)->contains('type', 'secret') && AuditLog::record('viewed_confidential', $resource, $id);

        return Inertia::render('resource/Form', ['meta' => $this->service->meta($user, $resource), 'fields' => $fields, 'record' => $values, 'prefill' => (object) []]);
    }

    public function update(Request $request, string $resource, int $id): RedirectResponse
    {
        $this->service->save($request->user(), $resource, $request->except(['_method']), $this->access->find($request->user(), $resource, $id));

        return redirect("/r/$resource/$id")->with('success', 'Changes saved.');
    }

    public function deactivate(Request $request, string $resource, int $id): RedirectResponse
    {
        abort_unless($this->access->can($request->user(), $resource, 'deactivate'), 403);
        $record = $this->access->find($request->user(), $resource, $id);
        abort_unless(array_key_exists('is_active', $record->getAttributes()), 422);
        $record->update(['is_active' => ! $record->is_active]);

        return back()->with('success', $record->is_active ? 'Reactivated.' : 'Deactivated. Existing records are unaffected.');
    }

    public function bulkDeactivate(Request $request, string $resource): RedirectResponse
    {
        abort_unless($this->access->can($request->user(), $resource, 'deactivate') && isset($this->registry->columns($resource)['is_active']), 403);
        $ids = $request->validate(['ids' => 'required|array|max:100', 'ids.*' => 'integer'])['ids'];
        $this->access->query($request->user(), $resource)->whereIn('id', $ids)->get()->each->update(['is_active' => false]);

        return back()->with('success', 'Deactivated.');
    }

    public function submit(Request $request, string $resource, int $id): RedirectResponse
    {
        $this->service->submit($request->user(), $resource, $this->access->find($request->user(), $resource, $id));

        return back()->with('success', 'Submitted for approval.');
    }

    public function withdraw(Request $request, string $resource, int $id, WorkflowEngine $engine, LeaveService $leave): RedirectResponse
    {
        $record = $this->access->find($request->user(), $resource, $id);
        if ($resource === 'leave_requests' && $record->status === 'approved') {
            abort_unless($this->access->can($request->user(), $resource, 'cancel'), 403);
            $leave->cancelApproved($record, $request->input('comments'));

            return back()->with('success', 'Leave cancelled and balance restored.');
        }
        $instance = WorkflowInstance::query()->where(['subject_type' => $resource, 'subject_id' => $id])->latest('id')->firstOrFail();
        abort_unless($instance->initiator_id === $request->user()->id, 403);
        $engine->withdraw($instance, $request->user());

        return back()->with('success', 'Request withdrawn.');
    }

    public function action(Request $request, string $resource, int $id, string $action, RecordActions $actions): RedirectResponse
    {
        $message = $actions->run($request->user(), $resource, $this->access->find($request->user(), $resource, $id), $action, $request->all());

        return back()->with('success', $message ?? 'Done.');
    }

    public function comment(Request $request, string $resource, int $id): RedirectResponse
    {
        $this->access->find($request->user(), $resource, $id);
        $body = $request->validate(['body' => 'required|string|max:3000'])['body'];
        Comment::query()->create(['subject_type' => $resource, 'subject_id' => $id, 'user_id' => $request->user()->id, 'body' => $body]);

        return back();
    }

    public function attach(Request $request, string $resource, int $id): RedirectResponse
    {
        $record = $this->access->find($request->user(), $resource, $id);
        $file = $request->validate(['file' => ['required', 'file', 'max:'.config('hrms.max_upload_kb'), 'mimes:'.config('hrms.upload_mimes')]])['file'];
        Attachment::query()->create(['subject_type' => $resource, 'subject_id' => $record->id, 'uploaded_by' => $request->user()->id, 'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'path' => $file->storeAs("attachments/$resource", Str::uuid().'.'.$file->extension(), 'local'), 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);

        return back()->with('success', 'File attached.');
    }

    public function export(Request $request, string $resource): BinaryFileResponse
    {
        abort_unless($this->access->can($request->user(), $resource, 'export'), 403);
        AuditLog::record('exported', $resource, null, [], ['filters' => $request->only(['q', 'filter'])]);

        return Excel::download(new ResourceExport($request->user(), $resource, $request->all()), "$resource-".now()->format('Ymd-Hi').'.xlsx');
    }

    public function importTemplate(Request $request, string $resource): BinaryFileResponse
    {
        abort_unless($this->access->can($request->user(), $resource, 'import'), 403);
        $names = array_column(array_filter($this->service->form($request->user(), $resource), fn ($f) => ! in_array($f['type'], ['file', 'json'], true)), 'name');

        return Excel::download(new class($names) implements FromArray
        {
            public function __construct(private array $names) {}

            public function array(): array
            {
                return [$this->names];
            }
        }, "$resource-template.xlsx");
    }

    public function import(Request $request, string $resource): RedirectResponse
    {
        abort_unless($this->access->can($request->user(), $resource, 'import') && $this->access->mayCreate($request->user(), $resource), 403);
        $request->validate(['file' => 'required|file|mimes:xlsx,csv,txt|max:10240']);
        $import = new ResourceImport($request->user(), $resource);
        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $import->finish();
        if ($import->errors) {
            return back()->withErrors(['file' => 'Nothing was imported. '.implode(' | ', array_slice($import->errors, 0, 10)).(count($import->errors) > 10 ? ' ... and '.(count($import->errors) - 10).' more' : '')]);
        }

        return back()->with('success', "$import->count rows imported.");
    }

    public function lookup(Request $request, string $table): JsonResponse
    {
        return response()->json($this->service->lookup($request->user(), $table, (string) $request->query('q'), $request->integer('id') ?: null));
    }

    public function saveFilter(Request $request, string $resource): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:60', 'filters' => 'required|array']);
        SavedFilter::query()->create($data + ['user_id' => $request->user()->id, 'resource' => $resource]);

        return back()->with('success', 'Filter saved.');
    }
}
