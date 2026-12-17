<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 — e-Puja marketplace.
 *
 * Catalog (categories/services/packages/add-ons) is admin-managed; no
 * services are seeded as real offerings. Provider KYC documents live on
 * the private disk and payout details are encrypted at rest. Bookings
 * snapshot price, policy, service and provider at booking/payment time
 * so later catalog edits never rewrite history. Money is integer paisa
 * and moves only through the Phase 3 ledger (wallet hold -> capture /
 * release); wallet_hold_id links the booking to its hold.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puja_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            $table->string('icon', 60)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('puja_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('puja_categories')->cascadeOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->unsignedBigInteger('base_price_paisa')->default(0);
            $table->string('currency', 3)->default('NPR');
            $table->json('modes')->nullable(); // ["online","offline"]
            $table->text('materials_en')->nullable();
            $table->text('materials_ne')->nullable();
            $table->text('materials_hi')->nullable();
            $table->text('location_requirements')->nullable();
            $table->json('regions')->nullable(); // empty/null = everywhere
            $table->text('cancellation_policy')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['category_id', 'is_active', 'sort_order'], 'puja_services_category_active_idx');
        });

        Schema::create('puja_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('puja_services')->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->text('materials_en')->nullable();
            $table->text('materials_ne')->nullable();
            $table->text('materials_hi')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['service_id', 'slug']);
        });

        Schema::create('puja_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('puja_services')->cascadeOnDelete();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('puja_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            // draft|submitted|under_review|needs_correction|approved|rejected|suspended
            $table->string('status', 24)->default('draft')->index();
            $table->string('display_name')->nullable();
            $table->text('bio')->nullable();
            $table->json('skills')->nullable();
            $table->json('languages')->nullable();
            $table->json('service_areas')->nullable();
            $table->json('modes')->nullable();
            $table->json('weekly_availability')->nullable(); // {mon:[["06:00","12:00"]],...}
            $table->json('unavailable_dates')->nullable(); // ["2026-12-20",...]
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->boolean('is_available')->default(true);
            $table->string('payout_method', 40)->nullable();
            $table->text('payout_details')->nullable(); // encrypted cast
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('puja_provider_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('puja_providers')->cascadeOnDelete();
            $table->string('type', 40); // identity|certificate|other
            $table->string('disk', 32)->default('local'); // private
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('status', 20)->default('uploaded');
            $table->timestamps();
        });

        Schema::create('puja_provider_services', function (Blueprint $table) {
            $table->foreignId('provider_id')->constrained('puja_providers')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('puja_services')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['provider_id', 'service_id']);
        });

        Schema::create('puja_bookings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 24)->unique();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('puja_providers')->nullOnDelete();
            $table->foreignId('service_id')->constrained('puja_services')->restrictOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('puja_packages')->nullOnDelete();
            // PENDING_PAYMENT|CONFIRMED|AWAITING_ASSIGNMENT|ASSIGNED|SCHEDULED|
            // IN_PROGRESS|COMPLETED|CANCELLED|REFUNDED|DISPUTED
            $table->string('status', 24)->default('PENDING_PAYMENT')->index();
            $table->string('mode', 16); // online|offline
            $table->timestamp('scheduled_start_at')->index();
            $table->timestamp('scheduled_end_at');
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->text('location_address')->nullable();
            $table->string('location_city')->nullable();
            $table->string('region')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->json('family_details')->nullable();
            $table->json('sankalp_details')->nullable();
            $table->text('instructions')->nullable();
            $table->string('currency', 3)->default('NPR');
            $table->unsignedBigInteger('base_price_paisa')->default(0);
            $table->unsignedBigInteger('package_price_paisa')->default(0);
            $table->unsignedBigInteger('addons_total_paisa')->default(0);
            $table->unsignedBigInteger('total_paisa')->default(0);
            $table->json('service_snapshot')->nullable();
            $table->json('policy_snapshot')->nullable();
            $table->json('commission_snapshot')->nullable();
            $table->json('provider_snapshot')->nullable();
            $table->foreignId('wallet_hold_id')->nullable()->constrained('wallet_holds')->nullOnDelete();
            // unpaid|held|captured|partially_refunded|refunded|released
            $table->string('payment_status', 24)->default('unpaid');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->unsignedBigInteger('refund_paisa')->default(0);
            $table->unsignedBigInteger('cancellation_fee_paisa')->default(0);
            $table->timestamp('refunded_at')->nullable();
            $table->text('dispute_reason')->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->text('dispute_resolution')->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['provider_id', 'scheduled_start_at', 'scheduled_end_at'], 'puja_bookings_provider_schedule_idx');
            $table->index(['customer_id', 'status', 'created_at'], 'puja_bookings_customer_status_idx');
        });

        Schema::create('puja_booking_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('puja_bookings')->cascadeOnDelete();
            $table->foreignId('addon_id')->nullable()->constrained('puja_addons')->nullOnDelete();
            $table->string('name_snapshot');
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
        });

        Schema::create('puja_booking_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('puja_bookings')->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained('puja_providers')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('unassigned_at')->nullable();
            $table->timestamps();
            $table->index(['booking_id', 'unassigned_at']);
        });

        Schema::create('puja_booking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('puja_bookings')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['booking_id', 'created_at']);
        });

        Schema::create('puja_completion_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('puja_bookings')->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained('puja_providers')->cascadeOnDelete();
            $table->string('type', 20); // photo|video|video_link|note
            $table->string('disk', 32)->nullable();
            $table->string('path')->nullable();
            $table->string('url', 1000)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('puja_completion_evidence');
        Schema::dropIfExists('puja_booking_events');
        Schema::dropIfExists('puja_booking_assignments');
        Schema::dropIfExists('puja_booking_addons');
        Schema::dropIfExists('puja_bookings');
        Schema::dropIfExists('puja_provider_services');
        Schema::dropIfExists('puja_provider_documents');
        Schema::dropIfExists('puja_providers');
        Schema::dropIfExists('puja_addons');
        Schema::dropIfExists('puja_packages');
        Schema::dropIfExists('puja_services');
        Schema::dropIfExists('puja_categories');
    }
};
