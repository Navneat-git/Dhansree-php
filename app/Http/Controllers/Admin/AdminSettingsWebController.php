<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\StoreSettings;
use App\Support\Rbac\Permissions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class AdminSettingsWebController extends Controller
{
    /**
     * Store settings dashboard.
     */
    public function index(): View
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::SETTINGS_VIEW)) {
            abort(403, 'You do not have permission to view store settings.');
        }

        $this->ensureStoreSettingsColumns();

        $settings = StoreSettings::findOr(1, fn() => StoreSettings::first() ?? new StoreSettings(['id' => 1]));
        $coupons = \App\Models\Coupon::where('is_active', true)->orderBy('code')->get();

        $socialOAuth = $this->getSocialOAuthViewData();

        return view('admin.settings.index', [
            'settings' => $settings,
            'coupons' => $coupons,
            'socialOAuth' => $socialOAuth,
            'canEdit' => $admin->hasPermission(Permissions::SETTINGS_UPDATE),
        ]);
    }

    /**
     * Update store settings.
     */
    public function update(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::SETTINGS_UPDATE)) {
            abort(403, 'You do not have permission to update store settings.');
        }

        $this->ensureStoreSettingsColumns();

        $settings = StoreSettings::firstOrCreate(['id' => 1]);

        $section = $request->input('section', 'all');

        try {
            if ($section === 'general' || $section === 'all') {
                $settings->store_name = $request->input('store_name', $settings->store_name);
                $settings->support_email = $request->input('support_email', $settings->support_email);
                $settings->support_phone = $request->input('support_phone', $settings->support_phone);
                $settings->order_notification_email = $request->input('order_notification_email', $settings->order_notification_email);
                if ($request->has('featured_coupon_code') && Schema::hasColumn('store_settings', 'featured_coupon_code')) {
                    $settings->featured_coupon_code = strtoupper(trim((string) $request->input('featured_coupon_code')));
                }
                if (Schema::hasColumn('store_settings', 'jewellery_section_enabled')) {
                    $settings->jewellery_section_enabled = $request->boolean('jewellery_section_enabled');
                }
            }

            if ($section === 'announcement_bar' || $section === 'all') {
                $settings->announcement_bar_enabled = $request->boolean('announcement_bar_enabled');
                if ($request->has('announcement_bar_messages')) {
                    $settings->announcement_bar_messages = trim((string) $request->input('announcement_bar_messages'));
                }
                if ($request->has('featured_coupon_code') && Schema::hasColumn('store_settings', 'featured_coupon_code')) {
                    $settings->featured_coupon_code = strtoupper(trim((string) $request->input('featured_coupon_code')));
                }
            }

            if ($section === 'business' || $section === 'all') {
                $settings->legal_name = $request->input('legal_name', $settings->legal_name);
                $settings->gstin = $request->input('gstin', $settings->gstin);
                $settings->gst_registration_type = $request->input('gst_registration_type', $settings->gst_registration_type);
                $settings->address_line1 = $request->input('address_line1', $settings->address_line1);
                $settings->address_line2 = $request->input('address_line2', $settings->address_line2);
                $settings->city = $request->input('city', $settings->city);
                $settings->state_code = $request->input('state_code', $settings->state_code);
                $settings->postal_code = $request->input('postal_code', $settings->postal_code);
                if ($request->has('default_gst_rate_bps')) {
                    $settings->default_gst_rate_bps = (int) $request->input('default_gst_rate_bps');
                }
                $settings->prices_include_tax = $request->boolean('prices_include_tax');
            }

            if ($section === 'whatsapp' || $section === 'all') {
                $settings->whatsapp_enabled = $request->boolean('whatsapp_enabled');
                $settings->whatsapp_phone = $request->input('whatsapp_phone', $settings->whatsapp_phone);
                $settings->whatsapp_default_message = $request->input('whatsapp_default_message', $settings->whatsapp_default_message);
                $settings->whatsapp_button_label = $request->input('whatsapp_button_label', $settings->whatsapp_button_label);
            }

            if ($section === 'payments_shipping' || $section === 'shipping_payments' || $section === 'all') {
                $settings->razorpay_enabled = $request->boolean('razorpay_enabled');
                $settings->cod_enabled = $request->boolean('cod_enabled');
                if ($request->has('free_shipping_threshold_rupees')) {
                    $settings->free_shipping_threshold_paise = (int) round(((float) $request->input('free_shipping_threshold_rupees')) * 100);
                }
                if ($request->has('shipping_flat_rate_rupees')) {
                    $settings->shipping_flat_rate_paise = (int) round(((float) $request->input('shipping_flat_rate_rupees')) * 100);
                }
                if ($request->has('bedsheet_shipping_fee_rupees')) {
                    $settings->bedsheet_shipping_fee_paise = (int) round(((float) $request->input('bedsheet_shipping_fee_rupees')) * 100);
                    // Keep bedsheet category and products synced with the master setting
                    if (Schema::hasColumn('categories', 'shipping_fee_paise')) {
                        \App\Models\Category::whereIn('slug', ['jaipuri-bedsheets', 'bedsheets'])->update(['shipping_fee_paise' => $settings->bedsheet_shipping_fee_paise]);
                    }
                    if (Schema::hasColumn('products', 'shipping_fee_paise')) {
                        \App\Models\Product::whereHas('category', fn($q) => $q->whereIn('slug', ['jaipuri-bedsheets', 'bedsheets']))->orWhere('slug', 'like', '%bedsheet%')->update(['shipping_fee_paise' => $settings->bedsheet_shipping_fee_paise]);
                    }
                }
                if ($request->has('bedsheet_free_shipping_threshold_rupees')) {
                    $bThreshold = $request->input('bedsheet_free_shipping_threshold_rupees');
                    $settings->bedsheet_free_shipping_threshold_paise = ($bThreshold !== null && trim((string)$bThreshold) !== '' && (float)$bThreshold > 0)
                        ? (int) round(((float) $bThreshold) * 100)
                        : null;
                }
                if ($request->has('bedsheet_sizes')) {
                    $rawSizes = $request->input('bedsheet_sizes');
                    if (is_string($rawSizes)) {
                        $decoded = json_decode($rawSizes, true);
                        if (is_array($decoded)) {
                            $settings->bedsheet_sizes = $decoded;
                        }
                    } elseif (is_array($rawSizes)) {
                        $settings->bedsheet_sizes = $rawSizes;
                    }
                }
                $settings->shiprocket_enabled = $request->boolean('shiprocket_enabled');
                $settings->shiprocket_pickup_location = $request->input('shiprocket_pickup_location', $settings->shiprocket_pickup_location);
            }

            if ($section === 'social_seo' || $section === 'all') {
                $cleanUrl = function (?string $val): ?string {
                    $v = trim((string) $val);
                    return $v !== '' ? $v : null;
                };

                if ($request->has('instagram_url')) {
                    $settings->instagram_url = $cleanUrl($request->input('instagram_url'));
                }
                if ($request->has('facebook_url')) {
                    $settings->facebook_url = $cleanUrl($request->input('facebook_url'));
                }
                if ($request->has('youtube_url')) {
                    $settings->youtube_url = $cleanUrl($request->input('youtube_url'));
                }
                if ($request->has('pinterest_url')) {
                    $settings->pinterest_url = $cleanUrl($request->input('pinterest_url'));
                }
                if ($request->has('x_url')) {
                    $settings->x_url = $cleanUrl($request->input('x_url'));
                }
                $settings->seo_home_title = $request->has('seo_home_title') ? $request->input('seo_home_title') : $settings->seo_home_title;
                $settings->seo_home_description = $request->has('seo_home_description') ? $request->input('seo_home_description') : $settings->seo_home_description;

                if ($request->has('seo_google_verification') && Schema::hasColumn('store_settings', 'seo_google_verification')) {
                    $val = trim((string) $request->input('seo_google_verification'));
                    $settings->seo_google_verification = $val !== '' ? $val : null;
                }

                if ($request->has('analytics_google_measurement_id') && Schema::hasColumn('store_settings', 'analytics_google_measurement_id')) {
                    $val = strtoupper(trim((string) $request->input('analytics_google_measurement_id')));
                    $settings->analytics_google_measurement_id = $val !== '' ? $val : null;
                }

                if ($request->has('google_ads_id') && Schema::hasColumn('store_settings', 'google_ads_id')) {
                    $raw = trim((string) $request->input('google_ads_id'));
                    if ($raw !== '') {
                        if (preg_match('/(AW-\d+)/i', $raw, $m)) {
                            $settings->google_ads_id = strtoupper(trim($m[1]));
                        } else {
                            $settings->google_ads_id = strtoupper(trim(strip_tags($raw)));
                        }
                    } else {
                        $settings->google_ads_id = null;
                    }
                }

                if ($request->has('gtm_container_id') && Schema::hasColumn('store_settings', 'gtm_container_id')) {
                    $val = strtoupper(trim((string) $request->input('gtm_container_id')));
                    $settings->gtm_container_id = $val !== '' ? $val : null;
                }

                if ($request->has('ads_meta_pixel_id') && Schema::hasColumn('store_settings', 'ads_meta_pixel_id')) {
                    $raw = trim((string) $request->input('ads_meta_pixel_id'));
                    if ($raw !== '') {
                        if (preg_match('/fbq\s*\(\s*[\'"]init[\'"]\s*,\s*[\'"](\d+)[\'"]\s*\)/i', $raw, $m)) {
                            $settings->ads_meta_pixel_id = trim($m[1]);
                        } elseif (preg_match('/id=(\d+)/i', $raw, $m)) {
                            $settings->ads_meta_pixel_id = trim($m[1]);
                        } elseif (preg_match('/\b\d{14,18}\b/', $raw, $m)) {
                            $settings->ads_meta_pixel_id = trim($m[0]);
                        } else {
                            $settings->ads_meta_pixel_id = trim(strip_tags($raw));
                        }
                    } else {
                        $settings->ads_meta_pixel_id = null;
                    }
                }

                if ($request->has('facebook_domain_verification') && Schema::hasColumn('store_settings', 'facebook_domain_verification')) {
                    $raw = trim((string) $request->input('facebook_domain_verification'));
                    if ($raw !== '') {
                        if (preg_match('/content=[\'"]([^\'"]+)[\'"]/i', $raw, $matches)) {
                            $settings->facebook_domain_verification = trim($matches[1]);
                        } else {
                            $settings->facebook_domain_verification = trim(strip_tags($raw));
                        }
                    } else {
                        $settings->facebook_domain_verification = null;
                    }
                }

                if ($request->has('microsoft_clarity_id') && Schema::hasColumn('store_settings', 'microsoft_clarity_id')) {
                    $raw = trim((string) $request->input('microsoft_clarity_id'));
                    if ($raw !== '') {
                        if (preg_match('/clarity\.ms\/tag\/["\']?([a-zA-Z0-9_-]+)/i', $raw, $m)) {
                            $settings->microsoft_clarity_id = trim($m[1]);
                        } elseif (preg_match('/"clarity"\s*,\s*"script"\s*,\s*"([a-zA-Z0-9_-]+)"/i', $raw, $m)) {
                            $settings->microsoft_clarity_id = trim($m[1]);
                        } else {
                            $settings->microsoft_clarity_id = preg_replace('/[^a-zA-Z0-9_-]/', '', strip_tags($raw));
                        }
                    } else {
                        $settings->microsoft_clarity_id = null;
                    }
                }

                if ($request->has('meta_capi_access_token') && Schema::hasColumn('store_settings', 'meta_capi_access_token')) {
                    $capiToken = trim((string) $request->input('meta_capi_access_token'));
                    $settings->meta_capi_access_token = $capiToken !== '' ? $capiToken : null;
                }

                if ($request->has('meta_test_event_code') && Schema::hasColumn('store_settings', 'meta_test_event_code')) {
                    $testCode = strtoupper(trim((string) $request->input('meta_test_event_code')));
                    $settings->meta_test_event_code = $testCode !== '' ? $testCode : null;
                }

                if (Schema::hasColumn('store_settings', 'google_automated_discounts_enabled')) {
                    $settings->google_automated_discounts_enabled = $request->boolean('google_automated_discounts_enabled');
                }
                if ($request->has('google_merchant_id') && Schema::hasColumn('store_settings', 'google_merchant_id')) {
                    $mId = preg_replace('/[^0-9]/', '', (string) $request->input('google_merchant_id'));
                    $settings->google_merchant_id = $mId !== '' ? $mId : null;
                }
                if ($request->has('google_automated_discounts_public_key') && Schema::hasColumn('store_settings', 'google_automated_discounts_public_key')) {
                    $pk = trim((string) $request->input('google_automated_discounts_public_key'));
                    $settings->google_automated_discounts_public_key = $pk !== '' ? $pk : null;
                }
                if ($request->has('google_min_shipping_addon_rupees') && Schema::hasColumn('store_settings', 'google_min_shipping_addon_paise')) {
                    $shipAddon = max(0, (float) $request->input('google_min_shipping_addon_rupees', 80));
                    $settings->google_min_shipping_addon_paise = (int) round($shipAddon * 100);
                }
                if ($request->has('google_min_margin_multiplier') && Schema::hasColumn('store_settings', 'google_min_margin_multiplier')) {
                    $mult = max(1.0, min(5.0, (float) $request->input('google_min_margin_multiplier', 1.3)));
                    $settings->google_min_margin_multiplier = round($mult, 2);
                }
                if ($request->has('google_min_profit_rupees') && Schema::hasColumn('store_settings', 'google_min_profit_paise')) {
                    $profit = max(0, (float) $request->input('google_min_profit_rupees', 200));
                    $settings->google_min_profit_paise = (int) round($profit * 100);
                }
                if ($request->has('google_max_extra_discount_pct') && Schema::hasColumn('store_settings', 'google_max_extra_discount_pct')) {
                    $capRaw = trim((string) $request->input('google_max_extra_discount_pct', ''));
                    $settings->google_max_extra_discount_pct = $capRaw !== '' ? max(5.0, min(95.0, round((float) $capRaw, 2))) : null;
                }

                $this->saveSocialOAuthSettings($request);
            }

            $settings->save();

            // Map active tab for UI
            $tabName = match ($section) {
                'payments_shipping' => 'shipping_payments',
                default => $section,
            };

            return back()
                ->with('success', 'Store settings updated successfully.')
                ->with('active_tab', $tabName);
        } catch (Throwable $e) {
            Log::error('Failed to update store settings: ' . $e->getMessage(), ['exception' => $e]);

            return back()
                ->with('error', 'Failed to update store settings: ' . $e->getMessage())
                ->withInput()
                ->with('active_tab', $section);
        }
    }

    /**
     * Load OAuth provider status and identifiers for Admin Settings UI.
     */
    private function getSocialOAuthViewData(): array
    {
        $hasTable = Schema::hasTable('social_settings');

        $googleEnvId = trim((string) config('services.google.client_id', ''));
        $googleEnvSecret = trim((string) config('services.google.client_secret', ''));
        $googleDbId = $hasTable ? trim((string) \App\Models\SocialSetting::get('google_oauth_client_id', '')) : '';
        $googleDbSecret = $hasTable ? trim((string) \App\Models\SocialSetting::get('google_oauth_client_secret', '')) : '';

        $fbEnvId = trim((string) config('services.facebook.client_id', ''));
        $fbEnvSecret = trim((string) config('services.facebook.client_secret', ''));
        $fbDbId = $hasTable ? trim((string) \App\Models\SocialSetting::get('facebook_oauth_app_id', '')) : '';
        $fbDbSecret = $hasTable ? trim((string) \App\Models\SocialSetting::get('facebook_oauth_app_secret', '')) : '';
        $metaAppId = $hasTable ? trim((string) \App\Models\SocialSetting::get('meta_app_id', '')) : '';
        $metaAppSecret = $hasTable ? trim((string) \App\Models\SocialSetting::get('meta_app_secret', '')) : '';

        $googleReady = ($googleEnvId !== '' && $googleEnvId !== 'your-client-id' && $googleEnvSecret !== '')
            || ($googleDbId !== '' && $googleDbSecret !== '');
        $fbReady = ($fbEnvId !== '' && $fbEnvId !== 'your-client-id' && $fbEnvSecret !== '')
            || ($fbDbId !== '' && $fbDbSecret !== '')
            || ($metaAppId !== '' && $metaAppSecret !== '');

        return [
            'google_client_id' => $googleDbId ?: ($googleEnvId !== 'your-client-id' ? $googleEnvId : ''),
            'google_has_secret' => $googleDbSecret !== '' || $googleEnvSecret !== '',
            'google_ready' => $googleReady,
            'google_redirect_uri' => route('storefront.account.social.callback', ['provider' => 'google']),
            'facebook_app_id' => $fbDbId ?: ($fbEnvId !== 'your-client-id' ? $fbEnvId : ''),
            'facebook_has_secret' => $fbDbSecret !== '' || $fbEnvSecret !== '' || $metaAppSecret !== '',
            'facebook_meta_fallback_id' => $metaAppId,
            'facebook_ready' => $fbReady,
            'facebook_redirect_uri' => route('storefront.account.social.callback', ['provider' => 'facebook']),
        ];
    }

    /**
     * Persist Google & Facebook OAuth settings in social_settings table.
     */
    private function saveSocialOAuthSettings(Request $request): void
    {
        if (!Schema::hasTable('social_settings')) {
            return;
        }

        if ($request->has('google_oauth_client_id')) {
            \App\Models\SocialSetting::set('google_oauth_client_id', trim((string) $request->input('google_oauth_client_id')));
        }
        if ($request->filled('google_oauth_client_secret')) {
            \App\Models\SocialSetting::set('google_oauth_client_secret', trim((string) $request->input('google_oauth_client_secret')));
        }

        if ($request->has('facebook_oauth_app_id')) {
            \App\Models\SocialSetting::set('facebook_oauth_app_id', trim((string) $request->input('facebook_oauth_app_id')));
        }
        if ($request->filled('facebook_oauth_app_secret')) {
            \App\Models\SocialSetting::set('facebook_oauth_app_secret', trim((string) $request->input('facebook_oauth_app_secret')));
        }
    }

    /**
     * Ensure tracking, verification and SEO columns exist in store_settings table.
     */
    private function ensureStoreSettingsColumns(): void
    {
        try {
            $table = 'store_settings';
            $columns = [
                'seo_google_verification' => fn(Blueprint $t) => $t->string('seo_google_verification', 100)->nullable(),
                'analytics_google_measurement_id' => fn(Blueprint $t) => $t->string('analytics_google_measurement_id', 40)->nullable(),
                'google_ads_id' => fn(Blueprint $t) => $t->string('google_ads_id', 64)->nullable()->default('AW-18539949937'),
                'gtm_container_id' => fn(Blueprint $t) => $t->string('gtm_container_id', 64)->nullable(),
                'ads_meta_pixel_id' => fn(Blueprint $t) => $t->string('ads_meta_pixel_id', 64)->nullable(),
                'facebook_domain_verification' => fn(Blueprint $t) => $t->string('facebook_domain_verification', 100)->nullable()->default('jaur6cwxsewazavl4qh5goy7ylgewz'),
                'microsoft_clarity_id' => fn(Blueprint $t) => $t->string('microsoft_clarity_id', 64)->nullable(),
                'featured_coupon_code' => fn(Blueprint $t) => $t->string('featured_coupon_code', 64)->nullable()->default('FESTIVE10'),
                'announcement_bar_enabled' => fn(Blueprint $t) => $t->boolean('announcement_bar_enabled')->default(true),
                'jewellery_section_enabled' => fn(Blueprint $t) => $t->boolean('jewellery_section_enabled')->default(false),
                'announcement_bar_messages' => fn(Blueprint $t) => $t->text('announcement_bar_messages')->nullable(),
                'bedsheet_sizes' => fn(Blueprint $t) => $t->text('bedsheet_sizes')->nullable(),
                'google_automated_discounts_enabled' => fn(Blueprint $t) => $t->boolean('google_automated_discounts_enabled')->default(true),
                'google_merchant_id' => fn(Blueprint $t) => $t->string('google_merchant_id', 32)->nullable(),
                'google_automated_discounts_public_key' => fn(Blueprint $t) => $t->text('google_automated_discounts_public_key')->nullable(),
                'google_min_shipping_addon_paise' => fn(Blueprint $t) => $t->integer('google_min_shipping_addon_paise')->default(8000),
                'google_min_margin_multiplier' => fn(Blueprint $t) => $t->decimal('google_min_margin_multiplier', 5, 2)->default(1.30),
                'google_min_profit_paise' => fn(Blueprint $t) => $t->integer('google_min_profit_paise')->default(20000),
                'google_max_extra_discount_pct' => fn(Blueprint $t) => $t->decimal('google_max_extra_discount_pct', 5, 2)->nullable(),
            ];

            $missing = [];
            foreach ($columns as $column => $definition) {
                if (!Schema::hasColumn($table, $column)) {
                    $missing[$column] = $definition;
                }
            }

            if (!empty($missing)) {
                Schema::table($table, function (Blueprint $t) use ($missing) {
                    foreach ($missing as $col => $def) {
                        $def($t);
                    }
                });
            }
        } catch (Throwable $e) {
            Log::warning('Could not auto-add missing columns to store_settings: ' . $e->getMessage());
        }
    }
}
