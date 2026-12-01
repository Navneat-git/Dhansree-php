<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Enums\CustomerStatus;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Customer\CustomerAuthService;
use App\Support\Auth\CustomerSessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;

class CustomerAuthController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService $authService
    ) {}

    /**
     * Display the customer passwordless OTP sign-in page.
     */
    public function showLogin(Request $request): View|RedirectResponse
    {
        if (Auth::guard('customer')->check()) {
            return redirect($this->safeNext($request->query('next')));
        }

        return view('store.auth.login', [
            'next' => $this->safeNext($request->query('next')),
        ]);
    }

    /**
     * Display the customer sign-up / registration page.
     */
    public function showRegister(Request $request): View|RedirectResponse
    {
        if (Auth::guard('customer')->check()) {
            return redirect($this->safeNext($request->query('next')));
        }

        return view('store.auth.register', [
            'next' => $this->safeNext($request->query('next')),
        ]);
    }

    /**
     * Handle Customer Registration / Sign-up request.
     */
    public function register(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'regex:/^[6-9]\d{9}$/'],
        ], [
            'phone.regex' => 'Please enter a valid 10-digit Indian mobile number.',
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $name = trim((string) $validated['name']);
        $rawPhone = !empty($validated['phone']) ? preg_replace('/\D/', '', (string) $validated['phone']) : null;
        $normalizedPhone = $rawPhone ? ('+91' . substr($rawPhone, -10)) : null;

        $next = $this->safeNext($request->input('next'));

        // Check if customer already exists (e.g. from previous guest checkout or signup)
        $existing = Customer::where('email', $email)->first();
        if (!$existing && $normalizedPhone) {
            $existing = Customer::where('phone', $normalizedPhone)->first();
        }

        if ($existing) {
            // Count past orders
            $orderCount = Order::where('customer_id', $existing->id)
                ->orWhere('customer_email', $existing->email)
                ->count();

            // Send OTP login code to their registered email
            $targetEmail = $existing->email;
            $result = $this->authService->requestCode($targetEmail, $request->ip());

            $notice = $orderCount > 0
                ? "Your account is already available from your previous order! We have sent a 6-digit sign-in code to {$targetEmail} so you can log in instantly."
                : "An account with {$targetEmail} is already registered. We have sent a 6-digit sign-in code to your email.";

            if ($request->expectsJson() || $request->is('api/*')) {
                return ApiResponse::success([
                    'already_exists' => true,
                    'message' => $notice,
                    'resendAfterSeconds' => $result['resendAfterSeconds'] ?? 60,
                ]);
            }

            return redirect()->route('storefront.account.verify', [
                'email' => $targetEmail,
                'next' => $next,
            ])->with('notice', $notice);
        }

        // New customer: create account and send verification code
        $customer = Customer::create([
            'name' => $name,
            'email' => $email,
            'phone' => $normalizedPhone,
            'status' => CustomerStatus::ACTIVE,
            'email_verified_at' => null,
        ]);

        // Reconcile past orders if any matched this email
        try {
            Order::where('customer_email', $email)
                ->whereNull('customer_id')
                ->update(['customer_id' => $customer->id]);
        } catch (\Throwable) {}

        $result = $this->authService->requestCode($email, $request->ip());

        $welcomeNotice = "Welcome to Dhansree! We have sent a 6-digit verification code to {$email} to verify and activate your account.";

        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::success([
                'already_exists' => false,
                'message' => $welcomeNotice,
                'resendAfterSeconds' => $result['resendAfterSeconds'] ?? 60,
            ]);
        }

        return redirect()->route('storefront.account.verify', [
            'email' => $email,
            'next' => $next,
        ])->with('notice', $welcomeNotice);
    }

    /**
     * Handle OTP generation request.
     */
    public function sendOtp(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'email' => 'required|email|max:254',
        ]);

        $email = strtolower(trim((string) $request->input('email')));
        $result = $this->authService->requestCode($email, $request->ip());

        $customer = Customer::where('email', $email)->first();
        $orderCount = Order::where('customer_email', $email)->count();

        if ($customer && $orderCount > 0) {
            $notice = "Welcome back! Your account from your previous order is ready. We have sent a 6-digit sign-in code to {$email}.";
        } else {
            $notice = $result['message'];
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::success(array_merge($result, ['message' => $notice]));
        }

        return redirect()->route('storefront.account.verify', [
            'email' => $email,
            'next' => $this->safeNext($request->input('next')),
        ])->with('notice', $notice);
    }

    /**
     * Display the OTP verification page.
     */
    public function showVerify(Request $request): View|RedirectResponse
    {
        if (Auth::guard('customer')->check()) {
            return redirect($this->safeNext($request->query('next')));
        }

        $email = (string) $request->query('email', '');
        if (!$email) {
            return redirect()->route('storefront.account.login');
        }

        return view('store.auth.verify-otp', [
            'email' => $email,
            'next' => $this->safeNext($request->query('next')),
        ]);
    }

    /**
     * Handle OTP code verification.
     */
    public function verifyOtp(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'email' => 'required|email|max:254',
            'code' => 'required|string|size:6',
        ]);

        $email = (string) $request->input('email');
        $code = (string) $request->input('code');

        $result = $this->authService->verifyCode(
            $email,
            $code,
            $request->ip(),
            $request->userAgent()
        );

        $nextUrl = $this->safeNext($request->input('next'));

        // Merge guest wishlist and guest orders into customer account
        try {
            app(\App\Services\Storefront\WishlistService::class)->mergeSessionToCustomer($result['customer']->id);
        } catch (\Throwable) {}

        try {
            Order::whereNull('customer_id')
                ->where('customer_email', strtolower(trim((string) $result['customer']->email)))
                ->update(['customer_id' => $result['customer']->id]);
        } catch (\Throwable) {}

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()
                ->json([
                    'success' => true,
                    'data' => [
                        'customer' => [
                            'id' => $result['customer']->id,
                            'name' => $result['customer']->name,
                            'email' => $result['customer']->email,
                            'phone' => $result['customer']->phone,
                        ],
                        'token' => $result['token'],
                    ],
                ])
                ->withCookie($result['cookie']);
        }

        return redirect($nextUrl)->withCookie($result['cookie']);
    }

    /**
     * Redirect customer to Social Auth Provider (Google / Facebook).
     */
    public function redirectToProvider(Request $request, string $provider): RedirectResponse
    {
        $provider = strtolower($provider);
        if (!in_array($provider, ['google', 'facebook'], true)) {
            abort(404);
        }

        $next = $this->safeNext($request->query('next'));
        $fallbackUrl = $this->errorRedirectTarget($next, $request);
        session([
            'social_auth_next' => $next,
            'social_auth_fallback' => $fallbackUrl,
        ]);

        $creds = $this->resolveSocialCredentials($provider);

        if (empty($creds['client_id']) || $creds['client_id'] === 'your-client-id' || empty($creds['client_secret'])) {
            $providerTitle = ucfirst($provider);
            return redirect($fallbackUrl)->with(
                'notice',
                "{$providerTitle} Sign-In is awaiting OAuth setup in Admin Settings. Please use your email below to sign in instantly with a 6-digit code!"
            );
        }

        try {
            $driver = $this->buildSocialiteDriver($provider, $creds);
            if ($provider === 'google' && method_exists($driver, 'with')) {
                $driver->with(['prompt' => 'select_account']);
            }
            if ($provider === 'facebook' && method_exists($driver, 'scopes')) {
                $driver->scopes(['email']);
            }

            return $driver->redirect();
        } catch (\Throwable $e) {
            Log::error("Socialite redirect to {$provider} failed: {$e->getMessage()}");
            return redirect($fallbackUrl)->with(
                'error',
                'Could not connect to ' . ucfirst($provider) . '. Please use email OTP sign-in.'
            );
        }
    }

    /**
     * Handle callback from Social Auth Provider.
     */
    public function handleProviderCallback(Request $request, string $provider): RedirectResponse
    {
        $provider = strtolower($provider);
        if (!in_array($provider, ['google', 'facebook'], true)) {
            abort(404);
        }

        $nextUrl = session()->pull('social_auth_next', '/checkout');
        $safeNext = $this->safeNext($nextUrl);
        $fallbackUrl = session()->pull('social_auth_fallback') ?: $this->errorRedirectTarget($safeNext, $request);

        if ($request->has('error') || $request->has('error_reason')) {
            $reason = trim((string) ($request->query('error_description') ?: $request->query('error_reason') ?: ''));
            $message = $reason !== ''
                ? ucfirst($provider) . ' sign-in was cancelled: ' . $reason
                : ucfirst($provider) . ' sign-in was cancelled. Please try again or sign in with your email.';

            return redirect($fallbackUrl)->with('error', $message);
        }

        $creds = $this->resolveSocialCredentials($provider);
        if (empty($creds['client_id']) || empty($creds['client_secret'])) {
            return redirect($fallbackUrl)->with(
                'error',
                ucfirst($provider) . ' Sign-In is not configured. Please sign in with your email code below.'
            );
        }

        try {
            $driver = $this->buildSocialiteDriver($provider, $creds);
            $socialUser = $driver->user();
            $email = strtolower(trim((string) $socialUser->getEmail()));
            $name = trim((string) $socialUser->getName()) ?: ($email ? substr(explode('@', $email)[0], 0, 100) : 'Customer');
            $avatar = (string) $socialUser->getAvatar();
            $providerId = (string) $socialUser->getId();

            if (!$email) {
                return redirect($fallbackUrl)->with(
                    'error',
                    'We could not retrieve an email address from your ' . ucfirst($provider) . ' account. Please enter your email below to sign in with a 6-digit code.'
                );
            }

            $customer = Customer::where('email', $email)->first();

            if ($customer) {
                if ($customer->status !== CustomerStatus::ACTIVE) {
                    return redirect($fallbackUrl)->with(
                        'error',
                        'Your account is currently disabled. Please contact support for assistance.'
                    );
                }

                $updates = [];
                if (!$customer->email_verified_at) {
                    $updates['email_verified_at'] = now();
                }
                if ($provider === 'google' && empty($customer->google_id)) {
                    $updates['google_id'] = $providerId;
                }
                if ($provider === 'facebook' && empty($customer->facebook_id)) {
                    $updates['facebook_id'] = $providerId;
                }
                if (empty($customer->avatar) && $avatar) {
                    $updates['avatar'] = $avatar;
                }
                if (!empty($updates)) {
                    $customer->update($updates);
                }
            } else {
                $customer = Customer::create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => null,
                    'google_id' => $provider === 'google' ? $providerId : null,
                    'facebook_id' => $provider === 'facebook' ? $providerId : null,
                    'avatar' => $avatar ?: null,
                    'email_verified_at' => now(),
                    'status' => CustomerStatus::ACTIVE,
                ]);
            }

            // Link any older guest orders
            try {
                Order::where('customer_email', $email)
                    ->whereNull('customer_id')
                    ->update(['customer_id' => $customer->id]);
            } catch (\Throwable) {}

            // Merge guest wishlist
            try {
                app(\App\Services\Storefront\WishlistService::class)->mergeSessionToCustomer($customer->id);
            } catch (\Throwable) {}

            $customer->update(['last_login_at' => now()]);

            // Create customer session
            $sessionResult = CustomerSessionManager::createSession(
                $customer,
                $request->ip(),
                $request->userAgent()
            );

            return redirect($safeNext)
                ->withCookie($sessionResult['cookie'])
                ->with('success', "Welcome, {$customer->name}!");
        } catch (\Laravel\Socialite\Two\InvalidStateException $e) {
            Log::warning("Socialite state mismatch for {$provider}: {$e->getMessage()}");
            return redirect($fallbackUrl)->with(
                'error',
                'Your ' . ucfirst($provider) . ' sign-in session expired. Please click Continue with ' . ucfirst($provider) . ' again.'
            );
        } catch (\Throwable $e) {
            Log::error("Socialite callback failed for {$provider}: {$e->getMessage()}");
            return redirect($fallbackUrl)->with(
                'error',
                'Could not complete ' . ucfirst($provider) . ' sign-in. Please use email OTP sign-in below.'
            );
        }
    }

    /**
     * Resolve OAuth client credentials from config/env with SocialSetting fallback.
     *
     * @return array{client_id: string, client_secret: string, redirect: string}
     */
    private function resolveSocialCredentials(string $provider): array
    {
        $clientId = trim((string) config("services.{$provider}.client_id", ''));
        $clientSecret = trim((string) config("services.{$provider}.client_secret", ''));

        if ($clientId === 'your-client-id') {
            $clientId = '';
        }

        if ($clientId === '' || $clientSecret === '') {
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('social_settings')) {
                    if ($provider === 'google') {
                        $clientId = $clientId ?: trim((string) \App\Models\SocialSetting::get('google_oauth_client_id', ''));
                        $clientSecret = $clientSecret ?: trim((string) \App\Models\SocialSetting::get('google_oauth_client_secret', ''));
                    } elseif ($provider === 'facebook') {
                        $clientId = $clientId ?: trim((string) \App\Models\SocialSetting::get('facebook_oauth_app_id', ''));
                        $clientSecret = $clientSecret ?: trim((string) \App\Models\SocialSetting::get('facebook_oauth_app_secret', ''));

                        // Fallback to existing Meta App credentials if dedicated Facebook Login App is not set
                        $clientId = $clientId ?: trim((string) \App\Models\SocialSetting::get('meta_app_id', ''));
                        $clientSecret = $clientSecret ?: trim((string) \App\Models\SocialSetting::get('meta_app_secret', ''));
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Failed to resolve {$provider} credentials from SocialSetting: {$e->getMessage()}");
            }
        }

        $configuredRedirect = trim((string) config("services.{$provider}.redirect", ''));
        $redirect = str_starts_with($configuredRedirect, 'http')
            ? $configuredRedirect
            : route('storefront.account.social.callback', ['provider' => $provider]);

        return [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect' => $redirect,
        ];
    }

    /**
     * Build a fresh Socialite provider instance with resolved runtime config.
     */
    private function buildSocialiteDriver(string $provider, array $creds): mixed
    {
        config([
            "services.{$provider}.client_id" => $creds['client_id'],
            "services.{$provider}.client_secret" => $creds['client_secret'],
            "services.{$provider}.redirect" => $creds['redirect'],
        ]);

        $root = Socialite::getFacadeRoot();
        if (is_object($root) && !($root instanceof \Mockery\MockInterface) && method_exists($root, 'forgetDrivers')) {
            $root->forgetDrivers();
        }

        $driver = Socialite::driver($provider);
        if (is_object($driver) && method_exists($driver, 'redirectUrl')) {
            $driver->redirectUrl($creds['redirect']);
        }

        return $driver;
    }

    /**
     * Determine a guest-accessible URL to display auth notices/errors (avoiding /account middleware redirect loss).
     */
    private function errorRedirectTarget(string $next, Request $request): string
    {
        if (str_starts_with($next, '/checkout')) {
            return '/checkout';
        }

        $referer = (string) $request->headers->get('referer', '');
        if ($referer !== '' && str_contains($referer, '/account/register')) {
            return route('storefront.account.register', ['next' => $next]);
        }

        return route('storefront.account.login', ['next' => $next]);
    }

    /**
     * Sign out customer.
     */
    public function logout(Request $request): RedirectResponse
    {
        /** @var Customer|null $customer */
        $customer = Auth::guard('customer')->user();
        $token = CustomerSessionManager::extractTokenFromRequest($request);

        if ($customer && $token) {
            $this->authService->signOut($token, $customer);
        }

        Auth::guard('customer')->logout();

        $forgetCookie = CustomerSessionManager::makeForgetCookie();

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['success' => true])->withCookie($forgetCookie);
        }

        return redirect('/')->withCookie($forgetCookie);
    }

    /**
     * Ensure return URL is safe within our application.
     */
    private function safeNext(?string $next): string
    {
        if (!$next) {
            return '/account';
        }

        // Allow /account* or /checkout* relative paths
        if ((str_starts_with($next, '/account') || str_starts_with($next, '/checkout')) && !str_starts_with($next, '//')) {
            return $next;
        }

        return '/account';
    }
}
