<?php

namespace App\Http\Controllers\Api\V1;

use App\Modules\Admin\ReferenceDataDefinitions;
use App\Modules\Admin\Services\AdminManagementService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shared API v1 CRUD for admin reference data (countries / currencies /
 * locales). Definitions come from ReferenceDataDefinitions (shared with
 * the web panel); mutations go through AdminManagementService (audited,
 * delete/default protections, transactional set-default).
 */
abstract class AdminReferenceController extends ApiController
{
    public function __construct(protected readonly AdminManagementService $admin) {}

    /** Resource key: countries|currencies|locales. */
    abstract protected function resource(): string;

    public function index(Request $request): JsonResponse
    {
        $resource = $this->resource();
        $model = ReferenceDataDefinitions::modelClass($resource);
        $search = trim((string) $request->query('search', ''));
        $active = (string) $request->query('active', '');

        $rows = $model::query()
            ->when($search !== '', function ($q) use ($resource, $search) {
                $q->where(function ($w) use ($resource, $search) {
                    foreach (ReferenceDataDefinitions::searchable($resource) as $column) {
                        $w->orWhere($column, 'like', $this->like($search));
                    }
                });
            })
            ->when(in_array($active, ['1', '0'], true),
                fn ($q) => $q->where('is_active', $active === '1'))
            ->orderBy(ReferenceDataDefinitions::orderBy($resource))
            ->paginate($this->perPage($request));

        return $this->success([
            $resource => collect($rows->items())
                ->map(fn (Model $row) => ReferenceDataDefinitions::props($resource, $row))->all(),
            'pagination' => $this->pagination($rows),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $resource = $this->resource();
        ReferenceDataDefinitions::uppercaseCodes($resource, $request);
        $data = ReferenceDataDefinitions::normalize(
            $resource, $request->validate(ReferenceDataDefinitions::rules($resource, null)),
        );
        $row = $this->admin->saveReference(
            $request->user(), ReferenceDataDefinitions::modelClass($resource),
            null, $data, ReferenceDataDefinitions::auditPrefix($resource), $request,
        );

        return $this->success(
            [ReferenceDataDefinitions::singular($resource) => ReferenceDataDefinitions::props($resource, $row)],
            __('app.admin.record_created'), 201,
        );
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $resource = $this->resource();
        $row = ReferenceDataDefinitions::modelClass($resource)::query()->findOrFail($id);

        return $this->success([
            ReferenceDataDefinitions::singular($resource) => ReferenceDataDefinitions::props($resource, $row),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $resource = $this->resource();
        $row = ReferenceDataDefinitions::modelClass($resource)::query()->findOrFail($id);
        ReferenceDataDefinitions::uppercaseCodes($resource, $request);
        $data = ReferenceDataDefinitions::normalize(
            $resource, $request->validate(ReferenceDataDefinitions::rules($resource, $id)),
        );
        $row = $this->admin->saveReference(
            $request->user(), ReferenceDataDefinitions::modelClass($resource),
            $row, $data, ReferenceDataDefinitions::auditPrefix($resource), $request,
        );

        return $this->success(
            [ReferenceDataDefinitions::singular($resource) => ReferenceDataDefinitions::props($resource, $row)],
            __('app.admin.record_updated'),
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $resource = $this->resource();
        $row = ReferenceDataDefinitions::modelClass($resource)::query()->findOrFail($id);
        $this->admin->deleteReference(
            $request->user(), $row, ReferenceDataDefinitions::auditPrefix($resource), $request,
        );

        return $this->success(message: __('app.admin.record_deleted'));
    }

    /** Currencies/locales only; transactional, syncs platform settings. */
    public function setDefault(Request $request, int $id): JsonResponse
    {
        $resource = $this->resource();
        abort_unless(ReferenceDataDefinitions::defaultable($resource), 404);
        $row = ReferenceDataDefinitions::modelClass($resource)::query()->findOrFail($id);
        $row = $this->admin->setDefaultReference(
            $request->user(), ReferenceDataDefinitions::modelClass($resource),
            $row, ReferenceDataDefinitions::auditPrefix($resource), $request,
        );

        return $this->success(
            [ReferenceDataDefinitions::singular($resource) => ReferenceDataDefinitions::props($resource, $row)],
            __('app.admin.default_set'),
        );
    }
}
