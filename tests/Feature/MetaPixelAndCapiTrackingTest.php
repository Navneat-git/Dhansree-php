<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\BackorderPolicy;
use App\Enums\GstRegistrationType;
use App\Enums\GstSupplyType;
use App\Enums\OrderAddressType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\InventoryLevel;
use App\Models\InventoryLocation;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use App\Services\Storefront\CartService;
use App\Support\Auth\AdminSessionManager;
use App\Support\Commerce\OrderNumber;
use App\Support\Razorpay\Signature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaPixelAndCapiTrackingTest extends TestCase
{
    use DatabaseTransactions;

    private AdminUser $admin;
    private string $rawAdminToken;

    protected function setUp(): void
    {
        parent::setUp();
        StoreSettings::clearCouponCache();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'meta_capi_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Meta Tracking Admin',
            'password_hash' => '$argon2id$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);
        $this->admin->roles()->attach($role->id);

        $sessionData = AdminSessionManager::createSession($this->admin);
        $this->rawAdminToken = $sessionData['token'];
    }

    private function configureMetaPixelAndCapi(?string $testEventCode = null): StoreSettings
    {
        $store = StoreSettings::current();
        $store->ads_meta_pixel_id = '1783488586189258';
        $store->meta_capi_access_token = 'EAAB_test_capi_token_12345';
        $store->meta_test_event_code = $testEventCode;
        $store->save();

        return $store;
    }

    /**
     * @return array{0: Category, 1: Product, 2: ProductVariant}
     */
    private function createTestProductAndVariant(string $sku = 'META-SKU-101', int $pricePaise = 149900): array
    {
        $category = Category::first() ?? Category::create([
            'name' => 'Cotton Suits',
            'slug' => 'cotton-suits-' . uniqid(),
            'is_visible' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jaipur Handblock Suit ' . uniqid(),
            'slug' => 'jaipur-handblock-suit-' . uniqid(),
            'brand' => 'Dhansree',
            'status' => 'ACTIVE',
            'published_at' => now(),
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'price_paise' => $pricePaise,
            'mrp_paise' => $pricePaise + 50000,
            'cost_paise' => 65000,
            'option_signature' => 'Indigo / M',
            'weight_grams' => 350,
            'position' => 1,
        ]);

        InventoryItem::firstOrCreate(
            ['variant_id' => $variant->id],
            ['backorder_policy' => BackorderPolicy::STOP_SALE, 'low_stock_threshold' => 5]
        );

        $location = InventoryLocation::first() ?? InventoryLocation::create([
            'code' => 'JAIPUR-WH',
            'name' => 'Jaipur Main Warehouse',
            'is_active' => true,
            'is_default' => true,
        ]);

        InventoryLevel::updateOrCreate(
            ['variant_id' => $variant->id, 'location_id' => $location->id],
            ['on_hand' => 25, 'reserved' => 0]
        );

        return [$category, $product, $variant];
    }

    private function createOrderWithItem(Product $product, ProductVariant $variant, array $orderOverrides = []): Order
    {
        $orderNum = $orderOverrides['order_number'] ?? OrderNumber::generate();
        $totalPaise = $variant->price_paise;
        $taxablePaise = (int) round($totalPaise / 1.05);
        $taxPaise = $totalPaise - $taxablePaise;
        $cgstPaise = intdiv($taxPaise, 2);
        $sgstPaise = $taxPaise - $cgstPaise;
        $paymentMethod = $orderOverrides['payment_method'] ?? PaymentMethod::COD;
        $isOnline = $paymentMethod === PaymentMethod::ONLINE || $paymentMethod === 'ONLINE';

        $order = Order::create(array_merge([
            'order_number' => $orderNum,
            'checkout_key_hash' => hash('sha256', uniqid('', true)),
            'request_hash' => hash('sha256', uniqid('', true)),
            'status' => OrderStatus::CONFIRMED,
            'payment_status' => PaymentStatus::PENDING,
            'payment_method' => PaymentMethod::COD,
            'customer_name' => 'Priya Sharma',
            'customer_email' => 'priya.' . uniqid() . '@example.com',
            'customer_phone' => '+919829012345',
            'currency' => 'INR',
            'prices_include_tax' => true,
            'gst_registration_type' => GstRegistrationType::REGULAR,
            'store_state_code' => '08',
            'place_of_supply_state_code' => '08',
            'supply_type' => GstSupplyType::INTRA_STATE,
            'item_count' => 1,
            'subtotal_paise' => $totalPaise,
            'discount_paise' => 0,
            'shipping_paise' => 0,
            'shipping_gst_rate_bps' => 1800,
            'shipping_taxable_paise' => 0,
            'shipping_tax_paise' => 0,
            'taxable_paise' => $taxablePaise,
            'cgst_paise' => $cgstPaise,
            'sgst_paise' => $sgstPaise,
            'igst_paise' => 0,
            'tax_paise' => $taxPaise,
            'total_paise' => $totalPaise,
            'placed_at' => now(),
            'payment_due_at' => $isOnline ? now()->addMinutes(30) : null,
        ], $orderOverrides));

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'product_name' => $product->name,
            'variant_title' => $variant->option_signature ?: 'Default',
            'option_values' => ['Option' => $variant->option_signature ?: 'Default'],
            'quantity' => 1,
            'unit_price_paise' => $totalPaise,
            'mrp_paise' => $variant->mrp_paise,
            'discount_paise' => 0,
            'gst_rate_bps' => 500,
            'taxable_paise' => $taxablePaise,
            'cgst_paise' => $cgstPaise,
            'sgst_paise' => $sgstPaise,
            'igst_paise' => 0,
            'tax_paise' => $taxPaise,
            'line_total_paise' => $totalPaise,
            'position' => 1,
            'created_at' => now(),
        ]);

        OrderAddress::create([
            'order_id' => $order->id,
            'type' => OrderAddressType::SHIPPING,
            'recipient_name' => 'Priya Sharma',
            'phone' => '+919829012345',
            'line1' => '18 Johari Bazar',
            'city' => 'Jaipur',
            'state_code' => '08',
            'state_name' => 'Rajasthan',
            'postal_code' => '302003',
            'country' => 'IN',
            'created_at' => now(),
        ]);

        return $order->fresh(['items', 'addresses']);
    }

    public function test_admin_can_save_meta_capi_access_token_and_test_event_code(): void
    {
        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawAdminToken)
            ->from('/admin/settings')
            ->put('/admin/settings', [
                'section' => 'social_seo',
                'ads_meta_pixel_id' => '1783488586189258',
                'meta_capi_access_token' => 'EAAB_live_token_abc123',
                'meta_test_event_code' => 'test9876',
            ]);

        $response->assertRedirect('/admin/settings');
        $store = StoreSettings::current()->fresh();
        $this->assertSame('1783488586189258', $store->ads_meta_pixel_id);
        $this->assertSame('EAAB_live_token_abc123', $store->meta_capi_access_token);
        $this->assertSame('TEST9876', $store->meta_test_event_code);
    }

    public function test_storefront_layout_search_pdp_checkout_and_wishlist_emit_consistent_meta_tracking(): void
    {
        $this->configureMetaPixelAndCapi();
        [, $product, $variant] = $this->createTestProductAndVariant('KURTA-META-01', 149900);

        // 1. Homepage: PageView deduplication + wishlist helper + eventID forwarding
        $home = $this->get('/');
        $home->assertStatus(200);
        $home->assertSee('window.__dsMetaCapiEnabled = true;', false);
        $home->assertSee("fbq('track', 'PageView', {}, { eventID: window.__dsPageViewId });", false);
        $home->assertSee("window.dhansreeTrack('add_to_wishlist'", false);
        $home->assertSee("window.fbq('track', fbEvent, metaPayload, { eventID: eventId });", false);

        // 2. Search page: Search event with query & INR currency
        $search = $this->get('/search?q=Handblock');
        $search->assertStatus(200);
        $search->assertSee("window.dhansreeTrack('search'", false);
        $search->assertSee('search_string:', false);
        $search->assertSee('Handblock', false);
        $search->assertSee("currency: 'INR'", false);

        // 3. Product detail page: ViewContent with matching catalog SKU & INR
        $pdp = $this->get('/product/' . $product->slug);
        $pdp->assertStatus(200);
        $pdp->assertSee("window.dhansreeTrack('view_item'", false);
        $pdp->assertSee($variant->sku, false);
        $pdp->assertSee("currency: 'INR'", false);

        // 4. Checkout page: fixed InitiateCheckout reads variant.sku & unit_price_paise + fires add_payment_info
        $checkout = $this->withSession([
            CartService::SESSION_KEY => [
                $variant->id => ['quantity' => 1],
            ],
        ])->get('/checkout');

        $checkout->assertStatus(200);
        $checkout->assertSee('buildTrackItems()', false);
        $checkout->assertSee("window.dhansreeTrack('begin_checkout'", false);
        $checkout->assertSee("window.dhansreeTrack('add_payment_info'", false);
        $checkout->assertDontSee('DS-PROD-undefined', false);

        // 5. Wishlist toggle returns structured catalog item on add
        $wishRes = $this->postJson('/wishlist/toggle', ['product_id' => $product->id]);
        $wishRes->assertStatus(200);
        $wishRes->assertJsonPath('added', true);
        $wishRes->assertJsonPath('item.id', $variant->sku);
        $wishRes->assertJsonPath('item.product_id', $product->id);
        $wishPrice = (float) $wishRes->json('item.price');
        $this->assertGreaterThan(0, $wishPrice);
        $this->assertLessThanOrEqual(1499, $wishPrice);
        $pdp->assertSee('value: ' . $wishRes->json('item.price') . ',', false);
    }

    public function test_browser_bridge_forwards_allowed_events_with_matching_event_id_and_rejects_purchase(): void
    {
        $this->configureMetaPixelAndCapi('TEST12345');
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        // Allowed browser event mirrors to CAPI with matching event_id & test_event_code
        $ok = $this->withCredentials()
            ->withUnencryptedCookie('_fbp', 'fb.1.1700000000.999999')
            ->postJson('/tracking/meta-event', [
                'event_name' => 'ViewContent',
                'event_id' => 'ds_1700000000_view',
                'event_source_url' => 'https://dhansree.com/product/jaipur-suit',
                'custom_data' => [
                    'currency' => 'INR',
                    'value' => 1499,
                    'content_type' => 'product',
                    'content_ids' => ['KURTA-META-01'],
                    'contents' => [['id' => 'KURTA-META-01', 'quantity' => 1, 'item_price' => 1499]],
                    'ignored_extra_field' => 'strip-me',
                ],
            ]);

        $ok->assertStatus(204);

        Http::assertSentCount(1);
        $recorded = Http::recorded();
        /** @var HttpClientRequest $req */
        $req = $recorded[0][0];
        $data = $req->data();
        $ev = $data['data'][0] ?? [];

        $this->assertStringContainsString('https://graph.facebook.com/v21.0/1783488586189258/events', $req->url());
        $this->assertSame('TEST12345', $data['test_event_code'] ?? null);
        $this->assertSame('ViewContent', $ev['event_name'] ?? null);
        $this->assertSame('ds_1700000000_view', $ev['event_id'] ?? null);
        $this->assertSame('fb.1.1700000000.999999', $ev['user_data']['fbp'] ?? null);
        $this->assertSame('INR', $ev['custom_data']['currency'] ?? null);
        $this->assertSame(['KURTA-META-01'], $ev['custom_data']['content_ids'] ?? null);
        $this->assertArrayNotHasKey('ignored_extra_field', $ev['custom_data'] ?? []);

        // Browser bridge MUST NOT accept Purchase directly (server-authoritative only)
        $blocked = $this->postJson('/tracking/meta-event', [
            'event_name' => 'Purchase',
            'event_id' => 'purchase_fake_1',
        ]);
        $blocked->assertStatus(422);
    }

    public function test_cod_order_fires_capi_once_and_order_confirmed_deduplicates_browser_purchase_on_refresh(): void
    {
        $this->configureMetaPixelAndCapi();
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        [, , $variant] = $this->createTestProductAndVariant('COD-SKU-777', 129900);
        $email = 'cod.buyer.' . uniqid() . '@example.com';

        $placeResponse = $this->withSession([
            CartService::SESSION_KEY => [
                $variant->id => ['quantity' => 1],
            ],
        ])->withUnencryptedCookies([
            '_fbp' => 'fb.1.1700000001.111222',
        ])->postJson('/checkout/place', [
            'name' => 'Kavita Rao',
            'email' => $email,
            'phone' => '9829098290',
            'line1' => '12 Johari Bazar',
            'city' => 'Jaipur',
            'state_code' => '08',
            'postal_code' => '302003',
            'payment_method' => 'COD',
        ]);

        $placeResponse->assertStatus(200);
        preg_match('#/order/([^/]+)/confirmed#', (string) $placeResponse->json('redirect_url'), $m);
        $orderNumber = $m[1] ?? '';
        $this->assertNotEmpty($orderNumber);

        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $this->assertNotNull($order->meta_purchase_sent_at);

        // COD placement immediately fires exactly 1 CAPI Purchase event
        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $req) use ($orderNumber): bool {
            $ev = $req->data()['data'][0] ?? [];
            return ($ev['event_name'] ?? null) === 'Purchase'
                && ($ev['event_id'] ?? null) === 'purchase_' . $orderNumber
                && ($ev['custom_data']['currency'] ?? null) === 'INR'
                && ($ev['custom_data']['order_id'] ?? null) === $orderNumber
                && in_array('COD-SKU-777', $ev['custom_data']['content_ids'] ?? [], true)
                && !empty($ev['user_data']['em'][0])
                && !empty($ev['user_data']['ph'][0]);
        });

        // First visit to /order/{orderNumber}/confirmed renders browser Purchase once with matching event_id & skipCapi: true
        $firstView = $this->get('/order/' . $orderNumber . '/confirmed');
        $firstView->assertStatus(200);
        $firstView->assertSee('Order Confirmed');
        $firstView->assertSee("window.dhansreeTrack('purchase'", false);
        $firstView->assertSee("event_id: 'purchase_" . $orderNumber . "'", false);
        $firstView->assertSee('skipCapi: true', false);
        $this->assertNotNull($order->fresh()->meta_purchase_browser_tracked_at);

        // Refresh / second visit MUST NOT emit browser Purchase or resend CAPI Purchase
        $refreshView = $this->get('/order/' . $orderNumber . '/confirmed');
        $refreshView->assertStatus(200);
        $refreshView->assertSee('Order Confirmed');
        $refreshView->assertDontSee("window.dhansreeTrack('purchase'", false);
        Http::assertSentCount(1);
    }

    public function test_pending_or_failed_razorpay_order_never_fires_purchase_on_confirmation_page(): void
    {
        $this->configureMetaPixelAndCapi();
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        [, $product, $variant] = $this->createTestProductAndVariant('PEND-SKU-01', 199900);
        $pendingOrder = $this->createOrderWithItem($product, $variant, [
            'status' => OrderStatus::PENDING_PAYMENT,
            'payment_status' => PaymentStatus::PENDING,
            'payment_method' => PaymentMethod::ONLINE,
        ]);

        $response = $this->get('/order/' . $pendingOrder->order_number . '/confirmed');
        $response->assertStatus(200);
        $response->assertSee('Payment Pending');
        $response->assertDontSee('Order Confirmed');
        $response->assertDontSee("window.dhansreeTrack('purchase'", false);

        Http::assertNothingSent();
        $this->assertNull($pendingOrder->fresh()->meta_purchase_sent_at);
        $this->assertNull($pendingOrder->fresh()->meta_purchase_browser_tracked_at);
    }

    public function test_razorpay_verify_and_duplicate_webhook_emit_only_one_capi_purchase(): void
    {
        $this->configureMetaPixelAndCapi();
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        config()->set('store.razorpay_enabled', true);
        config()->set('store.razorpay.key_id', 'rzp_test_liveish_123');
        config()->set('store.razorpay.key_secret', 'secret_key_for_test_123');
        config()->set('store.razorpay.webhook_secret', 'wh_secret_for_test_123');

        [, $product, $variant] = $this->createTestProductAndVariant('RZP-SKU-01', 219900);
        $order = $this->createOrderWithItem($product, $variant, [
            'status' => OrderStatus::PENDING_PAYMENT,
            'payment_status' => PaymentStatus::PENDING,
            'payment_method' => PaymentMethod::ONLINE,
        ]);

        $rzpOrderId = 'order_RzpTest123456';
        $rzpPaymentId = 'pay_RzpPay987654';

        Payment::create([
            'order_id' => $order->id,
            'method' => PaymentMethod::ONLINE,
            'status' => PaymentStatus::PENDING,
            'amount_paise' => $order->total_paise,
            'currency' => 'INR',
            'provider' => 'razorpay',
            'provider_reference' => $rzpOrderId,
        ]);

        // 1. Browser verifies Razorpay checkout callback -> order confirmed + 1 CAPI Purchase sent
        $verifySig = Signature::checkout($rzpOrderId, $rzpPaymentId, 'secret_key_for_test_123');
        $verifyRes = $this->postJson('/checkout/razorpay/verify', [
            'order_number' => $order->order_number,
            'razorpay_order_id' => $rzpOrderId,
            'razorpay_payment_id' => $rzpPaymentId,
            'razorpay_signature' => $verifySig,
        ]);

        $verifyRes->assertStatus(200);
        $verifyRes->assertJson(['success' => true]);
        $this->assertNotNull($order->fresh()->meta_purchase_sent_at);
        Http::assertSentCount(1);

        // 2. Duplicate Razorpay webhook arrives afterwards -> MUST NOT fire second CAPI Purchase
        $webhookPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => $rzpPaymentId,
                        'order_id' => $rzpOrderId,
                        'amount' => $order->total_paise,
                        'currency' => 'INR',
                        'status' => 'captured',
                    ],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES);
        $whSig = Signature::webhook((string) $webhookPayload, 'wh_secret_for_test_123');

        $whRes = $this->call(
            'POST',
            '/webhooks/razorpay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            ],
            $webhookPayload
        );
        $whRes->assertStatus(200);

        Http::assertSentCount(1);
    }

    public function test_unredirected_razorpay_webhook_confirms_order_and_fires_capi_purchase_without_webhook_ip(): void
    {
        $this->configureMetaPixelAndCapi();
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        config()->set('store.razorpay.webhook_secret', 'wh_secret_async_456');

        [, $product, $variant] = $this->createTestProductAndVariant('RZP-WH-02', 179900);
        $order = $this->createOrderWithItem($product, $variant, [
            'status' => OrderStatus::PENDING_PAYMENT,
            'payment_status' => PaymentStatus::PENDING,
            'payment_method' => PaymentMethod::ONLINE,
        ]);

        $rzpOrderId = 'order_RzpAsync999';
        $rzpPaymentId = 'pay_RzpAsync888';

        Payment::create([
            'order_id' => $order->id,
            'method' => PaymentMethod::ONLINE,
            'status' => PaymentStatus::PENDING,
            'amount_paise' => $order->total_paise,
            'currency' => 'INR',
            'provider' => 'razorpay',
            'provider_reference' => $rzpOrderId,
        ]);

        $webhookPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => $rzpPaymentId,
                        'order_id' => $rzpOrderId,
                        'amount' => $order->total_paise,
                        'currency' => 'INR',
                        'status' => 'captured',
                    ],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES);
        $whSig = Signature::webhook((string) $webhookPayload, 'wh_secret_async_456');

        $whRes = $this->call(
            'POST',
            '/webhooks/razorpay',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => '52.66.75.174',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => $whSig,
            ],
            $webhookPayload
        );
        $whRes->assertStatus(200);

        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::CONFIRMED, $fresh->status);
        $this->assertSame(PaymentStatus::PAID, $fresh->payment_status);
        $this->assertNotNull($fresh->meta_purchase_sent_at);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $req) use ($order): bool {
            $ev = $req->data()['data'][0] ?? [];
            return ($ev['event_name'] ?? null) === 'Purchase'
                && ($ev['event_id'] ?? null) === 'purchase_' . $order->order_number
                && !array_key_exists('client_ip_address', $ev['user_data'] ?? []);
        });
    }
}
