<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 10: CMS/blog/banners, coupon engine extension, referrals,
 * memberships, notification delivery/preferences, support tickets. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_pages', function (Blueprint $t) {
            $t->id(); $t->string('slug',120)->unique(); $t->string('page_type',32)->default('custom')->index();
            foreach (['en','ne','hi'] as $l) { $t->string("title_$l")->nullable(); $t->longText("body_$l")->nullable(); $t->string("meta_title_$l")->nullable(); $t->text("meta_description_$l")->nullable(); }
            $t->string('status',16)->default('draft')->index(); // draft|published|archived
            $t->boolean('is_system')->default(false); $t->boolean('needs_legal_review')->default(false);
            $t->string('canonical_url')->nullable(); $t->string('og_image')->nullable(); $t->string('robots',64)->nullable();
            $t->json('faq_items')->nullable(); $t->unsignedInteger('sort_order')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable(); $t->timestamps();
        });
        Schema::create('cms_page_versions', function (Blueprint $t) {
            $t->id(); $t->foreignId('cms_page_id')->constrained('cms_pages')->cascadeOnDelete();
            $t->unsignedInteger('version'); $t->json('snapshot');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
            $t->unique(['cms_page_id','version']);
        });
        Schema::create('blog_categories', function (Blueprint $t) {
            $t->id(); $t->string('slug',120)->unique();
            foreach (['en','ne','hi'] as $l) { $t->string("name_$l")->nullable(); $t->text("description_$l")->nullable(); }
            $t->boolean('is_active')->default(true); $t->unsignedInteger('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('blog_tags', function (Blueprint $t) {
            $t->id(); $t->string('slug',120)->unique(); $t->string('name'); $t->timestamps();
        });
        Schema::create('blog_posts', function (Blueprint $t) {
            $t->id(); $t->string('slug',180)->unique();
            $t->foreignId('category_id')->nullable()->constrained('blog_categories')->nullOnDelete();
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            foreach (['en','ne','hi'] as $l) { $t->string("title_$l")->nullable(); $t->text("excerpt_$l")->nullable(); $t->longText("body_$l")->nullable(); $t->string("meta_title_$l")->nullable(); $t->text("meta_description_$l")->nullable(); }
            $t->string('status',20)->default('draft')->index(); // draft|in_review|approved|published|scheduled|archived
            $t->string('featured_image')->nullable(); $t->string('canonical_url')->nullable(); $t->string('robots',64)->nullable();
            $t->timestamp('published_at')->nullable(); $t->timestamp('scheduled_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete(); $t->text('review_note')->nullable();
            $t->unsignedBigInteger('views')->default(0); $t->timestamps();
            $t->index(['status','published_at']);
        });
        Schema::create('blog_post_tag', function (Blueprint $t) {
            $t->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $t->foreignId('blog_tag_id')->constrained('blog_tags')->cascadeOnDelete();
            $t->primary(['blog_post_id','blog_tag_id']);
        });
        Schema::create('homepage_banners', function (Blueprint $t) {
            $t->id(); $t->string('placement',32)->index(); // announcement|hero|section
            $t->string('section_key',64)->nullable();
            foreach (['en','ne','hi'] as $l) { $t->string("title_$l")->nullable(); $t->text("body_$l")->nullable(); $t->string("cta_label_$l")->nullable(); }
            $t->string('cta_url')->nullable(); $t->string('image')->nullable();
            $t->boolean('is_visible')->default(true); $t->unsignedInteger('sort_order')->default(0);
            $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable(); $t->timestamps();
        });
        // Coupon engine extension
        Schema::table('coupons', function (Blueprint $t) {
            $t->json('scopes')->nullable(); $t->boolean('first_time_only')->default(false);
            $t->string('country_code',2)->nullable(); $t->string('currency',3)->nullable();
            $t->json('eligible_user_ids')->nullable(); $t->string('campaign')->nullable()->index();
            $t->boolean('stackable')->default(false);
        });
        Schema::table('coupon_redemptions', function (Blueprint $t) {
            $t->string('scope',32)->default('shop')->index();
            $t->string('reference_type')->nullable(); $t->unsignedBigInteger('reference_id')->nullable();
            $t->unsignedBigInteger('gross_paisa')->default(0); $t->string('coupon_code',60)->nullable();
            $t->index(['reference_type','reference_id']);
        });
        Schema::table('puja_bookings', function (Blueprint $t) {
            $t->unsignedBigInteger('gross_total_paisa')->default(0); $t->unsignedBigInteger('discount_paisa')->default(0);
            $t->string('coupon_code',60)->nullable();
        });
        Schema::table('course_enrollments', function (Blueprint $t) {
            $t->unsignedBigInteger('gross_price_paisa')->default(0); $t->unsignedBigInteger('discount_paisa')->default(0);
            $t->string('coupon_code',60)->nullable(); $t->string('discount_source',32)->nullable();
        });
        // Referrals
        Schema::create('referral_codes', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->string('code',32)->unique(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('referrals', function (Blueprint $t) {
            $t->id(); $t->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('referee_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->string('code',32); $t->string('status',20)->default('pending')->index(); // pending|qualified|rewarded|flagged|void
            $t->json('flags')->nullable(); $t->string('signup_ip',64)->nullable(); $t->string('device_hash',64)->nullable();
            $t->string('qualifying_event')->nullable(); $t->string('qualifying_reference')->nullable();
            $t->unsignedBigInteger('referrer_reward_paisa')->default(0); $t->unsignedBigInteger('referee_reward_paisa')->default(0);
            $t->timestamp('qualified_at')->nullable(); $t->timestamp('rewarded_at')->nullable();
            $t->string('void_reason')->nullable(); $t->timestamps();
        });
        // Memberships
        Schema::create('membership_plans', function (Blueprint $t) {
            $t->id(); $t->string('slug',64)->unique(); $t->string('tier',16)->index(); // free|premium|vip
            foreach (['en','ne','hi'] as $l) { $t->string("name_$l")->nullable(); $t->text("description_$l")->nullable(); }
            $t->unsignedBigInteger('price_paisa')->default(0); $t->string('currency',3)->default('NPR');
            $t->unsignedInteger('duration_days')->default(30); $t->json('benefits')->nullable();
            $t->boolean('is_active')->default(true); $t->unsignedInteger('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('memberships', function (Blueprint $t) {
            $t->id(); $t->uuid('uuid')->unique(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('plan_id')->constrained('membership_plans')->restrictOnDelete();
            $t->string('status',20)->default('active')->index(); // active|cancelled|expired
            $t->timestamp('starts_at'); $t->timestamp('ends_at'); $t->timestamp('cancelled_at')->nullable();
            $t->boolean('auto_renew')->default(false);
            $t->unsignedBigInteger('price_snapshot_paisa')->default(0); $t->unsignedBigInteger('discount_paisa')->default(0);
            $t->string('coupon_code',60)->nullable(); $t->json('benefits_snapshot')->nullable();
            $t->string('payment_reference',120)->nullable()->unique(); $t->unsignedBigInteger('journal_entry_id')->nullable();
            $t->timestamp('expiry_notified_at')->nullable(); $t->timestamps();
            $t->index(['user_id','status','ends_at']);
        });
        Schema::table('ai_messages', function (Blueprint $t) {
            $t->unsignedBigInteger('membership_id')->nullable()->index();
        });
        // Notification delivery / preferences / push
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('channel',16); $t->string('category',32); $t->boolean('enabled')->default(true);
            $t->timestamp('consent_at')->nullable(); $t->timestamps();
            $t->unique(['user_id','channel','category']);
        });
        Schema::create('notification_deliveries', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('channel',16)->index(); $t->string('category',32)->default('general');
            $t->string('template_key')->nullable(); $t->string('recipient')->nullable();
            $t->string('locale',8)->default('en'); $t->string('subject')->nullable(); $t->text('body')->nullable();
            $t->string('status',32)->index(); // sent|failed|skipped_unconfigured|skipped_preference|queued
            $t->unsignedInteger('attempts')->default(0); $t->text('error')->nullable(); $t->json('metadata')->nullable();
            $t->timestamp('sent_at')->nullable(); $t->timestamps();
        });
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('endpoint_hash',64)->unique(); $t->text('endpoint'); $t->json('keys')->nullable();
            $t->string('user_agent')->nullable(); $t->timestamps();
        });
        // Support
        Schema::create('support_categories', function (Blueprint $t) {
            $t->id(); $t->string('slug',64)->unique();
            foreach (['en','ne','hi'] as $l) { $t->string("name_$l")->nullable(); }
            $t->unsignedInteger('sla_hours')->default(48); $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id(); $t->uuid('uuid')->unique(); $t->string('reference',24)->unique();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('guest_name')->nullable(); $t->string('guest_email')->nullable();
            $t->foreignId('category_id')->nullable()->constrained('support_categories')->nullOnDelete();
            $t->string('subject'); $t->string('priority',16)->default('normal')->index();
            $t->string('status',20)->default('open')->index(); // open|pending|in_progress|resolved|closed
            $t->string('source',16)->default('web');
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('sla_due_at')->nullable(); $t->timestamp('first_response_at')->nullable();
            $t->timestamp('resolved_at')->nullable(); $t->timestamp('closed_at')->nullable();
            $t->unsignedTinyInteger('satisfaction_rating')->nullable(); $t->text('satisfaction_comment')->nullable();
            $t->timestamps(); $t->index(['user_id','status']);
        });
        Schema::create('support_messages', function (Blueprint $t) {
            $t->id(); $t->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body'); $t->boolean('is_internal')->default(false); $t->boolean('is_staff')->default(false);
            $t->timestamps();
        });
        Schema::create('support_attachments', function (Blueprint $t) {
            $t->id(); $t->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $t->foreignId('message_id')->nullable()->constrained('support_messages')->nullOnDelete();
            $t->string('disk')->default('local'); $t->string('path'); $t->string('original_name');
            $t->string('mime')->nullable(); $t->unsignedBigInteger('size')->default(0); $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['support_attachments','support_messages','support_tickets','support_categories','push_subscriptions','notification_deliveries','notification_preferences','memberships','membership_plans','referrals','referral_codes','homepage_banners','blog_post_tag','blog_posts','blog_tags','blog_categories','cms_page_versions','cms_pages'] as $x) Schema::dropIfExists($x);
        Schema::table('ai_messages', fn (Blueprint $t) => $t->dropColumn('membership_id'));
        Schema::table('course_enrollments', fn (Blueprint $t) => $t->dropColumn(['gross_price_paisa','discount_paisa','coupon_code','discount_source']));
        Schema::table('puja_bookings', fn (Blueprint $t) => $t->dropColumn(['gross_total_paisa','discount_paisa','coupon_code']));
        Schema::table('coupon_redemptions', fn (Blueprint $t) => $t->dropColumn(['scope','reference_type','reference_id','gross_paisa','coupon_code']));
        Schema::table('coupons', fn (Blueprint $t) => $t->dropColumn(['scopes','first_time_only','country_code','currency','eligible_user_ids','campaign','stackable']));
    }
};
