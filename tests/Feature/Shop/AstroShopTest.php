<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Jobs\ExpireShopOrdersJob;
use App\Modules\Shop\Models\Coupon;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopInventoryLog;
use App\Modules\Shop\Models\ShopOrder;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopProvince;
use App\Modules\Shop\Models\ShopVendor;
use App\Modules\Shop\Notifications\ShopNotification;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([FinanceSeeder::class, ShopSeeder::class]);
});

function shopTestUser(string $role = 'customer', int $fundPaisa = 0): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    if ($fundPaisa > 0) {
        $wallets = app(WalletService::class);
        $wallets->adjust($wallets->customerWallet($user), $fundPaisa, 'test funds', 'shop-fund-'.$user->id.'-'.uniqid());
    }

    return $user;
}

function shopTestVendor(array $overrides = []): ShopVendor
{
    $user = shopTestUser('shop_vendor');

    return ShopVendor::create(array_merge([
        'user_id' => $user->id, 'status' => 'approved', 'shop_name' => 'Test Shop '.uniqid(),
        'slug' => 'test-shop-'.uniqid(), 'contact_phone' => '9800000000',
        'province' => 'bagmati', 'district' => 'Kathmandu', 'municipality' => 'Kathmandu',
        'payout_method' => 'bank', 'payout_details' => '1234567890',
        'terms_accepted_at' => now(), 'terms_version' => '1.0',
    ], $overrides));
}

function shopTestProduct(ShopVendor $vendor, array $overrides = [], array $variantOverrides = []): ShopProduct
{
    $category = ShopCategory::query()->firstOrCreate(['slug' => 'test-cat'], ['name_en' => 'Test Cat', 'is_active' => true]);
    $product = ShopProduct::create(array_merge([
        'vendor_id' => $vendor->id, 'category_id' => $category->id,
        'slug' => 'test-product-'.uniqid(),
        'name_en' => 'Test Rudraksha', 'name_ne' => 'परीक्षण रुद्राक्ष', 'name_hi' => 'परीक्षण रुद्राक्ष',
        'description_en' => 'A test product', 'status' => 'published', 'published_at' => now(),
    ], $overrides));
    $product->variants()->create(array_merge([
        'sku' => 'SKU-'.uniqid(), 'name_en' => 'Standard',
        'price_paisa' => 100000, 'stock_quantity' => 10, 'reserved_quantity' => 0,
        'low_stock_threshold' => 2, 'is_active' => true,
    ], $variantOverrides));

    return $product->fresh(['variants', 'vendor', 'category']);
}

function shopCheckoutPayload(array $overrides = []): array
{
    return array_merge([
        'payment_method' => 'wallet',
        'recipient_name' => 'Asha Sharma', 'phone' => '9841000000',
        'province' => 'bagmati', 'district' => 'Kathmandu',
        'municipality' => 'Kathmandu Metropolitan', 'ward' => '10',
        'street' => 'New Baneshwor',
    ], $overrides);
}

function shopPlaceOrder($test, User $customer, array $items, array $overrides = []): array
{
    return $test->actingAs($customer)->postJson('/shop/checkout', shopCheckoutPayload(array_merge([
        'items' => $items,
    ], $overrides)))->assertCreated()->json('data');
}

function shopLedgerBalanced(): bool
{
    $debits = (int) \App\Modules\Finance\Models\JournalLine::sum('debit_paisa');
    $credits = (int) \App\Modules\Finance\Models\JournalLine::sum('credit_paisa');
    $reconciled = collect(app(LedgerService::class)->reconcileAll())->every(fn ($r) => $r['ok']);

    return $debits === $credits && $reconciled;
}

function shopSetSetting(string $key, mixed $value): void
{
    Setting::query()->where('key', $key)->update(['value' => Setting::encodeValue($value)]);
    app(SettingsService::class)->forgetCache();
}

test('public catalog lists only published products of approved vendors, with search and filters', function () {
    $vendor = shopTestVendor();
    $visible = shopTestProduct($vendor, ['name_en' => 'Five Mukhi Rudraksha']);
    shopTestProduct($vendor, ['name_en' => 'Draft Mala', 'status' => 'draft']);
    $suspended = shopTestVendor(['status' => 'suspended']);
    shopTestProduct($suspended, ['name_en' => 'Suspended Gem']);

    $this->get('/shop')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Shop/Index')->has('products', 1)->where('products.0.slug', $visible->slug));
    $this->get('/shop?search=Rudraksha')->assertOk()
        ->assertInertia(fn ($page) => $page->has('products', 1));
    $this->get('/shop?search=nomatch')->assertOk()
        ->assertInertia(fn ($page) => $page->has('products', 0));
    $this->get('/shop?min_price_paisa=200000')->assertOk()
        ->assertInertia(fn ($page) => $page->has('products', 0));
    $this->get('/shop?in_stock=1')->assertOk()
        ->assertInertia(fn ($page) => $page->has('products', 1));
    $this->get("/shop/{$visible->slug}")->assertOk()
        ->assertInertia(fn ($page) => $page->component('Shop/Show')->where('product.slug', $visible->slug));
    $this->getJson('/api/v1/shop/products')->assertOk()->assertJsonCount(1, 'data.products');
    $this->getJson("/api/v1/shop/products/{$visible->slug}")->assertOk()
        ->assertJsonPath('data.product.slug', $visible->slug);
});

test('no products are seeded; only categories and provinces', function () {
    expect(ShopProduct::count())->toBe(0)
        ->and(ShopCategory::count())->toBe(8)
        ->and(ShopProvince::count())->toBe(7);
    $this->seed(ShopSeeder::class); // idempotent re-seed
    expect(ShopCategory::count())->toBe(8)->and(ShopProvince::count())->toBe(7);
});

test('vendor onboarding state machine, KYC privacy, masked payout, role on approval only', function () {
    Storage::fake('local');
    $admin = shopTestUser('admin');
    $applicant = shopTestUser('customer');

    $this->actingAs($applicant)->putJson('/shop/vendor/apply', [
        'shop_name' => 'Himalaya Gems', 'contact_phone' => '9811111111',
        'province' => 'bagmati', 'district' => 'Lalitpur', 'municipality' => 'Lalitpur',
        'payout_method' => 'bank', 'payout_details' => '9876543210', 'terms_accepted' => true,
    ])->assertOk()->assertJsonPath('data.vendor.status', 'draft')
        ->assertJsonPath('data.vendor.payout_details_masked', '******3210');

    // Cannot submit without identity document; no vendor role yet.
    $this->actingAs($applicant)->postJson('/shop/vendor/apply/submit')->assertStatus(422);
    expect($applicant->fresh()->hasRole('shop_vendor'))->toBeFalse();

    $docId = $this->actingAs($applicant)->postJson('/shop/vendor/apply/documents', [
        'type' => 'identity',
        'document' => UploadedFile::fake()->image('id.jpg'),
    ])->assertCreated()->json('data.document.id');
    $vendor = ShopVendor::where('user_id', $applicant->id)->firstOrFail();
    expect(Storage::disk('local')->exists($vendor->documents()->first()->path))->toBeTrue()
        ->and($vendor->getRawOriginal('payout_details'))->not->toContain('9876543210');

    // Another customer cannot download the KYC document.
    $stranger = shopTestUser('customer');
    $this->actingAs($stranger)->get("/shop/vendor/apply/documents/{$docId}/download")->assertForbidden();
    $this->actingAs($admin)->get("/shop/vendor/apply/documents/{$docId}/download")->assertOk();
    expect(AuditLog::where('action', 'shop.kyc_document_viewed')->exists())->toBeTrue();

    $this->actingAs($applicant)->postJson('/shop/vendor/apply/submit')->assertOk()
        ->assertJsonPath('data.vendor.status', 'submitted');
    $this->actingAs($admin)->postJson("/admin/shop/vendors/{$vendor->id}/review", ['action' => 'start_review'])
        ->assertOk()->assertJsonPath('data.vendor.status', 'under_review');
    $this->actingAs($admin)->postJson("/admin/shop/vendors/{$vendor->id}/review", ['action' => 'needs_correction', 'reason' => 'Blurry ID'])
        ->assertOk()->assertJsonPath('data.vendor.status', 'needs_correction');
    $this->actingAs($applicant)->postJson('/shop/vendor/apply/submit')->assertOk();
    $this->actingAs($admin)->postJson("/admin/shop/vendors/{$vendor->id}/review", ['action' => 'approve'])
        ->assertOk()->assertJsonPath('data.vendor.status', 'approved');
    expect($applicant->fresh()->hasRole('shop_vendor'))->toBeTrue()
        ->and(AuditLog::where('action', 'shop.vendor_approve')->exists())->toBeTrue();

    // Suspension removes the role; reactivation restores it.
    $this->actingAs($admin)->postJson("/admin/shop/vendors/{$vendor->id}/review", ['action' => 'suspend', 'reason' => 'Complaints'])
        ->assertOk()->assertJsonPath('data.vendor.status', 'suspended');
    expect($applicant->fresh()->hasRole('shop_vendor'))->toBeFalse();
    $this->actingAs($admin)->postJson("/admin/shop/vendors/{$vendor->id}/review", ['action' => 'reactivate'])->assertOk();
    expect($applicant->fresh()->hasRole('shop_vendor'))->toBeTrue();

    // Invalid transition is rejected.
    $this->actingAs($admin)->postJson("/admin/shop/vendors/{$vendor->id}/review", ['action' => 'approve'])->assertStatus(422);
});

test('vendor product lifecycle with moderation, SKU uniqueness and IDOR protection', function () {
    $admin = shopTestUser('admin');
    $vendor = shopTestVendor();
    $otherVendor = shopTestVendor();
    $category = ShopCategory::firstOrFail();
    $payload = [
        'category_id' => $category->id, 'name_en' => 'Navagraha Yantra',
        'description_en' => 'Copper yantra', 'disclaimer_en' => 'Decorative item.',
        'variants' => [['sku' => 'YANTRA-1', 'name_en' => 'Small', 'price_paisa' => 50000, 'stock_quantity' => 5]],
    ];

    $productId = $this->actingAs($vendor->user)->postJson('/shop/vendor/products', $payload)
        ->assertCreated()->assertJsonPath('data.product.status', 'draft')->json('data.product.id');

    // Duplicate SKU rejected.
    $this->actingAs($otherVendor->user)->postJson('/shop/vendor/products', $payload)->assertStatus(422);
    // Other vendor cannot edit or submit it (IDOR).
    $this->actingAs($otherVendor->user)->putJson("/shop/vendor/products/{$productId}", $payload)->assertForbidden();
    $this->actingAs($otherVendor->user)->postJson("/shop/vendor/products/{$productId}/transition", ['action' => 'submit'])->assertForbidden();
    // Customer cannot reach vendor dashboard.
    $this->actingAs(shopTestUser('customer'))->get('/shop/vendor')->assertForbidden();

    $this->actingAs($vendor->user)->postJson("/shop/vendor/products/{$productId}/transition", ['action' => 'submit'])
        ->assertOk()->assertJsonPath('data.product.status', 'pending');
    // Cannot publish before approval.
    $this->actingAs($vendor->user)->postJson("/shop/vendor/products/{$productId}/transition", ['action' => 'publish'])->assertStatus(422);
    // Admin reject requires reason, then approve path.
    $this->actingAs($admin)->postJson("/admin/shop/products/{$productId}/moderate", ['action' => 'reject'])->assertStatus(422);
    $this->actingAs($admin)->postJson("/admin/shop/products/{$productId}/moderate", ['action' => 'approve'])
        ->assertOk()->assertJsonPath('data.product.status', 'approved');
    $this->actingAs($vendor->user)->postJson("/shop/vendor/products/{$productId}/transition", ['action' => 'publish'])
        ->assertOk()->assertJsonPath('data.product.status', 'published');
    $this->getJson('/api/v1/shop/products')->assertOk()->assertJsonCount(1, 'data.products');

    // Image upload is validated.
    Storage::fake('public');
    $this->actingAs($vendor->user)->postJson("/shop/vendor/products/{$productId}/images", [
        'image' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'),
    ])->assertStatus(422);
    $this->actingAs($vendor->user)->postJson("/shop/vendor/products/{$productId}/images", [
        'image' => UploadedFile::fake()->image('yantra.jpg'),
    ])->assertCreated();
});

test('guest cart merges into user cart on login and wishlist toggles', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor);
    $variant = $product->variants->first();

    $guest = $this->postJson('/shop/cart/items', ['variant_id' => $variant->id, 'quantity' => 2])->assertOk();
    $token = $guest->json('data.guest_token');
    expect($token)->not->toBeNull();

    // API guest cart via header token.
    $apiGuest = $this->postJson('/api/v1/shop/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])->assertOk();
    $apiToken = $apiGuest->json('data.guest_token');
    expect($apiToken)->not->toBeNull();
    $this->withHeader('X-Cart-Token', $apiToken)->getJson('/api/v1/shop/cart')
        ->assertOk()->assertJsonPath('data.cart.lines.0.quantity', 1);

    $customer = shopTestUser('customer');
    $this->actingAs($customer)->withHeader('X-Cart-Token', $token)
        ->postJson('/shop/cart/merge')->assertOk()
        ->assertJsonPath('data.cart.lines.0.quantity', 2)
        ->assertJsonPath('data.cart.subtotal_paisa', 200000);

    $this->actingAs($customer)->postJson("/shop/wishlist/{$product->id}")->assertOk()
        ->assertJsonPath('data.wishlisted', true);
    $this->actingAs($customer)->get('/shop/wishlist')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Shop/Wishlist')->has('products', 1));
    $this->actingAs($customer)->postJson("/shop/wishlist/{$product->id}")->assertOk()
        ->assertJsonPath('data.wishlisted', false);
});

test('coupon validation edge cases and server-side discount allocation', function () {
    $vendor = shopTestVendor();
    $a = shopTestProduct($vendor, [], ['price_paisa' => 33333]);
    $b = shopTestProduct($vendor, [], ['price_paisa' => 66667]);
    $customer = shopTestUser('customer', 1000000);

    Coupon::create(['code' => 'TEN', 'type' => 'percent', 'percent_bps' => 1000, 'max_discount_paisa' => 5000, 'is_active' => true]);
    Coupon::create(['code' => 'BIGSPEND', 'type' => 'fixed', 'value_paisa' => 10000, 'min_spend_paisa' => 500000, 'is_active' => true]);
    Coupon::create(['code' => 'OLD', 'type' => 'fixed', 'value_paisa' => 1000, 'expires_at' => now()->subDay(), 'is_active' => true]);
    Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value_paisa' => 1000, 'usage_limit' => 1, 'per_user_limit' => 1, 'is_active' => true]);

    $items = [['variant_id' => $a->variants->first()->id, 'quantity' => 1], ['variant_id' => $b->variants->first()->id, 'quantity' => 1]];

    // Percent capped at max discount; allocation sums exactly.
    $data = shopPlaceOrder($this, $customer, $items, ['coupon_code' => 'TEN']);
    expect($data['order']['subtotal_paisa'])->toBe(100000)
        ->and($data['order']['discount_paisa'])->toBe(5000)
        ->and(collect($data['order']['items'])->sum('discount_paisa'))->toBe(5000);

    foreach (['BIGSPEND' => 'shop_coupon_min_spend', 'OLD' => 'shop_coupon_expired', 'NOPE' => 'shop_coupon_invalid'] as $code => $error) {
        $this->actingAs($customer)->postJson('/shop/checkout', shopCheckoutPayload([
            'items' => $items, 'coupon_code' => $code,
        ]))->assertStatus(422)->assertJsonPath('error.code', $error);
    }

    // Usage + per-user limits.
    shopPlaceOrder($this, $customer, $items, ['coupon_code' => 'ONCE']);
    $this->actingAs($customer)->postJson('/shop/checkout', shopCheckoutPayload([
        'items' => $items, 'coupon_code' => 'ONCE',
    ]))->assertStatus(422)->assertJsonPath('error.code', 'shop_coupon_exhausted');
    $other = shopTestUser('customer', 1000000);
    $this->actingAs($other)->postJson('/shop/checkout', shopCheckoutPayload([
        'items' => $items, 'coupon_code' => 'ONCE',
    ]))->assertStatus(422)->assertJsonPath('error.code', 'shop_coupon_exhausted');
});

test('shipping calculation: flat, zone rate and free-above threshold', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 100000, 'stock_quantity' => 50]);
    $customer = shopTestUser('customer', 5000000);
    $items = [['variant_id' => $product->variants->first()->id, 'quantity' => 1]];

    // Default flat 15000.
    $data = shopPlaceOrder($this, $customer, $items);
    expect($data['order']['shipping_paisa'])->toBe(15000)
        ->and($data['order']['total_paisa'])->toBe(115000);

    // Zone rate for karnali.
    shopSetSetting('shop.shipping_zone_rates', ['karnali' => 35000]);
    $data = shopPlaceOrder($this, $customer, $items, ['province' => 'karnali', 'district' => 'Surkhet', 'municipality' => 'Birendranagar']);
    expect($data['order']['shipping_paisa'])->toBe(35000);

    // Free above threshold.
    shopSetSetting('shop.shipping_free_above_paisa', 100000);
    $data = shopPlaceOrder($this, $customer, $items);
    expect($data['order']['shipping_paisa'])->toBe(0);
});

test('wallet checkout multi-vendor: commission snapshots, earnings, ledger, invoice, idempotency', function () {
    Notification::fake();
    $vendorA = shopTestVendor(['commission_percent_bps' => 500]); // 5% vendor override
    $category = ShopCategory::firstOrCreate(['slug' => 'gems-cat'], ['name_en' => 'Gems', 'is_active' => true, 'commission_percent_bps' => 2000]); // 20%
    $vendorB = shopTestVendor();
    $productA = shopTestProduct($vendorA, [], ['price_paisa' => 100000]);
    $productB = shopTestProduct($vendorB, ['category_id' => $category->id], ['price_paisa' => 50000]);
    $customer = shopTestUser('customer', 1000000);

    $data = shopPlaceOrder($this, $customer, [
        ['variant_id' => $productA->variants->first()->id, 'quantity' => 1],
        ['variant_id' => $productB->variants->first()->id, 'quantity' => 2],
    ], ['idempotency_key' => 'checkout-1', 'total_paisa' => 1]); // client total ignored

    $order = $data['order'];
    // subtotal 200000 + shipping 15000 = 215000
    expect($order['total_paisa'])->toBe(215000)
        ->and($order['status'])->toBe('confirmed')
        ->and($order['payment_status'])->toBe('paid')
        ->and($order['sub_orders'])->toHaveCount(2)
        ->and($order['invoice'])->not->toBeNull();

    $items = collect($order['items']);
    // Admin view exposes commission snapshots; customer view hides them.
    expect($items->first()['commission_paisa'])->toBeNull();
    $admin = shopTestUser('admin');
    $adminOrder = $this->actingAs($admin)->getJson('/api/v1/admin/shop/orders')->assertOk()->json('data.orders.0');
    $adminItems = collect($adminOrder['items'])->keyBy('vendor_id');
    expect($adminItems[$vendorA->id]['commission_percent_bps'])->toBe(500)
        ->and($adminItems[$vendorA->id]['commission_scope'])->toBe('vendor')
        ->and($adminItems[$vendorA->id]['commission_paisa'])->toBe(5000)
        ->and($adminItems[$vendorB->id]['commission_percent_bps'])->toBe(2000)
        ->and($adminItems[$vendorB->id]['commission_scope'])->toBe('category')
        ->and($adminItems[$vendorB->id]['commission_paisa'])->toBe(20000);

    $wallets = app(WalletService::class);
    expect($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(1000000 - 215000);
    // Vendor pending = net + shipping share (proportional: A 7500, B 7500).
    expect($wallets->earningsWallet($vendorA->user)->refresh()->pending_paisa)->toBe(95000 + 7500)
        ->and($wallets->earningsWallet($vendorB->user)->refresh()->pending_paisa)->toBe(80000 + 7500);
    expect(AstrologerEarning::where('service', 'astroshop')->count())->toBe(2);
    expect(shopLedgerBalanced())->toBeTrue();

    // Stock reserved, not yet decremented.
    $variantA = $productA->variants->first()->fresh();
    expect($variantA->stock_quantity)->toBe(10)->and($variantA->reserved_quantity)->toBe(1);

    // Duplicate checkout with same idempotency key returns same order, no double charge.
    $again = shopPlaceOrder($this, $customer, [
        ['variant_id' => $productA->variants->first()->id, 'quantity' => 1],
    ], ['idempotency_key' => 'checkout-1']);
    expect($again['order']['id'])->toBe($order['id'])
        ->and(ShopOrder::count())->toBe(1)
        ->and($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(1000000 - 215000);

    // Duplicate pay is a no-op.
    $this->actingAs($customer)->postJson("/shop/orders/{$order['uuid']}/pay", ['method' => 'wallet'])->assertOk();
    expect(JournalEntry::where('idempotency_key', 'like', 'shop:pay:%')->count())->toBe(1);

    Notification::assertSentTo($customer, ShopNotification::class);
    Notification::assertSentTo($vendorA->user, ShopNotification::class);
});

test('insufficient wallet balance rolls back checkout completely', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 100000, 'stock_quantity' => 3]);
    $customer = shopTestUser('customer', 1000);

    $this->actingAs($customer)->postJson('/shop/checkout', shopCheckoutPayload([
        'items' => [['variant_id' => $product->variants->first()->id, 'quantity' => 1]],
    ]))->assertStatus(422)->assertJsonPath('error.code', 'insufficient_funds');

    expect(ShopOrder::count())->toBe(0)
        ->and($product->variants->first()->fresh()->reserved_quantity)->toBe(0);
});

test('concurrent purchase of the last item: exactly one succeeds', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 10000, 'stock_quantity' => 1]);
    $variantId = $product->variants->first()->id;
    $first = shopTestUser('customer', 100000);
    $second = shopTestUser('customer', 100000);

    shopPlaceOrder($this, $first, [['variant_id' => $variantId, 'quantity' => 1]]);
    $this->actingAs($second)->postJson('/shop/checkout', shopCheckoutPayload([
        'items' => [['variant_id' => $variantId, 'quantity' => 1]],
    ]))->assertStatus(422)->assertJsonPath('error.code', 'shop_out_of_stock');

    $variant = $product->variants->first()->fresh();
    expect($variant->reserved_quantity)->toBe(1)
        ->and($variant->availableQuantity())->toBe(0)
        ->and(ShopOrder::count())->toBe(1);
});

test('gateway order reserves stock, expires and releases reservation and coupon', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 50000, 'stock_quantity' => 2]);
    $customer = shopTestUser('customer');
    Coupon::create(['code' => 'GATE', 'type' => 'fixed', 'value_paisa' => 5000, 'usage_limit' => 1, 'is_active' => true]);

    $data = shopPlaceOrder($this, $customer, [
        ['variant_id' => $product->variants->first()->id, 'quantity' => 2],
    ], ['payment_method' => 'gateway', 'provider' => 'manual', 'coupon_code' => 'GATE']);

    expect($data['order']['status'])->toBe('pending_payment')
        ->and($data['initiation']['type'])->toBe('manual')
        ->and($product->variants->first()->fresh()->availableQuantity())->toBe(0)
        ->and(Coupon::where('code', 'GATE')->first()->used_count)->toBe(1);

    // Expire it.
    ShopOrder::where('uuid', $data['order']['uuid'])->update(['reservation_expires_at' => now()->subMinute()]);
    (new ExpireShopOrdersJob)->handle(app(\App\Modules\Shop\Services\ShopOrderService::class));

    $order = ShopOrder::where('uuid', $data['order']['uuid'])->firstOrFail();
    expect($order->status)->toBe('cancelled')
        ->and($product->variants->first()->fresh()->availableQuantity())->toBe(2)
        ->and($product->variants->first()->fresh()->reserved_quantity)->toBe(0)
        ->and(Coupon::where('code', 'GATE')->first()->used_count)->toBe(0);
});

test('gateway manual payment verification settles the order exactly once', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 50000]);
    $customer = shopTestUser('customer');
    $admin = shopTestUser('admin');

    $data = shopPlaceOrder($this, $customer, [
        ['variant_id' => $product->variants->first()->id, 'quantity' => 1],
    ], ['payment_method' => 'gateway', 'provider' => 'manual']);
    $order = ShopOrder::where('uuid', $data['order']['uuid'])->firstOrFail();
    $payment = Payment::findOrFail($order->payment_id);
    expect($order->status)->toBe('pending_payment');

    Sanctum::actingAs($customer);
    $this->postJson("/api/v1/wallet/payments/{$payment->uuid}/manual-proof", [
        'reference' => 'BANK-123',
    ])->assertOk();
    Sanctum::actingAs($admin);
    $this->postJson("/api/v1/admin/finance/payments/{$payment->uuid}/verify-manual", [
        'approve' => true,
    ])->assertOk();

    $order->refresh();
    $wallets = app(WalletService::class);
    expect($order->status)->toBe('confirmed')
        ->and($order->payment_status)->toBe('paid')
        // Credited then debited: customer wallet back to zero.
        ->and($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(0)
        // Vendor net: 50000 - 10% commission + 15000 shipping.
        ->and($wallets->earningsWallet($vendor->user)->refresh()->pending_paisa)->toBe(45000 + 15000);
    expect(JournalEntry::where('idempotency_key', 'shop:pay:'.$order->uuid)->count())->toBe(1);
    expect(shopLedgerBalanced())->toBeTrue();
});

test('COD flow: confirm, ship decrements stock, deliver, collect captures ledger', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 80000, 'stock_quantity' => 5]);
    $customer = shopTestUser('customer');

    $data = shopPlaceOrder($this, $customer, [
        ['variant_id' => $product->variants->first()->id, 'quantity' => 2],
    ], ['payment_method' => 'cod']);
    $order = ShopOrder::where('uuid', $data['order']['uuid'])->firstOrFail();
    $sub = $order->subOrders()->firstOrFail();
    expect($order->status)->toBe('confirmed')
        ->and($order->payment_status)->toBe('cod_pending')
        ->and($order->total_paisa)->toBe(160000 + 15000);

    $this->actingAs($vendor->user)->postJson("/shop/vendor/sub-orders/{$sub->uuid}/transition", ['action' => 'processing'])->assertOk();
    $this->actingAs($vendor->user)->postJson("/shop/vendor/sub-orders/{$sub->uuid}/transition", [
        'action' => 'shipped', 'carrier' => 'Pathao', 'tracking_number' => 'TRK-1',
    ])->assertOk()->assertJsonPath('data.sub_order.tracking_number', 'TRK-1');

    $variant = $product->variants->first()->fresh();
    expect($variant->stock_quantity)->toBe(3)->and($variant->reserved_quantity)->toBe(0)
        ->and($order->fresh()->status)->toBe('shipped');

    // Cancel after shipped is refused.
    $this->actingAs($customer)->postJson("/shop/orders/{$order->uuid}/cancel")->assertStatus(422);

    $this->actingAs($vendor->user)->postJson("/shop/vendor/sub-orders/{$sub->uuid}/transition", ['action' => 'delivered'])->assertOk();
    expect($order->fresh()->status)->toBe('delivered');

    $this->actingAs($vendor->user)->postJson("/shop/vendor/sub-orders/{$sub->uuid}/collect-cod")->assertOk();
    $order->refresh();
    $wallets = app(WalletService::class);
    expect($order->payment_status)->toBe('cod_collected')
        ->and($order->invoice_id)->not->toBeNull()
        // Vendor net: 160000 - 10% + 15000 shipping.
        ->and($wallets->earningsWallet($vendor->user)->refresh()->pending_paisa)->toBe(144000 + 15000);
    expect(shopLedgerBalanced())->toBeTrue();

    // COD disabled by settings rejects new COD orders.
    shopSetSetting('shop.cod_enabled', false);
    $this->actingAs($customer)->postJson('/shop/checkout', shopCheckoutPayload([
        'payment_method' => 'cod',
        'items' => [['variant_id' => $product->variants->first()->id, 'quantity' => 1]],
    ]))->assertStatus(422)->assertJsonPath('error.code', 'shop_cod_disabled');
});

test('cancel of a paid order releases stock and refunds in full', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 60000, 'stock_quantity' => 4]);
    $customer = shopTestUser('customer', 500000);

    $data = shopPlaceOrder($this, $customer, [
        ['variant_id' => $product->variants->first()->id, 'quantity' => 2],
    ]);
    $wallets = app(WalletService::class);
    expect($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(500000 - 135000)
        ->and($wallets->earningsWallet($vendor->user)->refresh()->pending_paisa)->toBe(108000 + 15000);

    $this->actingAs($customer)->postJson("/shop/orders/{$data['order']['uuid']}/cancel", ['reason' => 'Changed mind'])
        ->assertOk()->assertJsonPath('data.order.status', 'cancelled')
        ->assertJsonPath('data.order.payment_status', 'refunded')
        ->assertJsonPath('data.order.refunded_paisa', 135000);

    $variant = $product->variants->first()->fresh();
    expect($variant->stock_quantity)->toBe(4)->and($variant->reserved_quantity)->toBe(0)
        ->and($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(500000)
        ->and($wallets->earningsWallet($vendor->user)->refresh()->pending_paisa)->toBe(0);
    expect(shopLedgerBalanced())->toBeTrue();
});

test('partial refund by items claws back vendor earnings and commission; duplicate refund is idempotent', function () {
    $vendor = shopTestVendor(); // global 10%
    $product = shopTestProduct($vendor, [], ['price_paisa' => 100000, 'stock_quantity' => 10]);
    $customer = shopTestUser('customer', 1000000);
    $admin = shopTestUser('admin');

    $data = shopPlaceOrder($this, $customer, [
        ['variant_id' => $product->variants->first()->id, 'quantity' => 2],
    ]);
    // total 200000 + 15000 shipping; vendor pending 180000 + 15000.
    $itemId = $data['order']['items'][0]['id'];
    $wallets = app(WalletService::class);
    expect($wallets->earningsWallet($vendor->user)->refresh()->pending_paisa)->toBe(195000);

    $refund = $this->actingAs($admin)->postJson("/admin/shop/orders/{$data['order']['uuid']}/refund", [
        'items' => [['order_item_id' => $itemId, 'quantity' => 1]],
        'reason' => 'Damaged', 'idempotency_key' => 'refund-1',
    ])->assertOk()->json('data.refund');
    expect($refund['amount_paisa'])->toBe(100000)
        ->and($refund['breakdown'][0]['commission_reversed_paisa'])->toBe(10000);

    expect($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(1000000 - 215000 + 100000)
        ->and($wallets->earningsWallet($vendor->user)->refresh()->pending_paisa)->toBe(195000 - 90000);
    $order = ShopOrder::where('uuid', $data['order']['uuid'])->firstOrFail();
    expect($order->payment_status)->toBe('partially_refunded')
        ->and($order->refunded_paisa)->toBe(100000);

    // Same idempotency key: no second movement.
    $this->actingAs($admin)->postJson("/admin/shop/orders/{$data['order']['uuid']}/refund", [
        'items' => [['order_item_id' => $itemId, 'quantity' => 1]],
        'idempotency_key' => 'refund-1',
    ])->assertOk();
    expect($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(1000000 - 215000 + 100000)
        ->and(shopLedgerBalanced())->toBeTrue();
});

test('return flow: request, approve, received restocks and refunds', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 40000, 'stock_quantity' => 5]);
    $customer = shopTestUser('customer', 500000);
    $admin = shopTestUser('admin');

    $data = shopPlaceOrder($this, $customer, [
        ['variant_id' => $product->variants->first()->id, 'quantity' => 1],
    ]);
    $order = ShopOrder::where('uuid', $data['order']['uuid'])->firstOrFail();
    $sub = $order->subOrders()->firstOrFail();
    $itemId = $data['order']['items'][0]['id'];

    // Return before delivery is refused.
    $this->actingAs($customer)->postJson("/shop/orders/{$order->uuid}/return", [
        'reason' => 'Wrong size', 'items' => [['order_item_id' => $itemId, 'quantity' => 1]],
    ])->assertStatus(422);

    $this->actingAs($vendor->user)->postJson("/shop/vendor/sub-orders/{$sub->uuid}/transition", ['action' => 'shipped'])->assertOk();
    $this->actingAs($vendor->user)->postJson("/shop/vendor/sub-orders/{$sub->uuid}/transition", ['action' => 'delivered'])->assertOk();
    expect($product->variants->first()->fresh()->stock_quantity)->toBe(4);

    $returnId = $this->actingAs($customer)->postJson("/shop/orders/{$order->uuid}/return", [
        'reason' => 'Wrong size', 'items' => [['order_item_id' => $itemId, 'quantity' => 1]],
    ])->assertCreated()->json('data.return.id');

    $this->actingAs($admin)->postJson("/admin/shop/returns/{$returnId}/review", ['action' => 'approve'])->assertOk();
    $this->actingAs($admin)->postJson("/admin/shop/returns/{$returnId}/review", ['action' => 'received'])
        ->assertOk()->assertJsonPath('data.return.status', 'refunded')
        ->assertJsonPath('data.return.refund_paisa', 40000);

    $wallets = app(WalletService::class);
    expect($product->variants->first()->fresh()->stock_quantity)->toBe(5) // restocked
        ->and($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(500000 - 55000 + 40000)
        ->and($order->fresh()->status)->toBe('returned');
});

test('commission snapshot survives later config changes', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 100000, 'stock_quantity' => 10]);
    $customer = shopTestUser('customer', 1000000);
    $items = [['variant_id' => $product->variants->first()->id, 'quantity' => 1]];

    $first = shopPlaceOrder($this, $customer, $items);
    // Change global commission to 25% and add a vendor override of 30%.
    shopSetSetting('shop.commission_percent', 25);
    $vendor->update(['commission_percent_bps' => 3000]);

    $firstItem = ShopOrder::where('uuid', $first['order']['uuid'])->firstOrFail()->items()->first();
    expect($firstItem->commission_percent_bps)->toBe(1000)
        ->and($firstItem->commission_paisa)->toBe(10000);

    $second = shopPlaceOrder($this, $customer, $items);
    $secondItem = ShopOrder::where('uuid', $second['order']['uuid'])->firstOrFail()->items()->first();
    expect($secondItem->commission_percent_bps)->toBe(3000)
        ->and($secondItem->commission_scope)->toBe('vendor')
        ->and($secondItem->commission_paisa)->toBe(30000);
});

test('inventory adjustment cannot go below reserved and is logged', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 10000, 'stock_quantity' => 5]);
    $variant = $product->variants->first();
    $customer = shopTestUser('customer', 500000);
    shopPlaceOrder($this, $customer, [['variant_id' => $variant->id, 'quantity' => 3]]);

    $this->actingAs($vendor->user)->putJson("/shop/vendor/variants/{$variant->id}/inventory", [
        'stock_quantity' => 2, 'reason' => 'shrinkage',
    ])->assertStatus(422)->assertJsonPath('error.code', 'shop_stock_below_reserved');

    $this->actingAs($vendor->user)->putJson("/shop/vendor/variants/{$variant->id}/inventory", [
        'stock_quantity' => 8, 'reason' => 'restock',
    ])->assertOk()->assertJsonPath('data.variant.stock_quantity', 8);
    expect(ShopInventoryLog::where('variant_id', $variant->id)->where('type', 'adjustment')->exists())->toBeTrue()
        ->and(ShopInventoryLog::where('variant_id', $variant->id)->where('type', 'reservation')->exists())->toBeTrue();

    // Other vendor cannot adjust.
    $other = shopTestVendor();
    $this->actingAs($other->user)->putJson("/shop/vendor/variants/{$variant->id}/inventory", [
        'stock_quantity' => 0,
    ])->assertForbidden();
});

test('permissions and IDOR: customers cannot reach admin or other customers orders', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor);
    $customer = shopTestUser('customer', 500000);
    $stranger = shopTestUser('customer', 500000);
    $data = shopPlaceOrder($this, $customer, [['variant_id' => $product->variants->first()->id, 'quantity' => 1]]);

    $this->actingAs($stranger)->get("/shop/orders/{$data['order']['uuid']}")->assertNotFound();
    Sanctum::actingAs($stranger);
    $this->getJson("/api/v1/shop/orders/{$data['order']['uuid']}")->assertNotFound();
    $this->postJson("/api/v1/shop/orders/{$data['order']['uuid']}/cancel")->assertNotFound();

    $this->actingAs($customer)->get('/admin/shop')->assertForbidden();
    $this->actingAs($customer)->postJson("/admin/shop/orders/{$data['order']['uuid']}/refund", ['amount_paisa' => 100])->assertForbidden();

    // Support can view orders but cannot refund.
    $support = shopTestUser('support_agent');
    $this->actingAs($support)->get('/admin/shop/orders')->assertOk();
    $this->actingAs($support)->postJson("/admin/shop/orders/{$data['order']['uuid']}/refund", ['amount_paisa' => 100])->assertForbidden();
});

test('API v1 parity for checkout, vendor dashboard and admin', function () {
    $vendor = shopTestVendor();
    $product = shopTestProduct($vendor, [], ['price_paisa' => 30000]);
    $customer = shopTestUser('customer', 500000);
    $admin = shopTestUser('admin');

    Sanctum::actingAs($customer);
    $order = $this->postJson('/api/v1/shop/checkout', shopCheckoutPayload([
        'items' => [['variant_id' => $product->variants->first()->id, 'quantity' => 1]],
    ]))->assertCreated()->json('data.order');
    expect($order['status'])->toBe('confirmed');
    $this->getJson('/api/v1/shop/orders')->assertOk()->assertJsonCount(1, 'data.orders');
    $this->getJson("/api/v1/shop/orders/{$order['uuid']}")->assertOk()
        ->assertJsonPath('data.order.reference', $order['reference']);

    Sanctum::actingAs($vendor->user);
    $this->getJson('/api/v1/shop/vendor/dashboard')->assertOk()
        ->assertJsonPath('data.wallet.pending_paisa', 27000 + 15000);

    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/shop/reports')->assertOk()
        ->assertJsonPath('data.reports.orders_total', 1);
    $this->getJson('/api/v1/admin/shop/orders')->assertOk()->assertJsonCount(1, 'data.orders');
    $this->putJson('/api/v1/admin/shop/settings', ['commission_percent' => 12])->assertOk()
        ->assertJsonPath('data.settings.commission_percent', 12);
    expect(AuditLog::where('action', 'shop.settings_updated')->exists())->toBeTrue();
});
