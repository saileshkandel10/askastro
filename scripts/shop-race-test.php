<?php
/**
 * Concurrent last-item purchase race check (MySQL): two processes check out
 * the only unit of a variant at the same time; exactly one order must be
 * placed and stock must never oversell.
 * Usage: DB_DATABASE=ask_astro_testing php scripts/shop-race-test.php
 * Dev/testing databases only — it creates throwaway users/products/orders.
 */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopVendor;
use App\Modules\Shop\Services\ShopOrderService;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\DB;

if (DB::connection()->getDriverName() !== 'mysql') {
    fwrite(STDERR, "MySQL required for row-lock race test.\n");
    exit(2);
}
(new RolePermissionSeeder)->run();
(new FinanceSeeder)->run();
(new ShopSeeder)->run();
$wallets = app(WalletService::class);

$vendorUser = User::factory()->create();
$vendorUser->assignRole('shop_vendor');
$vendor = ShopVendor::create([
    'user_id' => $vendorUser->id, 'status' => 'approved',
    'shop_name' => 'Race Shop '.uniqid(), 'slug' => 'race-shop-'.uniqid(),
    'contact_phone' => '9800000000', 'province' => 'bagmati',
    'district' => 'Kathmandu', 'municipality' => 'Kathmandu',
    'payout_method' => 'bank', 'payout_details' => '1234567890',
]);
$product = ShopProduct::create([
    'vendor_id' => $vendor->id, 'category_id' => ShopCategory::firstOrFail()->id,
    'slug' => 'race-product-'.uniqid(), 'name_en' => 'Race Item',
    'status' => 'published', 'published_at' => now(),
]);
$variant = $product->variants()->create([
    'sku' => 'RACE-'.uniqid(), 'name_en' => 'Only one',
    'price_paisa' => 10000, 'stock_quantity' => 1, 'reserved_quantity' => 0,
    'is_active' => true,
]);

$customers = [];
foreach ([1, 2] as $i) {
    $customer = User::factory()->create();
    $customer->assignRole('customer');
    $wallets->adjust($wallets->customerWallet($customer), 100000, 'race funds', 'shop-race-fund-'.$customer->id);
    $customers[$i] = $customer->id;
}

$address = [
    'recipient_name' => 'Race Buyer', 'phone' => '9841000000',
    'province' => 'bagmati', 'district' => 'Kathmandu',
    'municipality' => 'Kathmandu', 'ward' => '10', 'street' => 'Test',
];

$pids = [];
foreach ([1, 2] as $i) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::reconnect();
        try {
            app(ShopOrderService::class)->placeOrder(
                User::findOrFail($customers[$i]),
                array_merge($address, [
                    'payment_method' => 'wallet',
                    'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
                    'idempotency_key' => 'shop-race-'.$variant->id.'-'.$i,
                ]),
            );
            file_put_contents("/tmp/shop-race-{$variant->id}-{$i}", 'ok');
        } catch (Throwable $e) {
            file_put_contents("/tmp/shop-race-{$variant->id}-{$i}", 'fail:'.class_basename($e));
        }
        exit(0);
    }
    $pids[] = $pid;
}
foreach ($pids as $pid) {
    pcntl_waitpid($pid, $status);
}
$results = [
    file_get_contents("/tmp/shop-race-{$variant->id}-1"),
    file_get_contents("/tmp/shop-race-{$variant->id}-2"),
];
$variant->refresh();
echo 'results: '.implode(', ', $results).PHP_EOL;
echo "stock={$variant->stock_quantity} reserved={$variant->reserved_quantity} available={$variant->availableQuantity()}".PHP_EOL;
$ok = count(array_filter($results, fn ($r) => $r === 'ok')) === 1
    && $variant->stock_quantity === 1
    && $variant->reserved_quantity === 1
    && $variant->availableQuantity() === 0;
echo $ok ? "SHOP RACE TEST PASSED\n" : "SHOP RACE TEST FAILED\n";
exit($ok ? 0 : 1);
