<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 — AstroShop multi-vendor commerce.
 *
 * No products are seeded as real offerings; only editable category names
 * and Nepal province reference data. Money is integer paisa and moves
 * only through the Phase 3 ledger. Orders snapshot product, price,
 * commission, coupon and address at checkout; stock is reserved
 * transactionally per variant (reserved_quantity) so concurrent
 * checkouts cannot oversell. Vendor KYC lives on the private disk and
 * payout details are encrypted at rest. The coupons table is minimal
 * and Phase-10-extendable (fixed/percent, min spend, expiry, limits).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_provinces', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('shop_vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            // draft|submitted|under_review|needs_correction|approved|rejected|suspended
            $table->string('status', 24)->default('draft')->index();
            $table->string('shop_name')->nullable();
            $table->string('slug', 120)->nullable()->unique();
            $table->text('description')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('province')->nullable();
            $table->string('district')->nullable();
            $table->string('municipality')->nullable();
            $table->string('ward', 20)->nullable();
            $table->string('street')->nullable();
            $table->string('payout_method', 40)->nullable();
            $table->text('payout_details')->nullable(); // encrypted cast
            $table->unsignedInteger('commission_percent_bps')->nullable(); // vendor override
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_vendor_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('shop_vendors')->cascadeOnDelete();
            $table->string('type', 40); // identity|pan|business_registration|other
            $table->string('disk', 32)->default('local'); // private
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('status', 20)->default('uploaded');
            $table->timestamps();
        });

        Schema::create('shop_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            $table->string('icon', 60)->nullable();
            $table->unsignedInteger('commission_percent_bps')->nullable(); // category override
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('shop_vendors')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('shop_categories')->restrictOnDelete();
            $table->string('slug', 160)->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            // No unsupported authenticity/healing claims: vendor disclaimer
            // is shown verbatim on the product page.
            $table->text('disclaimer_en')->nullable();
            $table->text('disclaimer_ne')->nullable();
            $table->text('disclaimer_hi')->nullable();
            // draft|pending|approved|rejected|published|archived
            $table->string('status', 20)->default('draft')->index();
            $table->text('moderation_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['category_id', 'status', 'sort_order'], 'shop_products_cat_status_idx');
            $table->index(['vendor_id', 'status'], 'shop_products_vendor_status_idx');
        });

        Schema::create('shop_product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('shop_products')->cascadeOnDelete();
            $table->string('sku', 80)->unique();
            $table->string('name_en')->nullable();
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->unsignedBigInteger('compare_price_paisa')->nullable();
            $table->integer('stock_quantity')->default(0);
            $table->integer('reserved_quantity')->default(0);
            $table->unsignedInteger('low_stock_threshold')->default(5);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'is_active', 'sort_order'], 'shop_variants_product_idx');
        });

        Schema::create('shop_product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('shop_products')->cascadeOnDelete();
            $table->string('disk', 32)->default('public');
            $table->string('path');
            $table->string('alt')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('shop_wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('shop_products')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'product_id'], 'shop_wishlist_unique');
        });

        Schema::create('shop_carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->cascadeOnDelete();
            $table->string('guest_token', 80)->nullable()->unique();
            $table->string('coupon_code', 60)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('shop_carts')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('shop_product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
            $table->unique(['cart_id', 'variant_id'], 'shop_cart_item_unique');
        });

        // Minimal coupon model (Phase 10 extends). Server-side calc only.
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('type', 16); // fixed|percent
            $table->unsignedBigInteger('value_paisa')->nullable();
            $table->unsignedInteger('percent_bps')->nullable();
            $table->unsignedBigInteger('min_spend_paisa')->default(0);
            $table->unsignedBigInteger('max_discount_paisa')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 24)->unique();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            // pending_payment|confirmed|processing|shipped|delivered|cancelled|returned|refunded
            $table->string('status', 20)->default('pending_payment')->index();
            $table->string('payment_method', 16); // wallet|gateway|cod
            // unpaid|paid|cod_pending|cod_collected|partially_refunded|refunded
            $table->string('payment_status', 24)->default('unpaid');
            $table->string('currency', 3)->default('NPR');
            $table->unsignedBigInteger('subtotal_paisa')->default(0);
            $table->unsignedBigInteger('discount_paisa')->default(0);
            $table->unsignedBigInteger('shipping_paisa')->default(0);
            $table->unsignedBigInteger('total_paisa')->default(0);
            $table->unsignedBigInteger('refunded_paisa')->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->string('coupon_code', 60)->nullable();
            // Nepal delivery address snapshot.
            $table->string('recipient_name');
            $table->string('phone', 32);
            $table->string('province', 60);
            $table->string('district');
            $table->string('municipality');
            $table->string('ward', 20);
            $table->string('street')->nullable();
            $table->text('delivery_note')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamp('reservation_expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'status', 'created_at'], 'shop_orders_customer_idx');
            $table->index(['status', 'reservation_expires_at'], 'shop_orders_expiry_idx');
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('shop_order_id')->nullable()->constrained('shop_orders')->nullOnDelete();
            $table->unsignedBigInteger('discount_paisa')->default(0);
            $table->string('status', 16)->default('applied'); // applied|released
            $table->timestamps();
            $table->index(['coupon_id', 'user_id', 'status'], 'coupon_redemption_user_idx');
        });

        Schema::create('shop_sub_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 28)->unique();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('shop_vendors')->restrictOnDelete();
            // pending|confirmed|processing|shipped|delivered|cancelled|returned
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedBigInteger('subtotal_paisa')->default(0); // after discount allocation
            $table->unsignedBigInteger('shipping_share_paisa')->default(0);
            $table->unsignedBigInteger('commission_paisa')->default(0);
            $table->unsignedBigInteger('vendor_net_paisa')->default(0);
            $table->unsignedBigInteger('refunded_paisa')->default(0);
            $table->string('carrier')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('tracking_url', 1000)->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('earning_id')->nullable()->constrained('astrologer_earnings')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'status', 'created_at'], 'shop_sub_vendor_idx');
            $table->unique(['order_id', 'vendor_id'], 'shop_sub_order_vendor_unique');
        });

        Schema::create('shop_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('sub_order_id')->constrained('shop_sub_orders')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('shop_vendors')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('shop_products')->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('shop_product_variants')->nullOnDelete();
            $table->string('product_name_snapshot');
            $table->string('variant_name_snapshot')->nullable();
            $table->string('sku_snapshot', 80);
            $table->unsignedBigInteger('unit_price_paisa')->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('line_total_paisa')->default(0);
            $table->unsignedBigInteger('discount_paisa')->default(0); // allocated coupon share
            $table->unsignedInteger('commission_percent_bps')->default(0); // snapshot
            $table->string('commission_scope', 20)->default('global'); // vendor|category|global
            $table->unsignedBigInteger('commission_paisa')->default(0);
            $table->unsignedBigInteger('vendor_net_paisa')->default(0);
            $table->unsignedInteger('refunded_quantity')->default(0);
            $table->unsignedBigInteger('refunded_paisa')->default(0);
            $table->timestamps();
            $table->index(['order_id'], 'shop_items_order_idx');
            $table->index(['vendor_id'], 'shop_items_vendor_idx');
        });

        Schema::create('shop_stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('shop_product_variants')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 16)->default('active')->index(); // active|released|fulfilled|expired
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'variant_id'], 'shop_reservation_unique');
        });

        Schema::create('shop_inventory_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('shop_product_variants')->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('shop_vendors')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // adjustment|reservation|release|fulfillment|restock|return
            $table->string('type', 20)->index();
            $table->integer('stock_delta')->default(0);
            $table->integer('reserved_delta')->default(0);
            $table->integer('stock_after')->default(0);
            $table->integer('reserved_after')->default(0);
            $table->string('reason')->nullable();
            $table->string('reference')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['variant_id', 'created_at'], 'shop_invlog_variant_idx');
        });

        Schema::create('shop_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('sub_order_id')->nullable()->constrained('shop_sub_orders')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['order_id', 'created_at'], 'shop_events_order_idx');
        });

        Schema::create('shop_returns', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->text('reason');
            // requested|approved|rejected|received|refunded
            $table->string('status', 16)->default('requested')->index();
            $table->json('items'); // [{order_item_id, quantity}]
            $table->unsignedBigInteger('refund_paisa')->default(0);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_order_refunds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('return_id')->nullable()->constrained('shop_returns')->nullOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->string('reason')->nullable();
            $table->json('breakdown')->nullable(); // per vendor/item clawback detail
            $table->string('idempotency_key', 140)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_order_refunds');
        Schema::dropIfExists('shop_returns');
        Schema::dropIfExists('shop_order_events');
        Schema::dropIfExists('shop_inventory_logs');
        Schema::dropIfExists('shop_stock_reservations');
        Schema::dropIfExists('shop_order_items');
        Schema::dropIfExists('shop_sub_orders');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('shop_orders');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('shop_cart_items');
        Schema::dropIfExists('shop_carts');
        Schema::dropIfExists('shop_wishlists');
        Schema::dropIfExists('shop_product_images');
        Schema::dropIfExists('shop_product_variants');
        Schema::dropIfExists('shop_products');
        Schema::dropIfExists('shop_categories');
        Schema::dropIfExists('shop_vendor_documents');
        Schema::dropIfExists('shop_vendors');
        Schema::dropIfExists('shop_provinces');
    }
};
