<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11: TOTP MFA columns on users + justified hot-path indexes.
 * Idempotent (hasColumn / index-existence checks) so it is safe to
 * re-run on the Vercel preview boot and on partially migrated DBs.
 * Index rationale is documented in docs/PHASE_11.md.
 */
return new class extends Migration
{
    /** @var array<string, list<array{0: list<string>, 1: string}>> table => [columns, index name] */
    private array $indexes = [
        // Marketplace: public listing filters status/visibility/presence
        // and sorts by rating; profile lookup by user.
        'astrologer_profiles' => [
            [['status', 'is_active', 'is_visible', 'online_status'], 'idx_astro_public_presence'],
            [['status', 'rating_average'], 'idx_astro_status_rating'],
        ],
        // Shop catalog: published products by category/vendor, newest.
        'shop_products' => [
            [['status', 'category_id', 'created_at'], 'idx_shop_prod_status_cat'],
            [['status', 'vendor_id', 'created_at'], 'idx_shop_prod_status_vendor'],
        ],
        'shop_orders' => [
            [['customer_id', 'status', 'created_at'], 'idx_shop_orders_user_status'],
            [['status', 'created_at'], 'idx_shop_orders_status_created'],
        ],
        // Courses catalog + learner/instructor lists.
        'courses' => [
            [['status', 'category_id', 'created_at'], 'idx_courses_status_cat'],
            [['instructor_id', 'status'], 'idx_courses_instructor_status'],
        ],
        'course_enrollments' => [
            [['user_id', 'status', 'created_at'], 'idx_enroll_user_status'],
            [['course_id', 'status'], 'idx_enroll_course_status'],
        ],
        // e-Puja catalog + booking lists.
        'puja_services' => [
            [['is_active', 'category_id', 'sort_order'], 'idx_puja_svc_active_cat'],
        ],
        'puja_bookings' => [
            [['customer_id', 'status', 'created_at'], 'idx_puja_book_user_status'],
            [['status', 'scheduled_start_at'], 'idx_puja_book_status_sched'],
        ],
        // Admin/support/notification lists.
        'support_tickets' => [
            [['status', 'priority', 'created_at'], 'idx_support_status_prio'],
            [['user_id', 'status', 'created_at'], 'idx_support_user_status'],
            [['assigned_to', 'status'], 'idx_support_assignee_status'],
        ],
        'notification_deliveries' => [
            [['user_id', 'channel', 'status', 'created_at'], 'idx_notif_deliv_user_chan'],
            [['status', 'created_at'], 'idx_notif_deliv_status_created'],
        ],
        'blog_posts' => [
            [['status', 'published_at'], 'idx_blog_status_published'],
            [['category_id', 'status', 'published_at'], 'idx_blog_cat_status_pub'],
        ],
        'consultation_sessions' => [
            [['state', 'created_at'], 'idx_consult_state_created'],
        ],
        'payments' => [
            [['user_id', 'status', 'created_at'], 'idx_payments_user_status'],
            [['status', 'created_at'], 'idx_payments_status_created'],
        ],
        'audit_logs' => [
            [['actor_id', 'created_at'], 'idx_audit_actor_created'],
            [['action', 'created_at'], 'idx_audit_action_created'],
        ],
        'push_subscriptions' => [
            [['user_id', 'created_at'], 'idx_push_subs_user'],
        ],
    ];

    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'two_factor_secret')) {
                    $table->text('two_factor_secret')->nullable();
                }
                if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                    $table->text('two_factor_recovery_codes')->nullable();
                }
                if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                    $table->timestamp('two_factor_confirmed_at')->nullable();
                }
                if (! Schema::hasColumn('users', 'two_factor_last_timestep')) {
                    $table->unsignedBigInteger('two_factor_last_timestep')->nullable();
                }
            });
        }

        foreach ($this->indexes as $table => $definitions) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existing = collect(Schema::getIndexes($table))->pluck('name')->all();
            foreach ($definitions as [$columns, $name]) {
                if (in_array($name, $existing, true)) {
                    continue;
                }
                if (collect($columns)->contains(fn ($c) => ! Schema::hasColumn($table, $c))) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $definitions) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existing = collect(Schema::getIndexes($table))->pluck('name')->all();
            foreach ($definitions as [$columns, $name]) {
                if (in_array($name, $existing, true)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_timestep'] as $column) {
                    if (Schema::hasColumn('users', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
