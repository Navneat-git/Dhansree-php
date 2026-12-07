<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\CouponType;
use App\Enums\ProductStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\InventoryItem;
use App\Models\InventoryLevel;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use App\Services\Feeds\ProductFeedService;
use App\Services\Marketing\GoogleAutomatedDiscountService;
use App\Services\Storefront\CartService;
use App\Support\Auth\AdminSessionManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class GoogleAutomatedDiscountsTest extends TestCase
{
    use DatabaseTransactions;

    private AdminUser $admin;
    private string $rawSessionToken;

    protected function setUp(): void
    {
        parent::setUp();
        StoreSettings::clearCouponCache();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'gad_admin_' . uniqid() . '@dhansree.test',
            'name' => 'GAD Admin',
            'password_hash' => '$argon2id$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);

        $this->admin->roles()->attach($role->id);
        $sessionData = AdminSessionManager::createSession($this->admin);
        $this->rawSessionToken = $sessionData['token'];
    }

    private function addStockToVariant(ProductVariant $variant, int $qty = 10): void
    {
        InventoryItem::firstOrCreate(
            ['variant_id' => $variant->id],
            ['backorder_policy' => 'STOP_SALE']
        );

        $location = InventoryLocation::firstOrCreate(
            ['code' => 'MAIN'],
            ['name' => 'Main Location', 'is_active' => true, 'is_default' => true]
        );

        InventoryLevel::create([
            'variant_id' => $variant->id,
            'location_id' => $location->id,
            'on_hand' => $qty,
            'reserved' => 0,
        ]);
    }

    private function createEcKeyPair(): array
    {
        $res = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);

        openssl_pkey_export($res, $privateKeyPem);
        $details = openssl_pkey_get_details($res);

        return [$privateKeyPem, $details['key']];
    }

    private function signEs256Jwt(array $payload, string $privateKeyPem): string
    {
        $headerB64 = $this->base64UrlEncode((string) json_encode(['alg' => 'ES256', 'typ' => 'JWT']));
        $payloadB64 = $this->base64UrlEncode((string) json_encode($payload));
        $signingInput = $headerB64 . '.' . $payloadB64;

        openssl_sign($signingInput, $derSig, $privateKeyPem, OPENSSL_ALGO_SHA256);
        $rawSig = $this->derToRawEcdsa($derSig);

        return $signingInput . '.' . $this->base64UrlEncode($rawSig);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function derToRawEcdsa(string $der): string
    {
        $offset = 2; // Skip 0x30 and total length
        if (ord($der[1]) > 0x80) {
            $offset += (ord($der[1]) - 0x80);
        }

        // R integer
        $rLen = ord($der[$offset + 1]);
        $r = substr($der, $offset + 2, $rLen);
        $offset += 2 + $rLen;

        // S integer
        $sLen = ord($der[$offset + 1]);
        $s = substr($der, $offset + 2, $sLen);

        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        return substr($r, -32) . substr($s, -32);
    }

    public function test_compute_google_automated_pricing_applies_shipping_margin_min_profit_and_google_bounds(): void
    {
        $store = StoreSettings::current();
        $store->google_automated_discounts_enabled = true;
        $store->google_min_shipping_addon_paise = 8000; // Rs 80
        $store->google_min_margin_multiplier = 1.30;
        $store->google_min_profit_paise = 20000; // Rs 200
        $store->google_max_extra_discount_pct = null;

        // Case 1: Cost = 900, Sale = 1799
        // Formula 1: ceil((900 + 80) * 1.3) = 1274
        // Formula 2: ceil(900 + 200) = 1100
        // Max = 1274 (within [90, 1709.05])
        $res1 = $store->computeGoogleAutomatedPricing(900, 1799);
        $this->assertSame(900.0, $res1['cogs']);
        $this->assertSame(1274.0, $res1['min_price']);

        // Case 2: Low cost where +200 profit dominates: Cost = 350, Sale = 999
        // Formula 1: ceil((350 + 80) * 1.3) = 559
        // Formula 2: ceil(350 + 200) = 550
        // Now Cost = 200, Sale = 799 -> (200+80)*1.3=364, 200+200=400 -> max=400
        $res2 = $store->computeGoogleAutomatedPricing(200, 799);
        $this->assertSame(200.0, $res2['cogs']);
        $this->assertSame(400.0, $res2['min_price']);

        // Case 3: Cap at max_extra_discount_pct = 15% on Sale = 2000 -> cap floor = 1700
        $store->google_max_extra_discount_pct = 15;
        $res3 = $store->computeGoogleAutomatedPricing(900, 2000);
        $this->assertSame(1700.0, $res3['min_price']);

        // Case 4: Cost too close to sale price (violates >= 5% lower rule): Cost = 1000, Sale = 1199
        // Formula floor = 1404 > 95% of 1199 (1139.05) -> min_price is safely null
        $store->google_max_extra_discount_pct = null;
        $res4 = $store->computeGoogleAutomatedPricing(1000, 1199);
        $this->assertSame(1000.0, $res4['cogs']);
        $this->assertNull($res4['min_price']);
    }

    public function test_google_merchant_feed_includes_cost_of_goods_sold_and_auto_pricing_min_price(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'kurta-set'],
            ['name' => 'Kurta Set', 'is_visible' => true]
        );

        $sku = 'GAD-FEED-' . strtoupper(Str::random(6));
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Google Feed Kurta Set ' . uniqid(),
            'slug' => 'google-feed-kurta-' . uniqid(),
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'price_paise' => 179900,
            'mrp_paise' => 249900,
            'cost_paise' => 90000,
            'option_signature' => 'standard',
            'weight_grams' => 350,
            'position' => 1,
        ]);
        $this->addStockToVariant($variant, 5);

        $store = StoreSettings::current();
        $store->fill([
            'google_automated_discounts_enabled' => true,
            'google_min_shipping_addon_paise' => 8000,
            'google_min_margin_multiplier' => 1.30,
            'google_min_profit_paise' => 20000,
            'google_max_extra_discount_pct' => null,
        ])->save();

        $csvContent = app(ProductFeedService::class)->generateGoogleMerchantCsv(false);

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csvContent);
        rewind($handle);
        $headers = fgetcsv($handle);
        $matchedRow = null;
        while (($row = fgetcsv($handle)) !== false) {
            $assoc = array_combine($headers, $row);
            if (($assoc['id'] ?? '') === $sku) {
                $matchedRow = $assoc;
                break;
            }
        }
        fclose($handle);

        $this->assertNotNull($matchedRow);
        $this->assertSame('900.00 INR', $matchedRow['cost_of_goods_sold']);
        $this->assertSame('1274.00 INR', $matchedRow['auto_pricing_min_price']);
    }

    public function test_valid_pv2_es256_jwt_applies_48h_price_lock_to_pdp_cart_and_checkout_without_double_coupon(): void
    {
        [$privateKey, $publicKey] = $this->createEcKeyPair();

        // Create featured coupon (WELCOME-10 10%) so normal item gets coupon discount while Google item does not double-stack
        $couponCode = 'TESTW10-' . strtoupper(Str::random(4));
        Coupon::create([
            'code' => $couponCode,
            'type' => CouponType::PERCENTAGE,
            'value' => 1000, // 10%
            'is_active' => true,
        ]);

        $store = StoreSettings::current();
        $store->fill([
            'featured_coupon_code' => $couponCode,
            'google_merchant_id' => '555123456',
            'google_automated_discounts_public_key' => $publicKey,
            'google_automated_discounts_enabled' => true,
        ])->save();
        StoreSettings::clearCouponCache();

        $category = Category::first() ?? Category::create([
            'name' => 'Suits',
            'slug' => 'suits-' . uniqid(),
            'is_active' => true,
        ]);

        $sku = 'GAD-PV2-' . strtoupper(Str::random(6));
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Google Offer Anarkali ' . uniqid(),
            'slug' => 'google-offer-anarkali-' . uniqid(),
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);

        $googleVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'price_paise' => 179900,
            'mrp_paise' => 249900,
            'cost_paise' => 90000,
            'option_signature' => 'google-v',
            'weight_grams' => 350,
            'position' => 1,
        ]);
        $this->addStockToVariant($googleVariant, 5);

        $normalVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'NORM-' . strtoupper(Str::random(6)),
            'price_paise' => 100000,
            'mrp_paise' => 129900,
            'cost_paise' => 50000,
            'option_signature' => 'normal-v',
            'weight_grams' => 350,
            'position' => 2,
        ]);
        $this->addStockToVariant($normalVariant, 5);

        $jwt = $this->signEs256Jwt([
            'exp' => time() + 1800,
            'm' => '555123456',
            'c' => 'INR',
            'o' => $sku,
            'p' => 1399,
            'pp' => 1799,
        ], $privateKey);

        // 1. Hit PDP with ?pv2=... and verify dynamic no-store header & Google offer rendering
        $pdpResponse = $this->get('/product/' . $product->slug . '?pv2=' . urlencode($jwt));
        $pdpResponse->assertStatus(200);
        $pdpResponse->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $pdpResponse->headers->get('Cache-Control'));
        $pdpResponse->assertSee('Google Shopping Exclusive Offer');
        $pdpResponse->assertSee('1,399');

        // 2. Session should now hold 48h lock; Cart should honor ₹1,399 on Google variant & normal featured coupon on normal variant
        $cartData = [
            $googleVariant->id => ['quantity' => 1],
            $normalVariant->id => ['quantity' => 1],
        ];
        session([CartService::SESSION_KEY => $cartData]);

        $cartSummary = app(CartService::class)->getCart();
        $this->assertSame(239900, $cartSummary['subtotal_paise']); // 1399 + 1000
        $this->assertSame(10000, $cartSummary['discount_paise']); // 10% ONLY on ₹1000 normal item (₹1399 Google offer excluded)
        $this->assertSame(229900, $cartSummary['effective_subtotal_paise']);

        $googleCartItem = collect($cartSummary['items'])->firstWhere('variant_id', $googleVariant->id);
        $this->assertTrue($googleCartItem['has_google_auto_discount']);
        $this->assertEquals(1399, $googleCartItem['price_rupees']);
        $this->assertEquals(1799, $googleCartItem['regular_price_rupees']);

        // 3. Checkout quote must NOT apply 10% coupon on ₹1399 (only ₹100 off ₹1000 normal item)
        $quoteResp = $this->postJson('/checkout/quote', [
            'coupon_code' => $couponCode,
            'state_code' => '08',
            'payment_method' => 'PREPAID',
        ]);
        $quoteResp->assertStatus(200);
        $quote = $quoteResp->json('quote');
        $this->assertSame(239900, $quote['subtotal_paise']);
        $this->assertSame(10000, $quote['discount_paise']); // 10% of ₹1000 ONLY = ₹100 (10000 paise)
        $quotedGoogleItem = collect($quote['items'])->firstWhere('variant.id', $googleVariant->id);
        $this->assertSame(139900, $quotedGoogleItem['line_total_paise']); // No double coupon stacking
        $quotedNormalItem = collect($quote['items'])->firstWhere('variant.id', $normalVariant->id);
        $this->assertSame(90000, $quotedNormalItem['line_total_paise']);
    }

    public function test_invalid_or_expired_pv2_token_or_below_cost_is_rejected(): void
    {
        [$privateKey, $publicKey] = $this->createEcKeyPair();
        $store = StoreSettings::current();
        $store->fill([
            'google_merchant_id' => '555123456',
            'google_automated_discounts_public_key' => $publicKey,
        ])->save();

        $category = Category::first() ?? Category::create([
            'name' => 'Suits',
            'slug' => 'suits-inv-' . uniqid(),
            'is_active' => true,
        ]);

        $sku = 'GAD-INV-' . strtoupper(Str::random(6));
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Rejected Token Kurta ' . uniqid(),
            'slug' => 'rejected-token-kurta-' . uniqid(),
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'price_paise' => 179900,
            'mrp_paise' => 249900,
            'cost_paise' => 90000,
            'option_signature' => 'standard',
            'weight_grams' => 300,
            'position' => 1,
        ]);

        // Expired token
        $expiredJwt = $this->signEs256Jwt([
            'exp' => time() - 60,
            'm' => '555123456',
            'c' => 'INR',
            'o' => $sku,
            'p' => 1399,
        ], $privateKey);

        $this->get('/product/' . $product->slug . '?pv2=' . urlencode($expiredJwt))->assertStatus(200);
        $this->assertNull(app(GoogleAutomatedDiscountService::class)->getActiveDiscountForVariant($variant->id));

        // Below cost token (p = 800 < cost 900)
        $belowCostJwt = $this->signEs256Jwt([
            'exp' => time() + 1800,
            'm' => '555123456',
            'c' => 'INR',
            'o' => $sku,
            'p' => 800,
        ], $privateKey);

        $this->get('/product/' . $product->slug . '?pv2=' . urlencode($belowCostJwt))->assertStatus(200);
        $this->assertNull(app(GoogleAutomatedDiscountService::class)->getActiveDiscountForVariant($variant->id));

        // Wrong signature / tampered payload
        $validJwt = $this->signEs256Jwt([
            'exp' => time() + 1800,
            'm' => '555123456',
            'c' => 'INR',
            'o' => $sku,
            'p' => 1399,
        ], $privateKey);
        $tamperedJwt = substr($validJwt, 0, -4) . 'AAAA';

        $this->get('/product/' . $product->slug . '?pv2=' . urlencode($tamperedJwt))->assertStatus(200);
        $this->assertNull(app(GoogleAutomatedDiscountService::class)->getActiveDiscountForVariant($variant->id));
    }

    public function test_admin_products_cost_status_filter_and_feeds_dashboard_readiness(): void
    {
        $category = Category::first() ?? Category::create([
            'name' => 'Kurtis',
            'slug' => 'kurtis-cost-' . uniqid(),
            'is_active' => true,
        ]);

        $missingName = 'Missing Cost Kurti ' . uniqid();
        $missingProduct = Product::create([
            'category_id' => $category->id,
            'name' => $missingName,
            'slug' => 'missing-cost-' . uniqid(),
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);
        ProductVariant::create([
            'product_id' => $missingProduct->id,
            'sku' => 'MISS-' . strtoupper(Str::random(6)),
            'price_paise' => 149900,
            'mrp_paise' => 199900,
            'cost_paise' => null,
            'option_signature' => 'standard',
            'weight_grams' => 300,
            'position' => 1,
        ]);

        $withCostName = 'Configured Cost Kurti ' . uniqid();
        $withCostProduct = Product::create([
            'category_id' => $category->id,
            'name' => $withCostName,
            'slug' => 'configured-cost-' . uniqid(),
            'status' => ProductStatus::ACTIVE,
            'published_at' => now(),
        ]);
        ProductVariant::create([
            'product_id' => $withCostProduct->id,
            'sku' => 'SETCOST-' . strtoupper(Str::random(6)),
            'price_paise' => 149900,
            'mrp_paise' => 199900,
            'cost_paise' => 70000,
            'option_signature' => 'standard',
            'weight_grams' => 300,
            'position' => 1,
        ]);

        $filterMissing = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.products.index', ['cost_status' => 'missing']));
        $filterMissing->assertStatus(200);
        $filterMissing->assertSee($missingName);
        $filterMissing->assertDontSee($withCostName);

        $filterSet = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.products.index', ['cost_status' => 'set']));
        $filterSet->assertStatus(200);
        $filterSet->assertSee($withCostName);
        $filterSet->assertDontSee($missingName);

        $feedsResp = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.feeds.index'));
        $feedsResp->assertStatus(200);
        $feedsResp->assertSee('Automated Discounts');
        $feedsResp->assertSee('Missing Cost Products');
    }

    public function test_admin_settings_saves_google_automated_discounts_configuration(): void
    {
        [, $publicKey] = $this->createEcKeyPair();

        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->put(route('admin.settings.update'), [
                'section' => 'social_seo',
                'google_automated_discounts_enabled' => '1',
                'google_merchant_id' => '987654321',
                'google_min_shipping_addon_rupees' => '80',
                'google_min_margin_multiplier' => '1.3',
                'google_min_profit_rupees' => '200',
                'google_max_extra_discount_pct' => '15',
                'google_automated_discounts_public_key' => $publicKey,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $fresh = StoreSettings::current()->fresh();
        $this->assertTrue((bool) $fresh->google_automated_discounts_enabled);
        $this->assertSame('987654321', $fresh->google_merchant_id);
        $this->assertSame(8000, $fresh->google_min_shipping_addon_paise);
        $this->assertSame(1.3, (float) $fresh->google_min_margin_multiplier);
        $this->assertSame(20000, $fresh->google_min_profit_paise);
        $this->assertSame(15.0, (float) $fresh->google_max_extra_discount_pct);
        $this->assertSame(trim($publicKey), $fresh->google_automated_discounts_public_key);
    }
}
