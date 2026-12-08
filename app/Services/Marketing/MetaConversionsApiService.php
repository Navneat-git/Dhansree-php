<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Models\Customer;
use App\Models\Order;
use App\Models\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MetaConversionsApiService
{
    public const GRAPH_API_VERSION = 'v21.0';

    public const ALLOWED_BROWSER_BRIDGE_EVENTS = [
        'PageView',
        'ViewContent',
        'Search',
        'AddToCart',
        'InitiateCheckout',
        'AddPaymentInfo',
        'AddToWishlist',
    ];

    public function isConfigured(?StoreSettings $store = null): bool
    {
        $store ??= StoreSettings::current();
        return $this->resolvePixelId($store) !== '' && $this->resolveAccessToken($store) !== null;
    }

    public function resolvePixelId(?StoreSettings $store = null): string
    {
        $store ??= StoreSettings::current();
        $id = trim((string) (($store->ads_meta_pixel_id ?? null) ?: config('services.meta.pixel_id', '1783488586189258')));
        return $id !== '' ? $id : '1783488586189258';
    }

    public function resolveAccessToken(?StoreSettings $store = null): ?string
    {
        $store ??= StoreSettings::current();
        $token = trim((string) (($store->meta_capi_access_token ?? null) ?: config('services.meta.capi_access_token', '')));
        return $token !== '' ? $token : null;
    }

    public function resolveTestEventCode(?StoreSettings $store = null): ?string
    {
        $store ??= StoreSettings::current();
        $code = trim((string) (($store->meta_test_event_code ?? null) ?: config('services.meta.test_event_code', '')));
        return $code !== '' ? $code : null;
    }

    public static function purchaseEventId(Order $order): string
    {
        return 'purchase_' . $order->order_number;
    }

    /**
     * Mirror a deduplicated browser Pixel event to Meta Conversions API.
     */
    public function sendBrowserBridgeEvent(
        string $eventName,
        string $eventId,
        ?string $eventSourceUrl,
        array $customData,
        ?Customer $customer,
        Request $request
    ): bool {
        if (!in_array($eventName, self::ALLOWED_BROWSER_BRIDGE_EVENTS, true) || trim($eventId) === '') {
            return false;
        }

        $store = StoreSettings::current();
        if (!$this->isConfigured($store)) {
            return false;
        }

        $userData = $this->buildUserData($request, $customer);
        $cleanCustomData = $this->sanitizeCustomData($eventName, $customData);

        $eventPayload = [
            'event_name' => $eventName,
            'event_time' => time(),
            'event_id' => trim($eventId),
            'action_source' => 'website',
            'event_source_url' => $eventSourceUrl ?: $request->fullUrl(),
            'user_data' => $userData,
        ];

        if (!empty($cleanCustomData)) {
            $eventPayload['custom_data'] = $cleanCustomData;
        }

        return $this->dispatchPayload($store, $eventPayload);
    }

    /**
     * Send server-side CAPI Purchase event once per confirmed COD or paid Online order.
     * Uses an atomic DB timestamp claim on `orders.meta_purchase_sent_at` so repeated
     * Razorpay callbacks, webhooks, or refreshes never duplicate a Purchase.
     */
    public function sendPurchaseForOrder(Order $order, ?Request $request = null): bool
    {
        if (!$order->isConfirmedForConversionTracking()) {
            return false;
        }

        $store = StoreSettings::current();
        if (!$this->isConfigured($store)) {
            return false;
        }

        $claimed = Order::where('id', $order->id)
            ->whereNull('meta_purchase_sent_at')
            ->update(['meta_purchase_sent_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        $order->loadMissing(['items', 'addresses', 'customer']);
        $address = $order->shippingAddress ?? $order->addresses->first();

        $isWebhook = $request !== null && $request->is('webhooks/*', 'api/webhooks/*');
        $browserRequest = ($request !== null && !$isWebhook) ? $request : null;

        $userData = $this->buildUserData(
            request: $browserRequest,
            customer: $order->customer,
            order: $order,
            address: $address
        );

        $contents = [];
        $contentIds = [];
        foreach ($order->items as $item) {
            $qty = max(1, (int) $item->quantity);
            $paidUnitPaise = (int) $item->line_total_paise > 0
                ? (int) round($item->line_total_paise / $qty)
                : (int) $item->unit_price_paise;
            $catalogId = $item->sku ?: ('DS-' . $item->product_id . ($item->variant_id ? '-' . $item->variant_id : ''));

            $contentIds[] = $catalogId;
            $contents[] = [
                'id' => $catalogId,
                'quantity' => $qty,
                'item_price' => round($paidUnitPaise / 100, 2),
            ];
        }

        $eventTime = $order->placed_at ? $order->placed_at->getTimestamp() : time();
        // Meta rejects events older than 7 days
        if ($eventTime < (time() - 604800)) {
            $eventTime = time();
        }

        $eventPayload = [
            'event_name' => 'Purchase',
            'event_time' => $eventTime,
            'event_id' => self::purchaseEventId($order),
            'action_source' => 'website',
            'event_source_url' => url('/order/' . $order->order_number . '/confirmed'),
            'user_data' => $userData,
            'custom_data' => [
                'currency' => strtoupper((string) ($order->currency ?: 'INR')),
                'value' => round($order->total_paise / 100, 2),
                'content_type' => 'product',
                'content_ids' => array_values(array_unique($contentIds)),
                'contents' => $contents,
                'num_items' => (int) $order->items->sum('quantity'),
                'order_id' => (string) $order->order_number,
            ],
        ];

        return $this->dispatchPayload($store, $eventPayload);
    }

    private function dispatchPayload(StoreSettings $store, array $eventPayload): bool
    {
        $pixelId = $this->resolvePixelId($store);
        $accessToken = $this->resolveAccessToken($store);
        $testEventCode = $this->resolveTestEventCode($store);

        if ($pixelId === '' || $accessToken === null) {
            return false;
        }

        $body = ['data' => [$eventPayload]];
        if ($testEventCode !== null) {
            $body['test_event_code'] = $testEventCode;
        }

        $url = sprintf('https://graph.facebook.com/%s/%s/events', self::GRAPH_API_VERSION, $pixelId);

        $sender = static function () use ($url, $accessToken, $body, $eventPayload): void {
            try {
                $response = Http::connectTimeout(2)
                    ->timeout(3)
                    ->asJson()
                    ->post($url . '?access_token=' . urlencode($accessToken), $body);

                if ($response->failed()) {
                    Log::warning('Meta CAPI request rejected', [
                        'event_name' => $eventPayload['event_name'] ?? null,
                        'event_id' => $eventPayload['event_id'] ?? null,
                        'status' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 500),
                    ]);
                }
            } catch (Throwable $e) {
                Log::warning('Meta CAPI HTTP failure: ' . $e->getMessage(), [
                    'event_name' => $eventPayload['event_name'] ?? null,
                    'event_id' => $eventPayload['event_id'] ?? null,
                ]);
            }
        };

        if (app()->runningUnitTests()) {
            $sender();
        } else {
            dispatch($sender)->afterResponse();
        }

        return true;
    }

    private function buildUserData(
        ?Request $request = null,
        ?Customer $customer = null,
        ?Order $order = null,
        mixed $address = null
    ): array {
        $userData = [];

        if ($request !== null) {
            if ($ip = $request->ip()) {
                $userData['client_ip_address'] = $ip;
            }
            if ($ua = $request->userAgent()) {
                $userData['client_user_agent'] = $ua;
            }
            $fbp = trim((string) ($request->cookie('_fbp') ?? ''));
            if ($fbp !== '') {
                $userData['fbp'] = $fbp;
            }
            $fbc = trim((string) ($request->cookie('_fbc') ?? ''));
            if ($fbc === '') {
                $fbclid = trim((string) $request->query('fbclid', ''));
                if ($fbclid !== '') {
                    $fbc = 'fb.1.' . (time() * 1000) . '.' . $fbclid;
                }
            }
            if ($fbc !== '') {
                $userData['fbc'] = $fbc;
            }
        }

        $email = $order?->customer_email ?: $customer?->email;
        if (!empty($email)) {
            $userData['em'] = [hash('sha256', strtolower(trim((string) $email)))];
        }

        $phone = $order?->customer_phone ?: ($address?->phone ?: $customer?->phone);
        if (!empty($phone)) {
            $normalizedPhone = $this->normalizePhone((string) $phone);
            if ($normalizedPhone !== '') {
                $userData['ph'] = [hash('sha256', $normalizedPhone)];
            }
        }

        $fullName = trim((string) ($address?->recipient_name ?: ($order?->customer_name ?: $customer?->name ?? '')));
        if ($fullName !== '') {
            $parts = preg_split('/\s+/', $fullName) ?: [];
            if (!empty($parts[0])) {
                $userData['fn'] = [hash('sha256', strtolower($parts[0]))];
            }
            if (count($parts) > 1) {
                $last = end($parts);
                if (!empty($last)) {
                    $userData['ln'] = [hash('sha256', strtolower($last))];
                }
            }
        }

        if (!empty($address?->city)) {
            $userData['ct'] = [hash('sha256', strtolower(preg_replace('/\s+/', '', (string) $address->city)))];
        }
        if (!empty($address?->state_name ?: $address?->state_code)) {
            $state = strtolower(preg_replace('/\s+/', '', (string) ($address->state_name ?: $address->state_code)));
            $userData['st'] = [hash('sha256', $state)];
        }
        if (!empty($address?->postal_code)) {
            $userData['zp'] = [hash('sha256', trim((string) $address->postal_code))];
        }
        $userData['country'] = [hash('sha256', 'in')];

        $extId = $order?->customer_id ?: $customer?->id;
        if (!empty($extId)) {
            $userData['external_id'] = [hash('sha256', (string) $extId)];
        }

        return $userData;
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        if (strlen($digits) === 10 && preg_match('/^[6-9]/', $digits)) {
            return '91' . $digits;
        }
        return ltrim($digits, '0');
    }

    private function sanitizeCustomData(string $eventName, array $customData): array
    {
        $clean = [];

        if (!empty($customData['currency'])) {
            $clean['currency'] = strtoupper(substr((string) $customData['currency'], 0, 3));
        } elseif ($eventName !== 'PageView') {
            $clean['currency'] = 'INR';
        }

        if (isset($customData['value']) && is_numeric($customData['value'])) {
            $clean['value'] = round((float) $customData['value'], 2);
        }

        if (!empty($customData['content_type']) && is_string($customData['content_type'])) {
            $clean['content_type'] = $customData['content_type'];
        }

        if (!empty($customData['content_name']) && is_string($customData['content_name'])) {
            $clean['content_name'] = mb_substr($customData['content_name'], 0, 200);
        }

        if (!empty($customData['content_ids']) && is_array($customData['content_ids'])) {
            $clean['content_ids'] = array_values(array_filter(array_map(
                fn ($id) => is_scalar($id) ? mb_substr((string) $id, 0, 100) : '',
                $customData['content_ids']
            )));
        }

        if (!empty($customData['contents']) && is_array($customData['contents'])) {
            $cleanContents = [];
            foreach ($customData['contents'] as $item) {
                if (!is_array($item) || empty($item['id'])) {
                    continue;
                }
                $entry = [
                    'id' => mb_substr((string) $item['id'], 0, 100),
                    'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                ];
                if (isset($item['item_price']) && is_numeric($item['item_price'])) {
                    $entry['item_price'] = round((float) $item['item_price'], 2);
                }
                $cleanContents[] = $entry;
            }
            if (!empty($cleanContents)) {
                $clean['contents'] = $cleanContents;
            }
        }

        if (isset($customData['num_items']) && is_numeric($customData['num_items'])) {
            $clean['num_items'] = max(0, (int) $customData['num_items']);
        }

        if (!empty($customData['search_string']) && is_string($customData['search_string'])) {
            $clean['search_string'] = mb_substr($customData['search_string'], 0, 200);
        }

        return $clean;
    }
}
