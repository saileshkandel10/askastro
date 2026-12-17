<?php
namespace App\Modules\Cms\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Cms\Models\BlogCategory;
use App\Modules\Cms\Models\BlogPost;
use App\Modules\Cms\Models\BlogTag;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Models\HomepageBanner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * CMS pages + blog workflow + homepage banners.
 * Blog workflow: draft -> in_review -> approved -> published/scheduled,
 * archived from any state. Content managers (blog.create/update) draft and
 * submit; publishing/approving requires blog.publish (admin). CMS page
 * publishing requires cms.publish; drafting cms.update.
 */
class CmsService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public static function cleanSlug(string $slug): string
    {
        return Str::slug($slug) ?: throw new InvalidArgumentException('Invalid slug.');
    }

    public static function validCtaUrl(?string $url): bool
    {
        if ($url === null || $url === '') return true;
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) return true;
        return filter_var($url, FILTER_VALIDATE_URL) !== false && str_starts_with($url, 'https://');
    }

    // ---- Pages ----
    public function savePage(User $actor, array $data, ?CmsPage $page = null): CmsPage
    {
        $data['slug'] = self::cleanSlug($data['slug']);
        if ($page?->is_system) $data['slug'] = $page->slug; // system slugs are routes
        $fields = ['slug','page_type','status','canonical_url','og_image','robots','faq_items','sort_order'];
        foreach (['en','ne','hi'] as $l) $fields = [...$fields, "title_$l","body_$l","meta_title_$l","meta_description_$l"];
        $attrs = array_intersect_key($data, array_flip($fields));
        if ($page === null) {
            $attrs['created_by'] = $actor->id;
            $page = CmsPage::create($attrs);
        } else {
            $page->update($attrs);
        }
        $page->update(['updated_by' => $actor->id]);
        $this->snapshot($page, $actor);
        $this->audit->log('cms.page_saved', $page, actor: $actor);
        Cache::forget('seo.sitemap');
        return $page->fresh();
    }

    public function publishPage(User $actor, CmsPage $page, bool $legalReviewed = false): CmsPage
    {
        $page->update([
            'status' => 'published', 'published_at' => now(), 'published_by' => $actor->id,
            // Publishing with explicit legal-reviewed confirmation clears the draft banner.
            'needs_legal_review' => $legalReviewed ? false : $page->needs_legal_review,
        ]);
        $this->snapshot($page, $actor);
        $this->audit->log('cms.page_published', $page, actor: $actor, context: ['legal_reviewed' => $legalReviewed]);
        Cache::forget('seo.sitemap');
        return $page->fresh();
    }

    public function unpublishPage(User $actor, CmsPage $page): CmsPage
    {
        $page->update(['status' => 'draft']);
        $this->audit->log('cms.page_unpublished', $page, actor: $actor);
        Cache::forget('seo.sitemap');
        return $page->fresh();
    }

    private function snapshot(CmsPage $page, User $actor): void
    {
        $version = (int) $page->versions()->max('version') + 1;
        $page->versions()->create([
            'version' => $version, 'created_by' => $actor->id,
            'snapshot' => $page->only(['slug','page_type','status','title_en','title_ne','title_hi','body_en','body_ne','body_hi','faq_items','needs_legal_review']),
        ]);
    }

    public static function presentPage(CmsPage $p, bool $admin = false): array
    {
        $out = [
            'id' => $p->id, 'slug' => $p->slug, 'page_type' => $p->page_type, 'status' => $p->status,
            'title' => $p->localized('title'), 'body' => $p->localized('body'),
            'faq_items' => $p->faq_items ?? [], 'needs_legal_review' => (bool) $p->needs_legal_review,
            'is_system' => (bool) $p->is_system, 'published_at' => $p->published_at?->toIso8601String(),
            'seo' => SeoService::metaForPage($p),
        ];
        if ($admin) {
            foreach (['en','ne','hi'] as $l) {
                $out["title_$l"] = $p->{"title_$l"}; $out["body_$l"] = $p->{"body_$l"};
                $out["meta_title_$l"] = $p->{"meta_title_$l"}; $out["meta_description_$l"] = $p->{"meta_description_$l"};
            }
            $out += ['canonical_url' => $p->canonical_url, 'og_image' => $p->og_image, 'robots' => $p->robots,
                'sort_order' => $p->sort_order, 'updated_at' => $p->updated_at?->toIso8601String(),
                'versions' => $p->versions->map(fn ($v) => ['version' => $v->version, 'created_at' => $v->created_at?->toIso8601String(), 'created_by' => $v->created_by])->all()];
        }
        return $out;
    }

    // ---- Blog ----
    public function savePost(User $actor, array $data, ?BlogPost $post = null): BlogPost
    {
        $data['slug'] = self::cleanSlug($data['slug']);
        $fields = ['slug','category_id','featured_image','canonical_url','robots','scheduled_at'];
        foreach (['en','ne','hi'] as $l) $fields = [...$fields, "title_$l","excerpt_$l","body_$l","meta_title_$l","meta_description_$l"];
        $attrs = array_intersect_key($data, array_flip($fields));
        if ($post === null) {
            $attrs['author_id'] = $data['author_id'] ?? $actor->id;
            $attrs['status'] = 'draft';
            $post = BlogPost::create($attrs);
        } else {
            if (isset($data['author_id'])) $attrs['author_id'] = $data['author_id'];
            // Editing a published post returns it to draft review (honest workflow).
            if ($post->status === 'published' && ! $actor->hasPermission('blog.publish')) $attrs['status'] = 'in_review';
            $post->update($attrs);
        }
        if (array_key_exists('tags', $data)) {
            $ids = collect((array) $data['tags'])->map(function ($name) {
                $name = trim((string) $name);
                if ($name === '') return null;
                return BlogTag::query()->firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id;
            })->filter()->all();
            $post->tags()->sync($ids);
        }
        $this->audit->log('cms.blog_saved', $post, actor: $actor);
        Cache::forget('seo.sitemap');
        return $post->fresh(['category','author','tags']);
    }

    /** Workflow transition with permission checks done by caller + here. */
    public function transitionPost(User $actor, BlogPost $post, string $to, ?string $note = null, ?string $scheduledAt = null): BlogPost
    {
        $allowed = [
            'draft' => ['in_review', 'archived'],
            'in_review' => ['approved', 'draft', 'archived'],
            'approved' => ['published', 'scheduled', 'draft', 'archived'],
            'scheduled' => ['published', 'draft', 'archived'],
            'published' => ['archived', 'draft'],
            'archived' => ['draft'],
        ];
        if (! in_array($to, $allowed[$post->status] ?? [], true)) {
            throw new InvalidArgumentException(__('app.phase10.blog.invalid_transition'));
        }
        if (in_array($to, ['approved','published','scheduled'], true) && ! $actor->hasPermission('blog.publish')) {
            abort(403);
        }
        $attrs = ['status' => $to, 'review_note' => $note];
        if (in_array($to, ['approved','published','scheduled'], true)) $attrs['reviewed_by'] = $actor->id;
        if ($to === 'published') { $attrs['published_at'] = now(); $attrs['scheduled_at'] = null; }
        if ($to === 'scheduled') {
            $when = $scheduledAt ? \Carbon\Carbon::parse($scheduledAt) : $post->scheduled_at;
            if (! $when || $when->isPast()) throw new InvalidArgumentException(__('app.phase10.blog.schedule_future'));
            $attrs['scheduled_at'] = $when; $attrs['published_at'] = $when;
        }
        $post->update($attrs);
        $this->audit->log('cms.blog_'.$to, $post, actor: $actor, context: ['note' => $note]);
        Cache::forget('seo.sitemap');
        return $post->fresh(['category','author','tags']);
    }

    /** Publish due scheduled posts (scheduler + on-read scope already covers visibility). */
    public function publishDuePosts(): int
    {
        return BlogPost::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())
            ->update(['status' => 'published']);
    }

    public static function presentPost(BlogPost $p, bool $admin = false, bool $full = true): array
    {
        $out = [
            'id' => $p->id, 'slug' => $p->slug, 'status' => $p->status,
            'title' => $p->localized('title'), 'excerpt' => $p->localized('excerpt'),
            'featured_image' => $p->featured_image,
            'category' => $p->category ? ['slug' => $p->category->slug, 'name' => $p->category->localized('name')] : null,
            'author' => $p->author ? ['id' => $p->author->id, 'name' => $p->author->name] : null,
            'tags' => $p->tags->map(fn ($t) => ['slug' => $t->slug, 'name' => $t->name])->all(),
            'published_at' => $p->published_at?->toIso8601String(),
            'scheduled_at' => $p->scheduled_at?->toIso8601String(),
            'seo' => SeoService::metaForPost($p),
        ];
        if ($full) $out['body'] = $p->localized('body');
        if ($admin) {
            foreach (['en','ne','hi'] as $l) {
                $out["title_$l"] = $p->{"title_$l"}; $out["excerpt_$l"] = $p->{"excerpt_$l"}; $out["body_$l"] = $p->{"body_$l"};
                $out["meta_title_$l"] = $p->{"meta_title_$l"}; $out["meta_description_$l"] = $p->{"meta_description_$l"};
            }
            $out += ['category_id' => $p->category_id, 'author_id' => $p->author_id, 'canonical_url' => $p->canonical_url,
                'robots' => $p->robots, 'review_note' => $p->review_note, 'views' => (int) $p->views];
        }
        return $out;
    }

    // ---- Banners ----
    public function saveBanner(User $actor, array $data, ?HomepageBanner $banner = null): HomepageBanner
    {
        if (! self::validCtaUrl($data['cta_url'] ?? null)) throw new InvalidArgumentException(__('app.phase10.banner.invalid_cta'));
        $fields = ['placement','section_key','cta_url','image','is_visible','sort_order','starts_at','ends_at'];
        foreach (['en','ne','hi'] as $l) $fields = [...$fields, "title_$l","body_$l","cta_label_$l"];
        $attrs = array_intersect_key($data, array_flip($fields));
        $banner = $banner ? tap($banner)->update($attrs) : HomepageBanner::create($attrs);
        $this->audit->log('cms.banner_saved', $banner, actor: $actor);
        return $banner->fresh();
    }

    public static function presentBanner(HomepageBanner $b, bool $admin = false): array
    {
        $out = [
            'id' => $b->id, 'placement' => $b->placement, 'section_key' => $b->section_key,
            'title' => $b->localized('title'), 'body' => $b->localized('body'),
            'cta_label' => $b->localized('cta_label'), 'cta_url' => $b->cta_url, 'image' => $b->image,
            'is_visible' => (bool) $b->is_visible, 'sort_order' => $b->sort_order,
        ];
        if ($admin) {
            foreach (['en','ne','hi'] as $l) { $out["title_$l"] = $b->{"title_$l"}; $out["body_$l"] = $b->{"body_$l"}; $out["cta_label_$l"] = $b->{"cta_label_$l"}; }
            $out += ['starts_at' => $b->starts_at?->toIso8601String(), 'ends_at' => $b->ends_at?->toIso8601String()];
        }
        return $out;
    }

    /** Homepage payload; empty arrays = current homepage unchanged. */
    public function homepageContent(): array
    {
        try {
            $banners = HomepageBanner::query()->active()->get();
        } catch (\Throwable) {
            return ['announcement' => null, 'hero_banners' => [], 'sections' => []];
        }
        return [
            'announcement' => ($a = $banners->firstWhere('placement', 'announcement')) ? self::presentBanner($a) : null,
            'hero_banners' => $banners->where('placement', 'hero')->map(fn ($b) => self::presentBanner($b))->values()->all(),
            'sections' => $banners->where('placement', 'section')->map(fn ($b) => self::presentBanner($b))->values()->all(),
        ];
    }
}
