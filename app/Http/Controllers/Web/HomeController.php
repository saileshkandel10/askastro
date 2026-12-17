<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Modules\Cms\Services\CmsService;
use Inertia\Inertia;
use Inertia\Response;
class HomeController extends Controller
{
    public function __invoke(CmsService $cms): Response
    {
        // Phase 10 admin-managed banners/sections; empty = current homepage.
        return Inertia::render('Home', ['homepage' => $cms->homepageContent()]);
    }
}
