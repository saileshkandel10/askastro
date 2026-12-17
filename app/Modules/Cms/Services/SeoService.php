<?php
namespace App\Modules\Cms\Services;

use App\Modules\Cms\Models\BlogPost;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * SEO: per-page meta (initial HTML head via SeoMiddleware + blade),
 * sitemap.xml (cached 1h, invalidated on content save), robots.txt,
 * JSON-LD structured data, noindex for private areas.
 */
class SeoService
{
    public const PRIVATE_PREFIXES = ['admin', 'dashboard', 'astrologer/dashboard', 'profile', 'wallet', 'consultations', 'support', 'membership', 'referrals', 'notifications', 'login', 'register', 'password', 'e-puja/bookings', 'shop/orders', 'shop/checkout', 'shop/cart', 'courses/my-learning', 'courses/learn', 'courses/instructor', 'ai-astro'];

    public function __construct(private readonly SettingsService $settings) {}

    public function siteName(): string { return (string) $this->settings->get('platform.name', 'ASK ASTRO'); }

    public static function metaForPage(CmsPage $p): array
    {
        return [
            'title' => $p->localized('meta_title') ?: $p->localized('title'),
            'description' => $p->localized('meta_description') ?: Str::limit(strip_tags((string) $p->localized('body')), 160),
            'canonical' => $p->canonical_url ?: url('/'.$p->slug),
            'og_image' => $p->og_image, 'robots' => $p->robots ?: 'index,follow',
            'type' => 'website',
        ];
    }

    public static function metaForPost(BlogPost $p): array
    {
        return [
            'title' => $p->localized('meta_title') ?: $p->localized('title'),
            'description' => $p->localized('meta_description') ?: $p->localized('excerpt') ?: Str::limit(strip_tags((string) $p->localized('body')), 160),
            'canonical' => $p->canonical_url ?: url('/blog/'.$p->slug),
            'og_image' => $p->featured_image, 'robots' => $p->robots ?: 'index,follow',
            'type' => 'article',
        ];
    }

    /** Meta for the current request path (blade head). Never throws. */
    public function metaForRequest(Request $request): array
    {
        $path = trim($request->path(), '/');
        $meta = [
            'title' => $this->siteName(),
            'description' => (string) ($this->settings->get('general.tagline', '') ?: __('app.tagline')),
            'canonical' => url('/'.$path), 'og_image' => null,
            'robots' => 'index,follow', 'type' => 'website', 'json_ld' => [$this->organizationLd(), $this->websiteLd()],
        ];
        foreach (self::PRIVATE_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                $meta['robots'] = 'noindex,nofollow';
                return $meta;
            }
        }
        try {
            if (Schema::hasTable('cms_pages') && $path !== '' && ! str_contains($path, '/')) {
                $page = CmsPage::query()->published()->where('slug', $path)->first();
                if ($page) {
                    $meta = [...$meta, ...self::metaForPage($page)];
                    if (! empty($page->faq_items)) $meta['json_ld'][] = $this->faqLd($page->faq_items);
                    return $meta;
                }
            }
            if (Schema::hasTable('blog_posts') && str_starts_with($path, 'blog/')) {
                $post = BlogPost::query()->public()->with('author')->where('slug', Str::after($path, 'blog/'))->first();
                if ($post) {
                    $meta = [...$meta, ...self::metaForPost($post)];
                    $meta['json_ld'][] = $this->articleLd($post);
                    return $meta;
                }
            }
            // Product / course structured data where applicable.
            if (str_starts_with($path, 'shop/') && Schema::hasTable('shop_products')) {
                $row = DB::table('shop_products')->where('slug', Str::after($path, 'shop/'))->where('status', 'published')->first();
                if ($row) {
                    $meta['title'] = $row->seo_title ?: $row->name_en;
                    $meta['description'] = $row->seo_description ?: Str::limit(strip_tags((string) $row->description_en), 160);
                    $meta['type'] = 'product';
                    $meta['json_ld'][] = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $row->name_en,
                        'description' => $meta['description'], 'url' => $meta['canonical']];
                }
            }
            if (str_starts_with($path, 'courses/') && Schema::hasTable('courses')) {
                $row = DB::table('courses')->where('slug', Str::after($path, 'courses/'))->where('status', 'published')->first();
                if ($row) {
                    $meta['title'] = $row->title_en;
                    $meta['description'] = Str::limit(strip_tags((string) $row->description_en), 160);
                    $meta['json_ld'][] = ['@context' => 'https://schema.org', '@type' => 'Course', 'name' => $row->title_en,
                        'description' => $meta['description'], 'url' => $meta['canonical'],
                        'provider' => ['@type' => 'Organization', 'name' => $this->siteName()]];
                }
            }
        } catch (\Throwable) {
            // SEO must never break page rendering.
        }
        return $meta;
    }

    public function organizationLd(): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $this->siteName(), 'url' => url('/')];
    }
    public function websiteLd(): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $this->siteName(), 'url' => url('/')];
    }
    public function articleLd(BlogPost $p): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $p->localized('title'),
            'description' => self::metaForPost($p)['description'], 'url' => url('/blog/'.$p->slug),
            'datePublished' => $p->published_at?->toIso8601String(),
            'author' => ['@type' => 'Person', 'name' => $p->author?->name ?? $this->siteName()],
            'publisher' => ['@type' => 'Organization', 'name' => $this->siteName()]];
    }
    public function faqLd(array $items): array
    {
        $locale = app()->getLocale();
        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => collect($items)->map(fn ($i) => [
            '@type' => 'Question', 'name' => $i['question_'.$locale] ?? $i['question_en'] ?? ($i['question'] ?? ''),
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $i['answer_'.$locale] ?? $i['answer_en'] ?? ($i['answer'] ?? '')],
        ])->all()];
    }

    /** @return list<array{loc:string,lastmod:?string}> */
    public function sitemapUrls(): array
    {
        return Cache::remember('seo.sitemap', 3600, function () {
            $urls = [];
            $add = function (string $path, $lastmod = null) use (&$urls) {
                $urls[] = ['loc' => url($path), 'lastmod' => $lastmod ? \Carbon\Carbon::parse($lastmod)->toAtomString() : null];
            };
            foreach (['/', '/astrologers', '/e-puja', '/shop', '/courses', '/blog', '/horoscope', '/live', '/ai-astro', '/membership'] as $p) $add($p);
            $safe = function (string $table, callable $fn) {
                if (Schema::hasTable($table)) { try { $fn(); } catch (\Throwable) {} }
            };
            $safe('cms_pages', function () use ($add) {
                foreach (CmsPage::query()->published()->get() as $p) $add('/'.$p->slug, $p->updated_at);
            });
            $safe('blog_posts', function () use ($add) {
                foreach (BlogPost::query()->public()->get() as $p) $add('/blog/'.$p->slug, $p->updated_at);
            });
            $safe('astrologer_profiles', function () use ($add) {
                foreach (DB::table('astrologer_profiles')->where('status', 'approved')->where('is_visible', true)->get(['slug','updated_at']) as $r) $add('/astrologers/'.$r->slug, $r->updated_at);
            });
            $safe('puja_services', function () use ($add) {
                foreach (DB::table('puja_services')->where('is_active', true)->get(['slug','updated_at']) as $r) $add('/e-puja/'.$r->slug, $r->updated_at);
            });
            $safe('shop_products', function () use ($add) {
                foreach (DB::table('shop_products')->where('status', 'published')->get(['slug','updated_at']) as $r) $add('/shop/'.$r->slug, $r->updated_at);
            });
            $safe('courses', function () use ($add) {
                foreach (DB::table('courses')->where('status', 'published')->get(['slug','updated_at']) as $r) $add('/courses/'.$r->slug, $r->updated_at);
            });
            foreach (['daily','weekly','monthly','yearly'] as $period) {
                foreach (['aries','taurus','gemini','cancer','leo','virgo','libra','scorpio','sagittarius','capricorn','aquarius','pisces'] as $sign) {
                    $add("/horoscope/$period/$sign");
                }
            }
            return collect($urls)->unique('loc')->values()->all();
        });
    }

    public function sitemapXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($this->sitemapUrls() as $u) {
            $xml .= '  <url><loc>'.e($u['loc']).'</loc>'.($u['lastmod'] ? '<lastmod>'.$u['lastmod'].'</lastmod>' : '').'</url>'."\n";
        }
        return $xml.'</urlset>'."\n";
    }

    public function robotsTxt(): string
    {
        $lines = ['User-agent: *'];
        foreach (self::PRIVATE_PREFIXES as $p) $lines[] = 'Disallow: /'.$p;
        $lines[] = 'Disallow: /api/';
        $lines[] = 'Allow: /';
        $lines[] = 'Sitemap: '.url('/sitemap.xml');
        return implode("\n", $lines)."\n";
    }
}
