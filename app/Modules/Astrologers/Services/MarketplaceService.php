<?php

namespace App\Modules\Astrologers\Services;

use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Public marketplace queries. Only approved + active + visible profiles
 * are ever returned. All filters run as real database queries.
 */
class MarketplaceService
{
    /**
     * @param  array<string, mixed>  $filters  q, specialization, language, online,
     *                                         service, min_price, max_price (paisa),
     *                                         min_rating, min_experience, country_id, sort
     */
    public function search(array $filters, int $perPage = 12): LengthAwarePaginator
    {
        $query = AstrologerProfile::query()->public()
            ->with(['specializations', 'languages', 'pricing', 'country', 'user'])
            ->withCount('publishedReviews');

        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $filters['q'])).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('display_name', 'like', $term)
                    ->orWhere('headline', 'like', $term)
                    ->orWhere('bio', 'like', $term)
                    ->orWhereHas('specializations', fn (Builder $s) => $s
                        ->where('name_en', 'like', $term)
                        ->orWhere('name_ne', 'like', $term)
                        ->orWhere('name_hi', 'like', $term));
            });
        }
        if (! empty($filters['specialization'])) {
            $query->whereHas('specializations', fn (Builder $s) => $s->where('slug', $filters['specialization']));
        }
        if (! empty($filters['language'])) {
            $query->whereHas('languages', fn (Builder $l) => $l->where('language_code', $filters['language']));
        }
        if (! empty($filters['online'])) {
            $query->where('online_status', 'online');
        }
        if (! empty($filters['country_id'])) {
            $query->where('country_id', (int) $filters['country_id']);
        }
        if (isset($filters['min_rating']) && $filters['min_rating'] !== '') {
            $query->where('rating_average', '>=', (float) $filters['min_rating']);
        }
        if (isset($filters['min_experience']) && $filters['min_experience'] !== '') {
            $query->where('experience_years', '>=', (int) $filters['min_experience']);
        }
        $service = in_array($filters['service'] ?? null, AstrologerProfile::SERVICES, true) ? $filters['service'] : null;
        if ($service) {
            $query->whereHas('pricing', fn (Builder $p) => $p->where('service', $service)->where('is_active', true));
        }
        if (isset($filters['min_price']) && $filters['min_price'] !== '') {
            $query->whereHas('pricing', fn (Builder $p) => $p
                ->when($service, fn (Builder $x) => $x->where('service', $service))
                ->where('is_active', true)->where('rate_paisa', '>=', (int) $filters['min_price']));
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== '') {
            $query->whereHas('pricing', fn (Builder $p) => $p
                ->when($service, fn (Builder $x) => $x->where('service', $service))
                ->where('is_active', true)->where('rate_paisa', '<=', (int) $filters['max_price']));
        }

        $priceSubquery = fn (string $dir) => '(SELECT '.($dir === 'asc' ? 'MIN' : 'MAX').'(rate_paisa) FROM astrologer_pricing WHERE astrologer_pricing.astrologer_profile_id = astrologer_profiles.id AND is_active = 1'
            .($service ? " AND service = '{$service}'" : '').')';

        match ($filters['sort'] ?? 'recommended') {
            'price_asc' => $query->orderByRaw($priceSubquery('asc').' IS NULL, '.$priceSubquery('asc').' ASC'),
            'price_desc' => $query->orderByRaw($priceSubquery('desc').' DESC'),
            'rating' => $query->orderByDesc('rating_average')->orderByDesc('rating_count'),
            'experience' => $query->orderByDesc('experience_years'),
            'newest' => $query->orderByDesc('approved_at')->orderByDesc('id'),
            default => $query->orderByRaw("CASE online_status WHEN 'online' THEN 0 WHEN 'busy' THEN 1 ELSE 2 END")
                ->orderByDesc('rating_average')->orderByDesc('rating_count')->orderByDesc('experience_years'),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    public function findPublicBySlug(string $slug): ?AstrologerProfile
    {
        return AstrologerProfile::query()->public()->where('slug', $slug)
            ->with(['specializations', 'languages', 'pricing', 'country', 'user', 'schedule'])
            ->withCount('publishedReviews')
            ->first();
    }
}
