<?php

namespace App\Http\Controllers\Web\Admin;

use App\Modules\Admin\ReferenceDataDefinitions;
use App\Modules\Admin\Services\AdminManagementService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shared CRUD for reference data (countries / currencies / locales).
 * Subclasses declare the model, fields, validation and labels; all
 * mutations go through AdminManagementService (audited, delete/default
 * protections). The Vue pages are generic and driven by the field
 * definitions passed as props.
 */
abstract class ReferenceController extends AdminController
{
    public function __construct(protected readonly AdminManagementService $admin) {}

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    /** Route/name prefix, e.g. "countries". */
    abstract protected function resource(): string;

    /** Permission prefix, e.g. "countries". */
    abstract protected function permission(): string;

    /** Audit action prefix, e.g. "platform.country". */
    abstract protected function auditPrefix(): string;

    /**
     * Field definitions: name => [label i18n key, type, options?]
     * type: text|number|checkbox|select
     *
     * @return array<string, array{label: string, type: string, options?: array<string, string>}>
     */
    abstract protected function fields(): array;

    /** @return array<string, mixed> validation rules; $id is null on create */
    abstract protected function rules(?int $id): array;

    /** @return list<string> columns searched by the index search box */
    abstract protected function searchable(): array;

    protected function orderBy(): string
    {
        return 'id';
    }

    protected function defaultable(): bool
    {
        return false;
    }

    /** Upper-case code fields before validation so uniqueness is case-safe. */
    protected function uppercaseCodes(Request $request): void
    {
        ReferenceDataDefinitions::uppercaseCodes($this->resource(), $request);
    }

    /** Normalize validated input (e.g. upper-case codes). */
    protected function normalize(array $data): array
    {
        return $data;
    }

    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'active' => (string) $request->query('active', ''),
        ];
        $model = $this->modelClass();

        $rows = $model::query()
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $q->where(function ($w) use ($filters) {
                    foreach ($this->searchable() as $column) {
                        $w->orWhere($column, 'like', $this->like($filters['search']));
                    }
                });
            })
            ->when(in_array($filters['active'], ['1', '0'], true),
                fn ($q) => $q->where('is_active', $filters['active'] === '1'))
            ->orderBy($this->orderBy())
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Admin/Reference/Index', [
            'resource' => $this->resource(),
            'fields' => $this->fieldProps(),
            'rows' => $this->paginated($rows, fn (Model $row) => $this->rowProps($row)),
            'filters' => $filters,
            'defaultable' => $this->defaultable(),
            'can' => $this->abilities($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Reference/Form', [
            'resource' => $this->resource(),
            'fields' => $this->fieldProps(),
            'row' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->uppercaseCodes($request);
        $data = $this->normalize($request->validate($this->rules(null)));
        $this->admin->saveReference($request->user(), $this->modelClass(), null, $data, $this->auditPrefix(), $request);

        return redirect()->route("admin.{$this->resource()}.index")
            ->with('success', __('app.admin.record_created'));
    }

    public function edit(Request $request, int $id): Response
    {
        $row = $this->modelClass()::query()->findOrFail($id);

        return Inertia::render('Admin/Reference/Form', [
            'resource' => $this->resource(),
            'fields' => $this->fieldProps(),
            'row' => $this->rowProps($row),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $row = $this->modelClass()::query()->findOrFail($id);
        $this->uppercaseCodes($request);
        $data = $this->normalize($request->validate($this->rules($id)));
        $this->admin->saveReference($request->user(), $this->modelClass(), $row, $data, $this->auditPrefix(), $request);

        return redirect()->route("admin.{$this->resource()}.index")
            ->with('success', __('app.admin.record_updated'));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $row = $this->modelClass()::query()->findOrFail($id);
        $this->admin->deleteReference($request->user(), $row, $this->auditPrefix(), $request);

        return redirect()->route("admin.{$this->resource()}.index")
            ->with('success', __('app.admin.record_deleted'));
    }

    public function setDefault(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->defaultable(), 404);
        $row = $this->modelClass()::query()->findOrFail($id);
        $this->admin->setDefaultReference($request->user(), $this->modelClass(), $row, $this->auditPrefix(), $request);

        return back()->with('success', __('app.admin.default_set'));
    }

    /** @return list<array<string, mixed>> */
    protected function fieldProps(): array
    {
        return collect($this->fields())->map(fn (array $field, string $name) => [
            'name' => $name,
            'label' => $field['label'],
            'type' => $field['type'],
            'options' => $field['options'] ?? null,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    protected function rowProps(Model $row): array
    {
        return ReferenceDataDefinitions::props($this->resource(), $row);
    }

    /** @return array<string, bool> */
    protected function abilities(Request $request): array
    {
        $user = $request->user();
        $prefix = $this->permission();

        return [
            'create' => $user->hasPermission("{$prefix}.create"),
            'update' => $user->hasPermission("{$prefix}.update"),
            'delete' => $user->hasPermission("{$prefix}.delete"),
        ];
    }
}
