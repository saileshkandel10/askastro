<?php

namespace App\Modules\Puja\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaAddon;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Puja\Models\PujaPackage;
use App\Modules\Puja\Models\PujaService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** Admin catalog CRUD + public discovery. All mutations audit-logged. */
class PujaCatalogService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Public discovery: active services only, search/filter/sort. */
    public function discover(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $q = PujaService::query()->with(['category', 'packages' => fn ($p) => $p->where('is_active', true), 'addons' => fn ($a) => $a->where('is_active', true)])
            ->where('is_active', true)
            ->whereHas('category', fn ($c) => $c->where('is_active', true));

        if (! empty($filters['search'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $filters['search'])).'%';
            $q->where(fn ($w) => $w->where('name_en', 'like', $term)->orWhere('name_ne', 'like', $term)
                ->orWhere('name_hi', 'like', $term)->orWhere('description_en', 'like', $term));
        }
        if (! empty($filters['category'])) {
            $q->whereHas('category', fn ($c) => $c->where('slug', $filters['category']));
        }
        if (! empty($filters['mode']) && in_array($filters['mode'], ['online', 'offline'], true)) {
            // modes is a JSON list; LIKE works on SQLite + MySQL for this shape.
            $q->where('modes', 'like', '%"'.$filters['mode'].'"%');
        }
        if (! empty($filters['region'])) {
            $region = (string) $filters['region'];
            $q->where(fn ($w) => $w->whereNull('regions')->orWhere('regions', '[]')
                ->orWhere('regions', 'like', '%"'.str_replace('"', '', $region).'"%'));
        }
        if (isset($filters['max_price_paisa']) && $filters['max_price_paisa'] !== '') {
            $q->where('base_price_paisa', '<=', (int) $filters['max_price_paisa']);
        }

        match ($filters['sort'] ?? 'sort_order') {
            'price_asc' => $q->orderBy('base_price_paisa'),
            'price_desc' => $q->orderByDesc('base_price_paisa'),
            'duration_asc' => $q->orderBy('duration_minutes'),
            default => $q->orderBy('sort_order')->orderBy('name_en'),
        };

        return $q->paginate($perPage)->withQueryString();
    }

    public function publicService(string $slug): PujaService
    {
        return PujaService::query()->with(['category', 'packages' => fn ($p) => $p->where('is_active', true), 'addons' => fn ($a) => $a->where('is_active', true)])
            ->where('slug', $slug)->where('is_active', true)
            ->whereHas('category', fn ($c) => $c->where('is_active', true))
            ->firstOr(fn () => throw new PujaException('puja_service_not_found', __('app.puja.errors.service_not_found'), 404));
    }

    public function saveCategory(array $data, ?PujaCategory $category, User $actor): PujaCategory
    {
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['name_en'], PujaCategory::class, $category?->id);
        $category = $category ? tap($category)->update($data) : PujaCategory::create($data);
        $this->audit->log('puja.category_saved', $category, ['slug' => $category->slug], actor: $actor);

        return $category;
    }

    public function deleteCategory(PujaCategory $category, User $actor): void
    {
        if ($category->services()->exists()) {
            throw new PujaException('puja_category_in_use', __('app.puja.errors.category_in_use'));
        }
        $this->audit->log('puja.category_deleted', $category, ['slug' => $category->slug], actor: $actor);
        $category->delete();
    }

    public function saveService(array $data, ?PujaService $service, User $actor): PujaService
    {
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['name_en'], PujaService::class, $service?->id);
        $data['modes'] = array_values(array_intersect((array) ($data['modes'] ?? ['online', 'offline']), ['online', 'offline'])) ?: ['online'];
        $data['regions'] = array_values(array_filter(array_map('trim', (array) ($data['regions'] ?? [])))) ?: null;
        $service = $service ? tap($service)->update($data) : PujaService::create($data);
        $this->audit->log('puja.service_saved', $service, ['slug' => $service->slug, 'base_price_paisa' => $service->base_price_paisa], actor: $actor);

        return $service->load(['category', 'packages', 'addons']);
    }

    public function deleteService(PujaService $service, User $actor): void
    {
        if ($service->packages()->exists() && PujaBooking::query()->where('service_id', $service->id)->exists()) {
            throw new PujaException('puja_service_in_use', __('app.puja.errors.service_in_use'));
        }
        if (PujaBooking::query()->where('service_id', $service->id)->exists()) {
            // Bookings snapshot the service, but the FK is restrict: deactivate instead.
            $service->update(['is_active' => false]);
            $this->audit->log('puja.service_deactivated', $service, ['slug' => $service->slug], actor: $actor);

            return;
        }
        $this->audit->log('puja.service_deleted', $service, ['slug' => $service->slug], actor: $actor);
        $service->delete();
    }

    public function savePackage(PujaService $service, array $data, ?PujaPackage $package, User $actor): PujaPackage
    {
        $data['service_id'] = $service->id;
        $data['slug'] = Str::slug($data['slug'] ?? $data['name_en']) ?: 'package';
        $exists = PujaPackage::query()->where('service_id', $service->id)->where('slug', $data['slug'])
            ->when($package, fn ($q) => $q->whereKeyNot($package->id))->exists();
        if ($exists) {
            $data['slug'] .= '-'.Str::lower(Str::random(4));
        }
        $package = $package ? tap($package)->update($data) : PujaPackage::create($data);
        $this->audit->log('puja.package_saved', $package, ['service_id' => $service->id, 'price_paisa' => $package->price_paisa], actor: $actor);

        return $package;
    }

    public function deletePackage(PujaPackage $package, User $actor): void
    {
        $this->audit->log('puja.package_deleted', $package, ['service_id' => $package->service_id], actor: $actor);
        $package->delete();
    }

    public function saveAddon(PujaService $service, array $data, ?PujaAddon $addon, User $actor): PujaAddon
    {
        $data['service_id'] = $service->id;
        $addon = $addon ? tap($addon)->update($data) : PujaAddon::create($data);
        $this->audit->log('puja.addon_saved', $addon, ['service_id' => $service->id, 'price_paisa' => $addon->price_paisa], actor: $actor);

        return $addon;
    }

    public function deleteAddon(PujaAddon $addon, User $actor): void
    {
        $this->audit->log('puja.addon_deleted', $addon, ['service_id' => $addon->service_id], actor: $actor);
        $addon->delete();
    }

    private function uniqueSlug(string $value, string $model, ?int $ignoreId): string
    {
        $base = Str::slug($value) ?: 'item';
        $slug = $base;
        $i = 2;
        while ($model::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
