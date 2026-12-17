<?php
namespace App\Http\Controllers\Web\Phase10;

use App\Http\Controllers\Controller;
use App\Modules\Cms\Models\BlogCategory;
use App\Modules\Cms\Models\BlogPost;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Services\CmsService;
use App\Modules\Cms\Services\SeoService;
use App\Modules\Marketing\Models\MembershipPlan;
use App\Modules\Marketing\Services\MembershipService;
use App\Modules\Support\Models\SupportCategory;
use App\Modules\Support\Services\SupportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

/** Phase 10 public surfaces: CMS pages, blog, contact, SEO files. */
class PublicController extends Controller
{
    public function __construct(
        private readonly CmsService $cms,
        private readonly SeoService $seo,
        private readonly SupportService $support,
    ) {}

    public function page(string $slug)
    {
        $page = CmsPage::query()->published()->where('slug', $slug)->first();
        abort_unless($page, 404);
        return Inertia::render('Cms/Page', [
            'page' => CmsService::presentPage($page),
            'supportCategories' => $slug === 'contact'
                ? SupportCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
                    ->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->localized('name')])->all()
                : [],
        ]);
    }

    public function blogIndex(Request $request)
    {
        $this->cms->publishDuePosts();
        $query = BlogPost::query()->public()->with(['category','author','tags'])->latest('published_at');
        if ($request->filled('category')) $query->whereHas('category', fn ($q) => $q->where('slug', $request->string('category')));
        if ($request->filled('tag')) $query->whereHas('tags', fn ($q) => $q->where('slug', $request->string('tag')));
        if ($request->filled('search')) {
            $s = '%'.$request->string('search').'%';
            $query->where(fn ($w) => $w->where('title_en', 'like', $s)->orWhere('title_ne', 'like', $s)->orWhere('title_hi', 'like', $s));
        }
        $posts = $query->paginate(12)->withQueryString();
        return Inertia::render('Cms/BlogIndex', [
            'posts' => collect($posts->items())->map(fn ($p) => CmsService::presentPost($p, full: false))->all(),
            'pagination' => ['current_page' => $posts->currentPage(), 'last_page' => $posts->lastPage(), 'total' => $posts->total()],
            'categories' => BlogCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($c) => ['slug' => $c->slug, 'name' => $c->localized('name')])->all(),
            'filters' => $request->only(['category','tag','search']),
        ]);
    }

    public function blogShow(string $slug)
    {
        $this->cms->publishDuePosts();
        $post = BlogPost::query()->public()->with(['category','author','tags'])->where('slug', $slug)->first();
        abort_unless($post, 404);
        $post->increment('views');
        $related = BlogPost::query()->public()->with(['category','author','tags'])
            ->where('id', '!=', $post->id)
            ->when($post->category_id, fn ($q) => $q->where('category_id', $post->category_id))
            ->latest('published_at')->limit(3)->get();
        return Inertia::render('Cms/BlogShow', [
            'post' => CmsService::presentPost($post),
            'related' => $related->map(fn ($p) => CmsService::presentPost($p, full: false))->all(),
        ]);
    }

    public function blogFeed()
    {
        $posts = BlogPost::query()->public()->with('author')->latest('published_at')->limit(50)->get();
        $items = $posts->map(function ($p) {
            return '<item><title>'.e($p->localized('title')).'</title><link>'.e(url('/blog/'.$p->slug)).'</link>'
                .'<guid>'.e(url('/blog/'.$p->slug)).'</guid><pubDate>'.optional($p->published_at)->toRfc2822String().'</pubDate>'
                .'<description>'.e($p->localized('excerpt') ?: '').'</description></item>';
        })->implode("\n");
        $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel>'
            .'<title>'.e($this->seo->siteName()).' Blog</title><link>'.e(url('/blog')).'</link>'
            .'<description>'.e(__('app.phase10.blog.title')).'</description>'.$items.'</channel></rss>';
        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    /** Contact form -> support ticket (stored + admin inbox; no fake email). */
    public function contactStore(Request $request)
    {
        $data = $request->validate([
            'name' => [$request->user() ? 'nullable' : 'required', 'string', 'max:255'],
            'email' => [$request->user() ? 'nullable' : 'required', 'email', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:support_categories,id'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240'],
        ]);
        $ticket = $this->support->createTicket($request->user(), [...$data, 'source' => 'contact'],
            $request->file('attachments') ?? []);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => true, 'data' => ['ticket' => SupportService::present($ticket)],
                'message' => __('app.phase10.contact.sent')], 201);
        }
        return back()->with('success', __('app.phase10.contact.sent').' ('.$ticket->reference.')');
    }

    public function membershipPage(Request $request, MembershipService $memberships)
    {
        $user = $request->user();
        return Inertia::render('Marketing/Membership', [
            'plans' => MembershipPlan::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($p) => MembershipService::presentPlan($p))->all(),
            'current' => $user && ($m = $memberships->activeMembership($user)) ? MembershipService::present($m) : null,
            'history' => $user ? $user->memberships()->with('plan')->latest('id')->limit(20)->get()
                ->map(fn ($m) => MembershipService::present($m))->all() : [],
        ]);
    }

    public function sitemap()
    {
        abort_unless((bool) app(\App\Modules\Settings\Services\SettingsService::class)->get('seo.sitemap_enabled', true), 404);
        return response($this->seo->sitemapXml(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots()
    {
        return response($this->seo->robotsTxt(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
