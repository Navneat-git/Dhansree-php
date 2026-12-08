<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\CustomerStatus;
use App\Enums\GstRegistrationType;
use App\Enums\GstSupplyType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReviewStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Support\Auth\AdminSessionManager;
use App\Support\Auth\CustomerSessionManager;
use App\Support\Commerce\OrderNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ReviewSystemTest extends TestCase
{
    use DatabaseTransactions;

    private Customer $customer;
    private string $customerToken;
    private AdminUser $admin;
    private string $adminToken;
    private Product $product;
    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();

        // 1. Setup Customer
        $this->customer = Customer::create([
            'name' => 'Ananya Sen',
            'email' => 'ananya_' . uniqid() . '@example.com',
            'phone' => '+919876543211',
            'status' => CustomerStatus::ACTIVE,
            'email_verified_at' => now(),
        ]);
        $custSession = CustomerSessionManager::createSession($this->customer);
        $this->customerToken = $custSession['token'];

        // 2. Setup Super Admin
        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );
        $this->admin = AdminUser::create([
            'email' => 'rev_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Review Moderator',
            'password_hash' => '$argon2id$v=19$m=19456,t=2,p=1$fakehash',
            'status' => AdminUserStatus::ACTIVE,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'password_change_required' => false,
        ]);
        $this->admin->roles()->attach($role->id);
        $adminSession = AdminSessionManager::createSession($this->admin);
        $this->adminToken = $adminSession['token'];

        // 3. Setup Catalog
        $cat = Category::create([
            'name' => 'Silk Kurties',
            'slug' => 'silk-kurties-' . uniqid(),
            'is_visible' => true,
        ]);

        $this->product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Chanderi Pure Silk Kurti',
            'slug' => 'chanderi-pure-silk-' . uniqid(),
            'brand' => 'Dhansree',
            'status' => 'ACTIVE',
            'published_at' => now(),
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $this->product->id,
            'sku' => 'DS-SLK-' . strtoupper(uniqid()),
            'price_paise' => 299900,
            'mrp_paise' => 399900,
            'cost_paise' => 150000,
            'option_signature' => 'Maroon / M',
            'weight_grams' => 350,
            'position' => 1,
        ]);
    }

    private function asCustomer()
    {
        return $this->withUnencryptedCookie(CustomerSessionManager::getCookieName(), $this->customerToken);
    }

    private function asAdmin()
    {
        return $this->withUnencryptedCookie(AdminSessionManager::getCookieName(), $this->adminToken);
    }

    private function createOrderWithItem(OrderStatus $status): OrderItem
    {
        $order = Order::create([
            'order_number' => OrderNumber::generate(),
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone,
            'checkout_key_hash' => hash('sha256', uniqid('', true)),
            'request_hash' => hash('sha256', uniqid('', true)),
            'status' => $status,
            'payment_status' => PaymentStatus::PAID,
            'payment_method' => PaymentMethod::ONLINE,
            'currency' => 'INR',
            'prices_include_tax' => true,
            'gst_registration_type' => GstRegistrationType::REGULAR,
            'store_state_code' => '08',
            'place_of_supply_state_code' => '08',
            'supply_type' => GstSupplyType::INTRA_STATE,
            'item_count' => 1,
            'subtotal_paise' => 299900,
            'discount_paise' => 0,
            'shipping_paise' => 0,
            'shipping_gst_rate_bps' => 1800,
            'shipping_taxable_paise' => 0,
            'shipping_tax_paise' => 0,
            'taxable_paise' => 254152,
            'cgst_paise' => 22874,
            'sgst_paise' => 22874,
            'igst_paise' => 0,
            'tax_paise' => 45748,
            'total_paise' => 299900,
            'payment_due_at' => now()->addMinutes(30),
            'placed_at' => now(),
            'updated_at' => now(),
        ]);

        return OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'variant_id' => $this->variant->id,
            'product_name' => $this->product->name,
            'variant_title' => $this->variant->option_signature,
            'option_values' => ['Size' => 'M', 'Color' => 'Maroon'],
            'sku' => $this->variant->sku,
            'hsn_code' => '6204',
            'quantity' => 1,
            'unit_price_paise' => 299900,
            'mrp_paise' => 399900,
            'discount_paise' => 0,
            'gst_rate_bps' => 1800,
            'taxable_paise' => 254152,
            'cgst_paise' => 22874,
            'sgst_paise' => 22874,
            'igst_paise' => 0,
            'tax_paise' => 45748,
            'line_total_paise' => 299900,
            'position' => 1,
        ]);
    }

    public function test_customer_cannot_review_undelivered_item(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::CONFIRMED);

        $res = $this->asCustomer()->postJson('/account/reviews', [
            'order_item_id' => $item->id,
            'rating' => 5,
            'title' => 'Lovely item',
            'body' => 'I love the quality and smooth silk finish of this dress.',
        ]);

        $res->assertStatus(409);
        $res->assertSee('You can write a review once this order has been delivered');
    }

    public function test_customer_can_submit_review_for_delivered_item(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::DELIVERED);

        $res = $this->asCustomer()->postJson('/account/reviews', [
            'order_item_id' => $item->id,
            'rating' => 5,
            'title' => 'Exquisite Craftsmanship',
            'body' => 'Fabric quality is top notch and the fitting is completely true to size.',
        ]);

        $res->assertStatus(201);
        $reviewId = $res->json('data.id');

        $this->assertDatabaseHas('reviews', [
            'id' => $reviewId,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'order_item_id' => $item->id,
            'rating' => 5,
            'title' => 'Exquisite Craftsmanship',
            'status' => 'PENDING',
            'published_at' => null,
            'moderated_at' => null,
        ]);

        // Audit log recorded
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'REVIEW_SUBMITTED',
            'actor_type' => 'CUSTOMER',
            'actor_customer_id' => $this->customer->id,
            'entity_type' => 'review',
            'entity_id' => $reviewId,
        ]);
    }

    public function test_customer_cannot_submit_duplicate_review_for_same_item(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::DELIVERED);

        // First review
        $res1 = $this->asCustomer()->postJson('/account/reviews', [
            'order_item_id' => $item->id,
            'rating' => 5,
            'body' => 'Excellent quality and stitching.',
        ]);
        $res1->assertStatus(201);

        // Second review attempt on same item -> 409
        $res2 = $this->asCustomer()->postJson('/account/reviews', [
            'order_item_id' => $item->id,
            'rating' => 4,
            'body' => 'Trying to submit a second review for the same purchase.',
        ]);
        $res2->assertStatus(409);
        $res2->assertSee('already reviewed');
    }

    public function test_review_validation_rules(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::DELIVERED);

        // Rating too high (6)
        $res1 = $this->asCustomer()->postJson('/account/reviews', [
            'order_item_id' => $item->id,
            'rating' => 6,
            'body' => 'This body is sufficiently long.',
        ]);
        $res1->assertStatus(422);

        // Body too short (< 10 chars)
        $res2 = $this->asCustomer()->postJson('/account/reviews', [
            'order_item_id' => $item->id,
            'rating' => 5,
            'body' => 'Short',
        ]);
        $res2->assertStatus(422);
    }

    public function test_public_product_page_only_shows_approved_reviews(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::DELIVERED);

        // Create pending review
        $review = Review::create([
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'order_id' => $item->order_id,
            'order_item_id' => $item->id,
            'rating' => 5,
            'title' => 'Pending Review Headline',
            'body' => 'This is an awesome kurta awaiting review.',
            'status' => ReviewStatus::PENDING,
            'published_at' => null,
            'moderated_at' => null,
        ]);

        // Public page must NOT display pending review
        $resPublic = $this->get('/product/' . $this->product->slug);
        $resPublic->assertStatus(200);
        $resPublic->assertDontSee('Pending Review Headline');
        $resPublic->assertSee('No Reviews Yet');

        // Admin approves review
        $approveRes = $this->asAdmin()->post("/admin/reviews/{$review->id}/moderate", [
            'action' => 'APPROVE',
            'note' => 'Authentic customer feedback',
        ]);
        $approveRes->assertRedirect();

        $review->refresh();
        $this->assertEquals(ReviewStatus::APPROVED, $review->status);
        $this->assertNotNull($review->published_at);
        $this->assertNotNull($review->moderated_at);

        // Public page NOW displays approved review and rating summary
        $resPublic2 = $this->get('/product/' . $this->product->slug);
        $resPublic2->assertStatus(200);
        $resPublic2->assertSee('Pending Review Headline');
        $resPublic2->assertSee('Ananya S.');
        $resPublic2->assertSee('Verified Purchase');
        $resPublic2->assertSee('5.0');
    }

    public function test_admin_can_reject_and_hide_reviews(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::DELIVERED);

        $review = Review::create([
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'order_id' => $item->order_id,
            'order_item_id' => $item->id,
            'rating' => 1,
            'title' => 'Abusive Post',
            'body' => 'Spam content that should be rejected by moderators.',
            'status' => ReviewStatus::PENDING,
            'published_at' => null,
            'moderated_at' => null,
        ]);

        // Reject
        $rejectRes = $this->asAdmin()->post("/admin/reviews/{$review->id}/moderate", [
            'action' => 'REJECT',
            'note' => 'Inappropriate content',
        ]);
        $rejectRes->assertRedirect();

        $review->refresh();
        $this->assertEquals(ReviewStatus::REJECTED, $review->status);
        $this->assertNull($review->published_at);
        $this->assertEquals('Inappropriate content', $review->moderation_note);

        // Audit log for rejection
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'REVIEW_REJECTED',
            'actor_type' => 'ADMIN',
            'actor_admin_user_id' => $this->admin->id,
            'entity_id' => $review->id,
        ]);
    }

    public function test_customer_can_edit_review_within_30_days(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::DELIVERED);

        $review = Review::create([
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'order_id' => $item->order_id,
            'order_item_id' => $item->id,
            'rating' => 4,
            'title' => 'Good Fit',
            'body' => 'Initial review text that is sufficiently long.',
            'status' => ReviewStatus::APPROVED,
            'published_at' => now(),
            'moderated_at' => now(),
            'moderated_by_admin_user_id' => $this->admin->id,
        ]);

        // Customer edits review
        $editRes = $this->asCustomer()->putJson("/account/reviews/{$review->id}", [
            'rating' => 5,
            'title' => 'Updated Fit - Amazing!',
            'body' => 'After washing and wearing, this kurta fits even better.',
        ]);

        $editRes->assertStatus(200);

        $review->refresh();
        $this->assertEquals(5, $review->rating);
        $this->assertEquals('Updated Fit - Amazing!', $review->title);
        // Resets to PENDING and clears published_at
        $this->assertEquals(ReviewStatus::PENDING, $review->status);
        $this->assertNull($review->published_at);
        $this->assertNull($review->moderated_at);
    }

    public function test_product_page_shows_inline_write_review_button_for_delivered_buyer(): void
    {
        $item = $this->createOrderWithItem(OrderStatus::DELIVERED);

        $res = $this->asCustomer()->get('/product/' . $this->product->slug);
        $res->assertStatus(200);
        $res->assertSee('Write a Review');
        $res->assertSee('order_item_id');
        $res->assertSee((string) $item->id);
    }

    public function test_admin_can_create_and_publish_customer_review_without_order(): void
    {
        $postRes = $this->asAdmin()->post('/admin/reviews', [
            'product_id' => $this->product->id,
            'reviewer_name' => 'Meera K.',
            'variant_label' => 'Size M · Rose Pink',
            'rating' => 5,
            'title' => 'Soft breathable fabric',
            'body' => 'Ordered via WhatsApp and loved the fitting and stitching finish.',
            'publish_now' => '1',
            'is_verified_purchase' => '0',
        ]);

        $postRes->assertRedirect();
        $postRes->assertSessionHas('success');

        $review = Review::where('product_id', $this->product->id)
            ->where('reviewer_name', 'Meera K.')
            ->firstOrFail();

        $this->assertNull($review->customer_id);
        $this->assertNull($review->order_id);
        $this->assertNull($review->order_item_id);
        $this->assertFalse($review->is_verified_purchase);
        $this->assertEquals(ReviewStatus::APPROVED, $review->status);
        $this->assertNotNull($review->published_at);
        $this->assertNotNull($review->moderated_at);

        $publicRes = $this->get('/product/' . $this->product->slug);
        $publicRes->assertStatus(200);
        $publicRes->assertSee('Soft breathable fabric');
        $publicRes->assertSee('Meera K.');
        $publicRes->assertSee('Size M · Rose Pink');
        $publicRes->assertSee('Customer Feedback');
    }

    public function test_account_orders_shows_write_a_review_prompt_for_unreviewed_delivered_order(): void
    {
        $this->createOrderWithItem(OrderStatus::DELIVERED);

        $res = $this->asCustomer()->get('/account/orders');
        $res->assertStatus(200);
        $res->assertSee('Write a Review');
    }

    public function test_admin_can_download_review_csv_template(): void
    {
        $res = $this->asAdmin()->get('/admin/reviews/template');
        $res->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));

        $content = $res->streamedContent();
        $this->assertStringContainsString('product_id,product_name,product_slug,sku,reviewer_name,variant_label,rating,review_title,review_body,verified_purchase,publish_now', $content);
        $this->assertStringContainsString($this->product->slug, $content);
    }

    public function test_admin_can_bulk_import_offline_and_phone_reviews_from_csv(): void
    {
        $csv = implode("\n", [
            'product_id,product_name,product_slug,sku,reviewer_name,variant_label,rating,review_title,review_body,verified_purchase,publish_now',
            // Unfilled template row should be skipped cleanly
            "{$this->product->id},\"{$this->product->name}\",{$this->product->slug},,,,,,YES,YES",
            // Valid offline/call review matched by product_id
            "{$this->product->id},\"{$this->product->name}\",{$this->product->slug},,Sunita Verma,Size M · Pink,5,Loved the cotton quality,\"Ordered over WhatsApp call and received on time. Very soft cotton.\",YES,YES",
            // Valid review matched by product_slug with verified=NO
            ",\"{$this->product->name}\",{$this->product->slug},,Kavya R.,Size L,4,Nice festive look,\"Really comfortable fitting for full day festive wear.\",NO,YES",
            // Invalid row (body too short) should report row error without blocking valid rows
            "{$this->product->id},\"{$this->product->name}\",{$this->product->slug},,Bad Row,,5,Too short,Short,YES,YES",
        ]);

        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('offline_reviews.csv', $csv);

        $res = $this->asAdmin()->post('/admin/reviews/import', [
            'file' => $file,
            'default_verified_purchase' => '1',
            'default_publish_immediately' => '1',
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');
        $res->assertSessionHas('import_errors');

        $this->assertDatabaseHas('reviews', [
            'product_id' => $this->product->id,
            'reviewer_name' => 'Sunita Verma',
            'variant_label' => 'Size M · Pink',
            'rating' => 5,
            'is_verified_purchase' => 1,
            'status' => ReviewStatus::APPROVED->value,
        ]);

        $this->assertDatabaseHas('reviews', [
            'product_id' => $this->product->id,
            'reviewer_name' => 'Kavya R.',
            'rating' => 4,
            'is_verified_purchase' => 0,
            'status' => ReviewStatus::APPROVED->value,
        ]);

        $this->assertDatabaseMissing('reviews', [
            'product_id' => $this->product->id,
            'reviewer_name' => 'Bad Row',
        ]);

        $publicRes = $this->get('/product/' . $this->product->slug);
        $publicRes->assertStatus(200);
        $publicRes->assertSee('Sunita Verma');
        $publicRes->assertSee('Kavya R.');
    }

    public function test_admin_can_generate_review_link_and_guest_can_submit_without_login_for_moderation(): void
    {
        // 1. Admin generates a review link for a selected product
        $inviteRes = $this->asAdmin()->postJson('/admin/reviews/invite', [
            'product_id' => $this->product->id,
            'customer_name' => 'Neha Gupta',
            'customer_phone' => '9876543210',
            'variant_label' => 'Size M · Rose Pink',
        ]);

        $inviteRes->assertStatus(200);
        $inviteRes->assertJsonPath('success', true);
        $token = $inviteRes->json('token');
        $this->assertNotEmpty($token);
        $this->assertStringContainsString('/review/' . $token, (string) $inviteRes->json('review_url'));
        $this->assertStringContainsString('https://wa.me/919876543210', (string) $inviteRes->json('whatsapp_url'));

        // 2. Clear admin session/cookies and verify guest can open the link with NO login restriction
        $this->defaultCookies = [];
        app('auth')->forgetGuards();
        $this->flushSession();

        $guestGet = $this->withCookies([])->get('/review/' . $token);
        $guestGet->assertStatus(200);
        $guestGet->assertSee($this->product->name);
        $guestGet->assertSee('Neha Gupta');
        $guestGet->assertSee('Submit My Review');

        // 3. Guest submits review with name, email, and feedback
        $guestPost = $this->post('/review/' . $token, [
            'reviewer_name' => 'Neha Gupta',
            'reviewer_email' => 'neha.gupta@example.com',
            'variant_label' => 'Size M · Rose Pink',
            'rating' => 5,
            'title' => 'Awesome handblock print',
            'body' => 'Received my kurta set on time and the fabric feels so breathable.',
        ]);

        $guestPost->assertRedirect();
        $guestPost->assertSessionHas('review_submitted', true);

        $review = Review::where('product_id', $this->product->id)
            ->where('reviewer_email', 'neha.gupta@example.com')
            ->firstOrFail();

        // Starts PENDING and NOT yet shown publicly until admin approves
        $this->assertEquals(ReviewStatus::PENDING, $review->status);
        $this->assertNull($review->published_at);

        $beforeApprove = $this->get('/product/' . $this->product->slug);
        $beforeApprove->assertDontSee('Awesome handblock print');

        // 4. Admin sees it in /admin/reviews and approves it
        $adminList = $this->asAdmin()->get('/admin/reviews');
        $adminList->assertStatus(200);
        $adminList->assertSee('Neha Gupta');
        $adminList->assertSee('neha.gupta@example.com');
        $adminList->assertSee('Via Review Link');

        $approveRes = $this->asAdmin()->post("/admin/reviews/{$review->id}/moderate", [
            'action' => 'APPROVE',
            'note' => 'Verified offline buyer via review invite link',
        ]);
        $approveRes->assertRedirect();

        $afterApprove = $this->get('/product/' . $this->product->slug);
        $afterApprove->assertStatus(200);
        $afterApprove->assertSee('Awesome handblock print');
        $afterApprove->assertSee('Neha Gupta');
    }

    public function test_product_detail_page_shows_only_five_reviews_and_links_to_reviews_page(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            Review::create([
                'product_id' => $this->product->id,
                'customer_id' => null,
                'reviewer_name' => "Customer {$i}",
                'reviewer_email' => "customer{$i}@example.com",
                'rating' => 5,
                'title' => "Headline Number {$i} Unique",
                'body' => "Detailed review feedback number {$i} for this ethnic outfit.",
                'status' => ReviewStatus::APPROVED,
                'is_verified_purchase' => true,
                'published_at' => now()->subHours(13 - $i),
                'moderated_at' => now()->subHours(13 - $i),
                'moderated_by_admin_user_id' => $this->admin->id,
            ]);
        }

        $response = $this->get('/product/' . $this->product->slug);
        $response->assertStatus(200);

        // Ensure outer wrapper uses max-w-7xl without being overridden by max-w-full
        $response->assertSee('max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-8 md:py-12 w-full overflow-x-clip', false);
        $response->assertDontSee('py-8 md:py-12 w-full max-w-full', false);

        // Top 5 newest reviews (#12 down to #8) appear on detail page
        for ($i = 8; $i <= 12; $i++) {
            $response->assertSee("Headline Number {$i} Unique");
        }

        // Older reviews (#1 down to #7) must NOT bloat the detail page
        for ($i = 1; $i <= 7; $i++) {
            $response->assertDontSee("Headline Number {$i} Unique");
        }

        $response->assertSee('View All 12 Reviews');
        $response->assertSee('/product/' . $this->product->slug . '/reviews');
    }

    public function test_dedicated_product_reviews_page_paginates_filters_and_preserves_json_api(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            Review::create([
                'product_id' => $this->product->id,
                'customer_id' => null,
                'reviewer_name' => "Reviewer {$i}",
                'reviewer_email' => "reviewer{$i}@example.com",
                'rating' => $i <= 2 ? 4 : 5,
                'title' => "Review Entry {$i} Marker",
                'body' => "Feedback text for review entry {$i} on dedicated reviews page.",
                'status' => ReviewStatus::APPROVED,
                'is_verified_purchase' => true,
                'published_at' => now()->subHours(13 - $i),
                'moderated_at' => now()->subHours(13 - $i),
                'moderated_by_admin_user_id' => $this->admin->id,
            ]);
        }

        // Page 1 shows 10 newest reviews (#12 down to #3)
        $page1 = $this->get('/product/' . $this->product->slug . '/reviews');
        $page1->assertStatus(200);
        for ($i = 3; $i <= 12; $i++) {
            $page1->assertSee("Review Entry {$i} Marker");
        }
        $page1->assertDontSee('Review Entry 2 Marker');
        $page1->assertDontSee('Review Entry 1 Marker');

        // Page 2 shows remaining 2 older reviews (#2 and #1)
        $page2 = $this->get('/product/' . $this->product->slug . '/reviews?page=2');
        $page2->assertStatus(200);
        $page2->assertSee('Review Entry 2 Marker');
        $page2->assertSee('Review Entry 1 Marker');
        $page2->assertDontSee('Review Entry 12 Marker');

        // Star rating filter (?rating=4) shows only the 4-star reviews (#1 and #2)
        $filtered = $this->get('/product/' . $this->product->slug . '/reviews?rating=4');
        $filtered->assertStatus(200);
        $filtered->assertSee('Review Entry 2 Marker');
        $filtered->assertSee('Review Entry 1 Marker');
        $filtered->assertDontSee('Review Entry 12 Marker');

        // JSON requests preserve API output format
        $jsonRes = $this->getJson('/product/' . $this->product->slug . '/reviews');
        $jsonRes->assertStatus(200)
            ->assertJsonPath('data.total_items', 12)
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.last_page', 2)
            ->assertJsonPath('data.per_page', 10)
            ->assertJsonCount(10, 'data.reviews');
    }

    public function test_admin_review_template_includes_review_date_and_csv_import_applies_custom_dates(): void
    {
        // 1. Download CSV template and verify review_date header exists
        $templateResp = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminToken)
            ->get(route('admin.reviews.template'));
        $templateResp->assertStatus(200);
        $csvText = $templateResp->streamedContent();
        $firstLine = strtok($csvText, "\r\n");
        $this->assertStringContainsString('review_date', (string) $firstLine);

        // 2. Import CSV with ISO date, Indian DD-MM-YYYY date, blank date, and future date error
        $csvRows = [
            ['product_id', 'product_name', 'product_slug', 'sku', 'reviewer_name', 'variant_label', 'rating', 'review_title', 'review_body', 'verified_purchase', 'publish_now', 'review_date'],
            [$this->product->id, $this->product->name, $this->product->slug, $this->variant->sku, 'Meera Patel', 'Maroon / M', '5', 'May Purchase', 'Loved the fabric quality and embroidery finish on this suit.', 'YES', 'YES', '2026-06-14'],
            [$this->product->id, $this->product->name, $this->product->slug, $this->variant->sku, 'Kiran Joshi', 'Maroon / L', '4', 'August Order', 'Comfortable cotton wear for festive occasions and daily use.', 'YES', 'YES', '15-08-2026'],
            [$this->product->id, $this->product->name, $this->product->slug, $this->variant->sku, 'Ritu Verma', 'Maroon / S', '5', 'Today Review', 'Very fast delivery and color looks exactly like photos.', 'YES', 'YES', ''],
            [$this->product->id, $this->product->name, $this->product->slug, $this->variant->sku, 'Future Buyer', 'Maroon / M', '5', 'Future Date', 'This row has a future date and should produce an error.', 'YES', 'YES', '2099-01-10'],
        ];

        $tmpCsv = tempnam(sys_get_temp_dir(), 'rev_csv_');
        $fh = fopen($tmpCsv, 'w');
        foreach ($csvRows as $row) {
            fputcsv($fh, $row);
        }
        fclose($fh);

        $uploadedFile = new \Illuminate\Http\UploadedFile($tmpCsv, 'reviews.csv', 'text/csv', null, true);

        $importResp = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminToken)
            ->post(route('admin.reviews.import'), [
                'file' => $uploadedFile,
                'default_verified_purchase' => '1',
                'default_publish_immediately' => '1',
            ]);

        @unlink($tmpCsv);

        $importResp->assertRedirect();
        $importResp->assertSessionHas('success');
        $importResp->assertSessionHas('import_errors');

        $meeraReview = Review::where('product_id', $this->product->id)->where('reviewer_name', 'Meera Patel')->first();
        $kiranReview = Review::where('product_id', $this->product->id)->where('reviewer_name', 'Kiran Joshi')->first();
        $rituReview = Review::where('product_id', $this->product->id)->where('reviewer_name', 'Ritu Verma')->first();
        $futureReview = Review::where('product_id', $this->product->id)->where('reviewer_name', 'Future Buyer')->first();

        $this->assertNotNull($meeraReview);
        $this->assertNotNull($kiranReview);
        $this->assertNotNull($rituReview);
        $this->assertNull($futureReview);

        $this->assertSame('2026-06-14', $meeraReview->published_at->format('Y-m-d'));
        $this->assertSame('2026-06-14', $meeraReview->created_at->format('Y-m-d'));
        $this->assertSame('2026-08-15', $kiranReview->published_at->format('Y-m-d'));
        $this->assertSame(now()->format('Y-m-d'), $rituReview->published_at->format('Y-m-d'));

        // Verify custom dates appear formatted on storefront reviews page
        $storefrontReviews = $this->get('/product/' . $this->product->slug . '/reviews');
        $storefrontReviews->assertStatus(200);
        $storefrontReviews->assertSee('14 Jun 2026');
        $storefrontReviews->assertSee('15 Aug 2026');
    }

    public function test_manual_review_creation_accepts_optional_review_date_and_randomizer_spreads_dates_from_may_2026(): void
    {
        // Single manual review creation with custom date
        $storeResp = $this->withUnencryptedCookie('dhansree_admin_session', $this->adminToken)
            ->post(route('admin.reviews.store'), [
                'product_id' => $this->product->id,
                'reviewer_name' => 'Sonal Sharma',
                'variant_label' => 'Maroon / M',
                'rating' => 5,
                'title' => 'Lovely ethnic suit',
                'body' => 'Received well packed and fabric feels breathable and soft.',
                'review_date' => '2026-07-04',
                'is_verified_purchase' => '1',
                'publish_immediately' => '1',
            ]);

        $storeResp->assertRedirect();
        $storeResp->assertSessionHas('success');

        $sonal = Review::where('product_id', $this->product->id)->where('reviewer_name', 'Sonal Sharma')->first();
        $this->assertNotNull($sonal);
        $this->assertSame('2026-07-04', $sonal->published_at->format('Y-m-d'));

        // Create multiple reviews all dated today (simulating bulk import same-date issue)
        $sameDayIds = [];
        for ($i = 1; $i <= 12; $i++) {
            $rev = Review::create([
                'product_id' => $this->product->id,
                'customer_id' => null,
                'reviewer_name' => "Bulk Reviewer {$i}",
                'rating' => 5,
                'title' => "Bulk Review {$i}",
                'body' => "Great quality ethnic wear review number {$i} purchased recently.",
                'status' => ReviewStatus::APPROVED,
                'is_verified_purchase' => true,
                'published_at' => now(),
                'moderated_at' => now(),
                'moderated_by_admin_user_id' => $this->admin->id,
            ]);
            $sameDayIds[] = $rev->id;
        }

        $this->artisan('reviews:randomize-dates', ['--from' => '2026-05-01'])
            ->assertExitCode(0);

        $randomized = Review::whereIn('id', $sameDayIds)->get();
        $uniqueDates = $randomized->map(fn ($r) => $r->published_at->format('Y-m-d'))->unique();
        $this->assertGreaterThan(1, $uniqueDates->count());

        $minBound = \Carbon\Carbon::create(2026, 5, 1, 0, 0, 0, config('app.timezone'));
        $maxBound = now();
        foreach ($randomized as $rev) {
            $this->assertTrue($rev->published_at->gte($minBound));
            $this->assertTrue($rev->published_at->lte($maxBound));
            $this->assertSame(
                $rev->created_at->format('Y-m-d H:i:s'),
                $rev->published_at->format('Y-m-d H:i:s')
            );
        }
    }
}

