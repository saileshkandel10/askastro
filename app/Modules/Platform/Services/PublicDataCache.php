<?php

namespace App\Modules\Platform\Services;

use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Cms\Models\BlogCategory;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Platform\Models\Country;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopProvince;
use App\Modules\Support\Models\SupportCategory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 11: Redis-backed cache for safe public reference data
 * (categories/specializations/countries/provinces) read on hot public
 * pages. Only active, public rows; never user-specific data.
 * Invalidation: model saved/deleted events (registered in
 * AppServiceProvider) forget the matching key immediately; TTL is a
 * backstop. Settings and sitemap were already cached (Phases 1/10).
 */
class PublicDataCache
{
    public const TTL = 3600;

    /** Model class => cache key, for event invalidation. */
    public const INVALIDATION_MAP = [
        Specialization::class => 'public:specializations',
        Country::class => 'public:countries',
        PujaCategory::class => 'public:puja-categories',
        ShopCategory::class => 'public:shop-categories',
        ShopProvince::class => 'public:shop-provinces',
        CourseCategory::class => 'public:course-categories',
        BlogCategory::class => 'public:blog-categories',
        SupportCategory::class => 'public:support-categories',
    ];

    public static function forgetFor(string $modelClass): void
    {
        if (isset(self::INVALIDATION_MAP[$modelClass])) {
            Cache::forget(self::INVALIDATION_MAP[$modelClass]);
        }
    }

    /**
     * Cache plain attribute arrays, never Eloquent objects: serialized
     * model collections do not reliably unserialize from Redis
     * (__PHP_Incomplete_Class). Hydration is query-free.
     */
    private static function rememberModels(string $key, string $model, callable $query): Collection
    {
        $rows = Cache::remember($key, self::TTL,
            fn () => $query()->map(fn ($m) => $m->getAttributes())->all());
        if (! is_array($rows)) {
            Cache::forget($key);
            $rows = $query()->map(fn ($m) => $m->getAttributes())->all();
            Cache::put($key, $rows, self::TTL);
        }

        return $model::hydrate($rows);
    }

    public static function specializations(): Collection
    {
        return self::rememberModels('public:specializations', Specialization::class,
            fn () => Specialization::query()->where('is_active', true)->orderBy('sort_order')->get());
    }

    public static function countries(): Collection
    {
        return self::rememberModels('public:countries', Country::class,
            fn () => Country::query()->active()->get(['id', 'name', 'iso2']));
    }

    public static function pujaCategories(): Collection
    {
        return self::rememberModels('public:puja-categories', PujaCategory::class,
            fn () => PujaCategory::query()->where('is_active', true)->orderBy('sort_order')->get());
    }

    public static function shopCategories(): Collection
    {
        return self::rememberModels('public:shop-categories', ShopCategory::class,
            fn () => ShopCategory::query()->where('is_active', true)->orderBy('sort_order')->get());
    }

    public static function shopProvinces(): Collection
    {
        return self::rememberModels('public:shop-provinces', ShopProvince::class,
            fn () => ShopProvince::query()->where('is_active', true)->orderBy('sort_order')->get());
    }

    public static function courseCategories(): Collection
    {
        return self::rememberModels('public:course-categories', CourseCategory::class,
            fn () => CourseCategory::query()->where('is_active', true)->orderBy('sort_order')->get());
    }

    public static function blogCategories(): Collection
    {
        return self::rememberModels('public:blog-categories', BlogCategory::class,
            fn () => BlogCategory::query()->where('is_active', true)->orderBy('sort_order')->get());
    }

    public static function supportCategories(): Collection
    {
        return self::rememberModels('public:support-categories', SupportCategory::class,
            fn () => SupportCategory::query()->where('is_active', true)->orderBy('sort_order')->get());
    }
}
