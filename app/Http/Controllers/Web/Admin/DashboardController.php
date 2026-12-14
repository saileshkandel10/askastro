<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Services\AdminDashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly AdminDashboardService $dashboard) {}

    public function __invoke(Request $request): Response
    {
        $query = trim((string) $request->query('q', ''));

        return Inertia::render('Admin/Dashboard', [
            ...$this->dashboard->overview(),
            'search' => [
                'query' => $query,
                'results' => $query !== '' ? $this->dashboard->search($query, $request->user()) : null,
            ],
        ]);
    }
}
