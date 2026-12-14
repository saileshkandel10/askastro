<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Shared helpers for admin panel controllers. */
abstract class AdminController extends Controller
{
    /**
     * Paginator prop shape consumed by DataTable + Pagination components.
     *
     * @param  callable(mixed): array<string, mixed>  $map
     * @return array<string, mixed>
     */
    protected function paginated(LengthAwarePaginator $paginator, callable $map): array
    {
        return [
            'data' => collect($paginator->items())->map($map)->values()->all(),
            'links' => $paginator->linkCollection()->map(fn (array $link) => [
                'url' => $link['url'],
                // Strip Laravel's &laquo; Previous / Next &raquo; wording; the
                // Pagination component renders translated prev/next labels.
                'label' => trim(str_replace(['&laquo;', '&raquo;', 'Previous', 'Next'], '', $link['label'])),
                'active' => $link['active'],
            ])->all(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }

    protected function perPage(Request $request): int
    {
        return min(max((int) $request->query('per_page', 15), 5), 100);
    }

    /** Escape LIKE wildcards in a user search term. */
    protected function like(string $term): string
    {
        return '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($term)).'%';
    }

    protected function saved(string $messageKey = 'app.admin.saved_record'): RedirectResponse
    {
        return back()->with('success', __($messageKey));
    }
}
