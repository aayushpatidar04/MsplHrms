<?php

namespace App\Http\Controllers\Api;

use App\Domain\Resources\Access;
use App\Domain\Resources\RecordActions;
use App\Domain\Resources\Registry;
use App\Domain\Resources\ResourceService;
use App\Domain\Workflow\WorkflowEngine;
use App\Models\WorkflowInstance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REST access to every record type, with the same rules as the web screens. */
class ResourceApiController extends ApiController
{
    public function __construct(private Registry $registry, private Access $access, private ResourceService $service) {}

    public function catalogue(Request $request): JsonResponse
    {
        return $this->ok(collect(config('hrms_resources'))->filter(fn ($d, $k) => $this->access->mayList($request->user(), $k))->map(fn ($d, $k) => ['key' => $k, 'label' => $d['label'], 'module' => $d['module'], 'can_create' => $this->access->mayCreate($request->user(), $k), 'workflow' => $d['workflow'] ?? null])->values());
    }

    public function index(Request $request, string $resource): JsonResponse
    {
        $this->registry->get($resource);
        abort_unless($this->access->mayList($request->user(), $resource), 403);

        return $this->ok($this->service->page($request->user(), $resource, $request->all()));
    }

    public function form(Request $request, string $resource): JsonResponse
    {
        $id = $request->integer('id');
        $record = $id ? $this->access->find($request->user(), $resource, $id) : null;
        abort_unless($record ? $this->access->mayEdit($request->user(), $resource, $record) : $this->access->mayCreate($request->user(), $resource), 403);

        return $this->ok($this->service->form($request->user(), $resource, $record));
    }

    public function show(Request $request, string $resource, int $id): JsonResponse
    {
        return $this->ok($this->service->show($request->user(), $resource, $this->access->find($request->user(), $resource, $id)));
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $record = $this->service->save($request->user(), $resource, $request->all());

        return $this->ok($this->service->row($request->user(), $resource, $record, $this->registry->get($resource)['list']), 201);
    }

    public function update(Request $request, string $resource, int $id): JsonResponse
    {
        $record = $this->service->save($request->user(), $resource, $request->all(), $this->access->find($request->user(), $resource, $id));

        return $this->ok($this->service->row($request->user(), $resource, $record, $this->registry->get($resource)['list']));
    }

    public function submit(Request $request, string $resource, int $id): JsonResponse
    {
        return $this->ok(['workflow_id' => $this->service->submit($request->user(), $resource, $this->access->find($request->user(), $resource, $id))->id], 201);
    }

    public function withdraw(Request $request, string $resource, int $id, WorkflowEngine $engine): JsonResponse
    {
        $this->access->find($request->user(), $resource, $id);
        $instance = WorkflowInstance::query()->where(['subject_type' => $resource, 'subject_id' => $id, 'initiator_id' => $request->user()->id])->latest('id')->firstOrFail();
        $engine->withdraw($instance, $request->user());

        return $this->ok();
    }

    public function action(Request $request, string $resource, int $id, string $action, RecordActions $actions): JsonResponse
    {
        return $this->ok(['message' => $actions->run($request->user(), $resource, $this->access->find($request->user(), $resource, $id), $action, $request->all())]);
    }

    public function lookup(Request $request, string $table): JsonResponse
    {
        return $this->ok($this->service->lookup($request->user(), $table, (string) $request->query('q')));
    }
}
