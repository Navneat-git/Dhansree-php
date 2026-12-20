<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminUserStatus;
use App\Enums\CustomerStatus;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Customer;
use App\Models\TrackedVisitor;
use App\Models\VisitorPageView;
use App\Models\VisitorSession;
use App\Support\Auth\AdminSessionManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerJourneyTrackingTest extends TestCase
{
    use DatabaseTransactions;

    private AdminUser $admin;
    private string $rawSessionToken;

    protected function setUp(): void
    {
        parent::setUp();

        $role = AdminRole::firstOrCreate(
            ['code' => 'SUPER_ADMIN'],
            ['name' => 'Super Administrator', 'grants_all_permissions' => true]
        );

        $this->admin = AdminUser::create([
            'email' => 'journey_admin_' . uniqid() . '@dhansree.test',
            'name' => 'Journey Admin',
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

    public function test_customer_journey_tracking_captures_platform_utm_and_page_steps(): void
    {
        $campaign = 'diwali_sale_' . uniqid();

        // 1. Visit landing page from Instagram with UTM tags
        $response1 = $this->withHeaders([
            'referer' => 'https://l.instagram.com/',
            'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 16_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1',
        ])->get('/?utm_source=instagram&utm_medium=reel&utm_campaign=' . $campaign);

        $response1->assertStatus(200);

        // Verify session created
        $session = VisitorSession::where('utm_campaign', $campaign)->first();
        $this->assertNotNull($session);
        $this->assertSame('Instagram', $session->platform);
        $this->assertSame('mobile', $session->device_type);
        $this->assertSame('iOS', $session->os);
        $this->assertSame(1, $session->page_views_count);
        $this->assertNotNull($session->customer_code);

        // Verify page view step 1
        $pv1 = VisitorPageView::where('session_id', $session->session_id)->where('step_number', 1)->first();
        $this->assertNotNull($pv1);
        $this->assertSame('/', $pv1->path);

        // 2. Customer explores Category / Store page in the same session
        $response2 = $this->withSession(['customer_journey_session_id' => $session->session_id])
            ->withCookie('dhansree_visitor_id', $session->visitor_uuid)
            ->get('/smart-living');

        $response2->assertStatus(200);

        $session->refresh();
        $this->assertSame(2, $session->page_views_count);

        // Verify page view step 2
        $pv2 = VisitorPageView::where('session_id', $session->session_id)->where('step_number', 2)->first();
        $this->assertNotNull($pv2);
        $this->assertSame('/smart-living', $pv2->path);
        $this->assertSame('Smart Living Hub', $pv2->page_title);
    }

    public function test_admin_can_view_customer_journeys_dashboard(): void
    {
        $response = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys'));

        $response->assertStatus(200);
        $response->assertSee('Customer Journeys & Traffic Explorer', false);
        $response->assertSee('Acquisition Channels');
    }

    public function test_unique_customer_assignment_and_repeat_visitor_recognition_by_ip_and_email(): void
    {
        $ip1 = '103.21.244.' . rand(1, 250);

        // 1. First visit from IP1 -> Brand New Customer
        $res1 = $this->withServerVariables(['REMOTE_ADDR' => $ip1])
            ->get('/');
        $res1->assertStatus(200);

        $session1 = VisitorSession::where('ip_address', $ip1)->first();
        $this->assertNotNull($session1);
        $this->assertFalse((bool) $session1->is_repeat_visitor);
        $this->assertEquals(1, $session1->visit_number);
        $customerCode1 = $session1->customer_code;
        $this->assertStringStartsWith('CUST-', $customerCode1);

        // 2. Second visit from same IP1 (simulating return visit after session expiry)
        VisitorSession::query()->update(['last_activity_at' => Carbon::now()->subHours(2)]);
        $this->flushSession();

        $res2 = $this->withServerVariables(['REMOTE_ADDR' => $ip1])
            ->get('/smart-living');
        $res2->assertStatus(200);

        $session2 = VisitorSession::where('ip_address', $ip1)->latest('started_at')->first();
        $this->assertNotNull($session2);
        $this->assertTrue((bool) $session2->is_repeat_visitor);
        $this->assertEquals($customerCode1, $session2->customer_code);
        $this->assertEquals(2, $session2->visit_number);

        // 3. Third visit from DIFFERENT IP, but with matching email in session
        $ip2 = '49.36.120.' . rand(1, 250);
        $customerEmail = 'user_' . uniqid() . '@example.com';

        // Attach email to first customer
        TrackedVisitor::where('customer_code', $customerCode1)->update(['email' => $customerEmail]);

        VisitorSession::query()->update(['last_activity_at' => Carbon::now()->subHours(2)]);
        $this->flushSession();

        $res3 = $this->withServerVariables(['REMOTE_ADDR' => $ip2])
            ->withSession(['customer_email' => $customerEmail])
            ->get('/');
        $res3->assertStatus(200);

        $session3 = VisitorSession::where('ip_address', $ip2)->first();
        $this->assertNotNull($session3);
        $this->assertTrue((bool) $session3->is_repeat_visitor);
        $this->assertEquals($customerCode1, $session3->customer_code);

        // 4. Fourth visit from brand new IP and NO matching email -> New Customer
        $ip3 = '203.0.113.' . rand(1, 250);
        VisitorSession::query()->update(['last_activity_at' => Carbon::now()->subHours(2)]);
        $this->flushSession();

        $res4 = $this->withServerVariables(['REMOTE_ADDR' => $ip3])
            ->get('/');
        $res4->assertStatus(200);

        $session4 = VisitorSession::where('ip_address', $ip3)->first();
        $this->assertNotNull($session4);
        $this->assertFalse((bool) $session4->is_repeat_visitor);
        $this->assertNotEquals($customerCode1, $session4->customer_code);
    }

    public function test_google_cpc_and_meta_ads_detection(): void
    {
        // 1. Google CPC with gclid
        $this->get('/?gclid=CjwKCAjwTESTGOOGLE_12345');
        $googleCpcSession = VisitorSession::where('landing_page', 'like', '%gclid%')->first();
        $this->assertNotNull($googleCpcSession);
        $this->assertEquals('Google CPC', $googleCpcSession->platform);

        // Expire previous session
        VisitorSession::query()->update(['last_activity_at' => Carbon::now()->subHours(2)]);
        $this->flushSession();

        // 2. Meta Ads with utm_source=meta and utm_medium=cpc
        $this->get('/?utm_source=meta&utm_medium=cpc&utm_campaign=winter_promo');
        $metaSession = VisitorSession::where('utm_campaign', 'winter_promo')->first();
        $this->assertNotNull($metaSession);
        $this->assertEquals('Meta Ads', $metaSession->platform);

        // Expire previous session
        VisitorSession::query()->update(['last_activity_at' => Carbon::now()->subHours(2)]);
        $this->flushSession();

        // 3. Google Organic search
        $this->withHeaders(['referer' => 'https://www.google.co.in/'])
            ->get('/');
        $googleOrgSession = VisitorSession::where('referrer_domain', 'www.google.co.in')->latest('id')->first();
        $this->assertNotNull($googleOrgSession);
        $this->assertEquals('Google Organic', $googleOrgSession->platform);
    }

    public function test_india_country_city_summary_and_multi_city_journey_filtering(): void
    {
        $now = Carbon::now();

        $customerJaipur = Customer::create([
            'name' => 'Meera Rathore',
            'email' => 'meera.rathore.' . uniqid() . '@example.com',
            'phone' => '+919829011223',
            'status' => CustomerStatus::ACTIVE,
        ]);

        $createSession = function (array $attrs) use ($now): VisitorSession {
            return VisitorSession::create(array_merge([
                'session_id' => 'sess_' . Str::random(16),
                'visitor_uuid' => (string) Str::uuid(),
                'customer_code' => 'CUST-' . strtoupper(Str::random(6)),
                'is_repeat_visitor' => false,
                'visit_number' => 1,
                'platform' => 'Direct',
                'landing_page' => 'https://dhansree.com/',
                'landing_path' => '/',
                'ip_address' => '103.21.244.' . rand(1, 250),
                'country' => 'India',
                'country_code' => 'IN',
                'device_type' => 'mobile',
                'page_views_count' => 1,
                'started_at' => $now->copy()->subMinutes(10),
                'last_activity_at' => $now->copy()->subMinutes(5),
            ], $attrs));
        };

        // 2 visits from 1 customer in Jaipur (merged even with customer linkage)
        $createSession([
            'customer_code' => 'CUST-JPR01',
            'customer_id' => $customerJaipur->id,
            'customer_email' => $customerJaipur->email,
            'city' => 'Jaipur',
            'region' => 'Rajasthan',
            'platform' => 'Meta Ads',
            'landing_path' => '/product/jaipur-suit',
        ]);
        $createSession([
            'customer_code' => 'CUST-JPR01',
            'customer_id' => $customerJaipur->id,
            'is_repeat_visitor' => true,
            'visit_number' => 2,
            'city' => 'Jaipur',
            'region' => 'Rajasthan',
            'platform' => 'Meta Ads',
            'landing_path' => '/checkout',
        ]);

        // 1 customer in Mumbai
        $createSession([
            'customer_code' => 'CUST-BOM01',
            'customer_email' => 'mumbai.shopper@example.com',
            'city' => 'Mumbai',
            'region' => 'Maharashtra',
            'platform' => 'Google CPC',
            'landing_path' => '/catalogue/women-suit-set',
        ]);

        // 10 more distinct Indian cities (12 total Indian cities > old Top 10 cap)
        foreach (['New Delhi', 'Bengaluru', 'Pune', 'Hyderabad', 'Chennai', 'Udaipur', 'Indore', 'Ahmedabad', 'Patna', 'Kochi'] as $idx => $inCity) {
            $createSession([
                'customer_code' => 'CUST-IN-' . $idx,
                'city' => $inCity,
                'region' => match ($inCity) {
                    'New Delhi' => 'National Capital Territory of Delhi',
                    'Pune' => 'Maharashtra',
                    'Kochi' => 'Kerala',
                    'Udaipur' => 'Rajasthan',
                    default => 'India State',
                },
                'landing_path' => '/search?q=' . urlencode($inCity),
            ]);
        }

        // Duplicate region variant for New Delhi should consolidate into 1 row
        $createSession([
            'customer_code' => 'CUST-DEL-2',
            'city' => 'New Delhi',
            'region' => 'National Capital Territory of Delhi',
            'landing_path' => '/delhi-second',
        ]);

        // Foreign session that must NOT appear under India or Mumbai/Jaipur city filter
        $createSession([
            'customer_code' => 'CUST-US-1',
            'city' => 'Ashburn',
            'region' => 'Virginia',
            'country' => 'United States',
            'country_code' => 'US',
            'landing_path' => '/foreign-bot-path',
        ]);

        // 1. Selecting country=India shows ALL 12 Indian cities + customer counts, while filtering out US session
        $indiaRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys', ['period' => '7days', 'country' => 'India']));

        $indiaRes->assertStatus(200);
        $indiaRes->assertSee('State &amp; City Traffic Summary &mdash; India', false);
        $indiaRes->assertSee('name="states[]"', false);
        $indiaRes->assertSee('value="Rajasthan"', false);
        $indiaRes->assertSee('value="Maharashtra"', false);
        $indiaRes->assertSee('Jaipur');
        $indiaRes->assertSee('Mumbai');
        $indiaRes->assertSee('Kochi');
        $indiaRes->assertSee('Patna');
        $indiaRes->assertSee('United States'); // Country switcher stays visible
        $indiaRes->assertDontSee('/foreign-bot-path');

        // 2. Multi-city filter: Jaipur + Mumbai shows customer details & journeys ONLY from Jaipur and Mumbai
        $multiRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys', [
                'period' => '7days',
                'country' => 'India',
                'cities' => ['Jaipur', 'Mumbai'],
            ]));

        $multiRes->assertStatus(200);
        $multiRes->assertSee('Meera Rathore');
        $multiRes->assertSee('+919829011223');
        $multiRes->assertSee('mumbai.shopper@example.com');
        $multiRes->assertSee('CUST-JPR01');
        $multiRes->assertSee('CUST-BOM01');
        $multiRes->assertDontSee('/delhi-second');
        $multiRes->assertDontSee('/foreign-bot-path');
        $multiRes->assertDontSee('CUST-IN-9'); // Kochi session excluded from feed

        // All Indian cities stay visible in State/City summary checkboxes for easy toggling
        $multiRes->assertSee('name="cities[]"', false);
        $multiRes->assertSee('value="Kochi"', false);

        // 3. Multi-state + city combined filter: Maharashtra (state) + Kochi (city)
        $stateCityRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys', [
                'period' => '7days',
                'country' => 'India',
                'states' => ['Maharashtra'],
                'cities' => ['Kochi'],
            ]));

        $stateCityRes->assertStatus(200);
        $stateCityRes->assertSee('CUST-BOM01'); // Mumbai in Maharashtra
        $stateCityRes->assertSee('CUST-IN-2');  // Pune in Maharashtra
        $stateCityRes->assertSee('CUST-IN-9');  // Kochi city explicitly selected
        $stateCityRes->assertDontSee('CUST-JPR01'); // Jaipur excluded
        $stateCityRes->assertDontSee('/delhi-second');

        // 4. Backward-compatible single ?city=Jaipur filter still works
        $singleRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys', ['period' => '7days', 'city' => 'Jaipur']));

        $singleRes->assertStatus(200);
        $singleRes->assertSee('CUST-JPR01');
        $singleRes->assertDontSee('CUST-BOM01');
    }

    public function test_admin_can_export_cities_and_pin_codes_for_meta_ads_targeting(): void
    {
        $now = now();
        $createSession = function (string $sessionId, string $customerCode, array $attrs) use ($now): VisitorSession {
            return VisitorSession::create(array_merge([
                'session_id' => $sessionId . '_' . Str::random(6),
                'visitor_uuid' => (string) Str::uuid(),
                'customer_code' => $customerCode,
                'is_repeat_visitor' => false,
                'visit_number' => 1,
                'platform' => 'Direct',
                'landing_page' => 'https://dhansree.in/',
                'landing_path' => '/',
                'ip_address' => '103.21.244.' . rand(1, 250),
                'country' => 'India',
                'country_code' => 'IN',
                'device_type' => 'mobile',
                'page_views_count' => 1,
                'started_at' => $now->copy()->subMinutes(10),
                'last_activity_at' => $now->copy()->subMinutes(5),
            ], $attrs));
        };

        $createSession('sess_meta_jpr', 'CUST-META-1', [
            'city' => 'Jaipur',
            'postal_code' => '302039',
            'region' => 'Rajasthan',
            'started_at' => $now->copy()->subMinutes(5),
        ]);
        $createSession('sess_meta_del', 'CUST-META-2', [
            'city' => 'New Delhi',
            'postal_code' => '110001',
            'region' => 'National Capital Territory of Delhi',
            'started_at' => $now->copy()->subMinutes(4),
        ]);
        $createSession('sess_meta_bom', 'CUST-META-3', [
            'city' => 'Mumbai',
            'region' => 'Maharashtra',
            'started_at' => $now->copy()->subMinutes(3),
        ]);
        $createSession('sess_meta_dev', 'CUST-META-DEV', [
            'city' => 'Local / Dev',
            'region' => 'Local Network',
            'country' => 'India (Local)',
            'started_at' => $now->copy()->subMinutes(2),
        ]);

        // 1. Journeys dashboard exposes Meta Ads Export controls & city PIN codes
        $dashRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys', ['period' => '7days', 'country' => 'India']));
        $dashRes->assertStatus(200);
        $dashRes->assertSee('Meta Ads Cities / PINs Export');
        $dashRes->assertSee('302039');

        // 2. Meta Cities TXT export normalizes Delhi state and omits Local / Dev
        $citiesTxtRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys.export-locations', [
                'format' => 'meta_cities',
                'period' => '7days',
                'country' => 'India',
            ]));
        $citiesTxtRes->assertStatus(200);
        $citiesContent = (string) $citiesTxtRes->getContent();
        $this->assertStringContainsString('Jaipur, Rajasthan, India', $citiesContent);
        $this->assertStringContainsString('New Delhi, Delhi, India', $citiesContent);
        $this->assertStringContainsString('Mumbai, Maharashtra, India', $citiesContent);
        $this->assertStringNotContainsString('Local / Dev', $citiesContent);

        // 3. Meta PIN Codes TXT export includes observed IP PIN + Main City Hub PINs, scoped by selected states[]/cities[]
        $pinsTxtRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys.export-locations', [
                'format' => 'meta_pins',
                'period' => '7days',
                'country' => 'India',
                'cities' => ['Mumbai'],
            ]));
        $pinsTxtRes->assertStatus(200);
        $pinsContent = (string) $pinsTxtRes->getContent();
        $this->assertStringContainsString('400001, India', $pinsContent);
        $this->assertStringContainsString('400050, India', $pinsContent);
        $this->assertStringNotContainsString('302039, India', $pinsContent);

        // 4. CSV download contains structured Cities + PIN Codes columns
        $csvRes = $this->withUnencryptedCookie('dhansree_admin_session', $this->rawSessionToken)
            ->get(route('admin.analytics.journeys.export-locations', [
                'format' => 'csv',
                'period' => '7days',
                'country' => 'India',
            ]));
        $csvRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $csvContent = (string) $csvRes->getContent();
        $this->assertStringContainsString('Primary PIN Code', $csvContent);
        $this->assertStringContainsString('Meta Bulk Cities Format', $csvContent);
        $this->assertStringContainsString('302039', $csvContent);
        $this->assertStringContainsString('New Delhi, Delhi, India', $csvContent);

        // 5. Middleware captures zip into visitor_sessions.postal_code and tracked_visitors.postal_code
        \Illuminate\Support\Facades\Http::fake([
            'http://ip-api.com/json/*' => \Illuminate\Support\Facades\Http::response([
                'status' => 'success',
                'country' => 'India',
                'countryCode' => 'IN',
                'regionName' => 'Maharashtra',
                'city' => 'Pune',
                'zip' => '411001',
            ], 200),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '49.36.99.123'])
            ->get('/')
            ->assertStatus(200);

        $this->assertDatabaseHas('visitor_sessions', [
            'ip_address' => '49.36.99.123',
            'city' => 'Pune',
            'postal_code' => '411001',
        ]);
        $this->assertDatabaseHas('tracked_visitors', [
            'ip_address' => '49.36.99.123',
            'city' => 'Pune',
            'postal_code' => '411001',
        ]);
    }
}
