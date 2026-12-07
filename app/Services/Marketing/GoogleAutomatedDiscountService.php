<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class GoogleAutomatedDiscountService
{
    public const SESSION_KEY = 'dhansree_google_auto_discounts';
    public const CART_LOCK_SECONDS = 48 * 3600; // 48 hours per Google Automated Discounts policy
    public const LANDING_MIN_SECONDS = 1800;    // At least 30 minutes on product landing page

    /**
     * Parse, verify ES256 signature, and validate claims of a Google Automated Discounts ?pv2= JWT.
     *
     * @return array{
     *     offer_id: string,
     *     merchant_id: string,
     *     currency: string,
     *     price_rupees: float,
     *     price_paise: int,
     *     prior_price_rupees: ?float,
     *     prior_price_paise: ?int,
     *     exp: int
     * }|null
     */
    public function verifyToken(string $jwt, ?StoreSettings $store = null): ?array
    {
        $jwt = trim($jwt);
        if ($jwt === '') {
            return null;
        }

        $store ??= StoreSettings::current();
        if (!($store->google_automated_discounts_enabled ?? true)) {
            return null;
        }

        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $headerJson = $this->base64UrlDecode($headerB64);
        $payloadJson = $this->base64UrlDecode($payloadB64);
        $rawSig = $this->base64UrlDecode($sigB64);

        if ($headerJson === null || $payloadJson === null || $rawSig === null) {
            return null;
        }

        $header = json_decode($headerJson, true);
        $claims = json_decode($payloadJson, true);
        if (!is_array($header) || !is_array($claims)) {
            return null;
        }

        if (strtoupper((string) ($header['alg'] ?? '')) !== 'ES256') {
            return null;
        }

        $publicKeyPem = $this->normalizePemPublicKey(
            (string) ($store->google_automated_discounts_public_key ?: config('services.google.automated_discounts_public_key', ''))
        );
        if ($publicKeyPem === null) {
            return null;
        }

        $keyResource = @openssl_pkey_get_public($publicKeyPem);
        if (!$keyResource) {
            return null;
        }

        $derSignature = $this->ecdsaRawToDer($rawSig);
        if ($derSignature === null) {
            return null;
        }

        $signingInput = $headerB64 . '.' . $payloadB64;
        $verified = @openssl_verify($signingInput, $derSignature, $keyResource, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            return null;
        }

        $exp = isset($claims['exp']) && is_numeric($claims['exp']) ? (int) $claims['exp'] : 0;
        if ($exp <= time()) {
            return null;
        }

        $merchantId = trim((string) ($claims['m'] ?? ''));
        $configuredMerchantId = trim((string) ($store->google_merchant_id ?? ''));
        if ($configuredMerchantId !== '' && $merchantId !== $configuredMerchantId) {
            return null;
        }

        $currency = strtoupper(trim((string) ($claims['c'] ?? '')));
        if ($currency !== 'INR') {
            return null;
        }

        $offerId = trim((string) ($claims['o'] ?? ''));
        if ($offerId === '') {
            return null;
        }

        $priceRupees = isset($claims['p']) && is_numeric($claims['p']) ? round((float) $claims['p'], 2) : 0.0;
        if ($priceRupees <= 0) {
            return null;
        }

        $priorPriceRupees = isset($claims['pp']) && is_numeric($claims['pp']) && (float) $claims['pp'] > 0
            ? round((float) $claims['pp'], 2)
            : null;

        return [
            'offer_id' => $offerId,
            'merchant_id' => $merchantId,
            'currency' => $currency,
            'price_rupees' => $priceRupees,
            'price_paise' => (int) round($priceRupees * 100),
            'prior_price_rupees' => $priorPriceRupees,
            'prior_price_paise' => $priorPriceRupees !== null ? (int) round($priorPriceRupees * 100) : null,
            'exp' => $exp,
        ];
    }

    /**
     * Inspect incoming product page request for ?pv2= token, verify it against this product's variants,
     * and persist the 48-hour price lock in session.
     */
    public function captureFromRequest(Request $request, Product $product, ?StoreSettings $store = null): ?array
    {
        $pv2 = trim((string) $request->query('pv2', ''));
        if ($pv2 === '') {
            return null;
        }

        $store ??= StoreSettings::current();
        $claims = $this->verifyToken($pv2, $store);
        if (!$claims) {
            return null;
        }

        $variant = $this->matchVariantForOfferId($product, $claims['offer_id']);
        if (!$variant) {
            return null;
        }

        // Guard: Never sell below recorded variant cost if cost_paise is configured
        if ($variant->cost_paise !== null && $variant->cost_paise > 0 && $claims['price_paise'] < (int) $variant->cost_paise) {
            return null;
        }

        // Never increase price above the variant's catalog selling price
        if ((int) $variant->price_paise > 0 && $claims['price_paise'] >= (int) $variant->price_paise) {
            return null;
        }

        $now = time();
        $record = [
            'variant_id' => (int) $variant->id,
            'product_id' => (int) $product->id,
            'sku' => (string) $variant->sku,
            'offer_id' => $claims['offer_id'],
            'discounted_price_paise' => $claims['price_paise'],
            'discounted_price_rupees' => $claims['price_rupees'],
            'prior_price_paise' => $claims['prior_price_paise'] ?? (int) $variant->price_paise,
            'token_exp' => $claims['exp'],
            'landing_expires_at' => max($now + self::LANDING_MIN_SECONDS, $claims['exp']),
            'expires_at' => max($now + self::CART_LOCK_SECONDS, $claims['exp']),
            'captured_at' => $now,
        ];

        $map = $this->pruneExpired(Session::get(self::SESSION_KEY, []));
        $map[(int) $variant->id] = $record;
        Session::put(self::SESSION_KEY, $map);

        return $record;
    }

    /**
     * Retrieve active Google Automated Discount for a specific variant (used on PDP, Cart, and Checkout).
     */
    public function getActiveDiscountForVariant(int $variantId, bool $forCartOrCheckout = true): ?array
    {
        $raw = Session::get(self::SESSION_KEY, []);
        if (!is_array($raw) || empty($raw)) {
            return null;
        }

        $map = $this->pruneExpired($raw);
        if (count($map) !== count($raw)) {
            Session::put(self::SESSION_KEY, $map);
        }

        $entry = $map[$variantId] ?? null;
        if (!is_array($entry)) {
            return null;
        }

        $now = time();
        $deadline = $forCartOrCheckout
            ? (int) ($entry['expires_at'] ?? 0)
            : (int) ($entry['landing_expires_at'] ?? $entry['expires_at'] ?? 0);

        if ($deadline <= $now) {
            return null;
        }

        return $entry;
    }

    /**
     * Get all active Google Automated Discount overrides indexed by variant_id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveDiscountsForProduct(Product $product): array
    {
        $raw = Session::get(self::SESSION_KEY, []);
        if (!is_array($raw) || empty($raw)) {
            return [];
        }

        $map = $this->pruneExpired($raw);
        if (count($map) !== count($raw)) {
            Session::put(self::SESSION_KEY, $map);
        }

        $now = time();
        $result = [];
        foreach ($product->variants as $variant) {
            $entry = $map[(int) $variant->id] ?? null;
            if (is_array($entry) && ((int) ($entry['landing_expires_at'] ?? $entry['expires_at'] ?? 0)) > $now) {
                $result[(int) $variant->id] = $entry;
            }
        }

        return $result;
    }

    /**
     * Match offer ID (`o` claim) against product's active variants (`sku` or `DS-{productId}` fallback).
     */
    private function matchVariantForOfferId(Product $product, string $offerId): ?ProductVariant
    {
        $liveVariants = $product->variants->whereNull('archived_at');
        foreach ($liveVariants as $variant) {
            if (strcasecmp(trim((string) $variant->sku), $offerId) === 0) {
                return $variant;
            }
            if (strcasecmp('DS-' . $product->id . '-' . $variant->id, $offerId) === 0) {
                return $variant;
            }
        }

        if (strcasecmp('DS-' . $product->id, $offerId) === 0) {
            return $liveVariants->first();
        }

        return null;
    }

    private function pruneExpired(array $map): array
    {
        $now = time();
        $clean = [];
        foreach ($map as $variantId => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (((int) ($entry['expires_at'] ?? 0)) > $now) {
                $clean[(int) $variantId] = $entry;
            }
        }

        return $clean;
    }

    private function normalizePemPublicKey(string $rawKey): ?string
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            return null;
        }

        if (str_contains($trimmed, 'BEGIN PUBLIC KEY')) {
            return str_replace(["\r\n", "\r"], "\n", $trimmed);
        }

        $body = preg_replace('/\s+/', '', $trimmed);
        if (!$body) {
            return null;
        }

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PUBLIC KEY-----";
    }

    private function base64UrlDecode(string $input): ?string
    {
        $remainder = strlen($input) % 4;
        if ($remainder > 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($input, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * Convert RFC 7515 64-byte IEEE P1363 (R || S) ECDSA signature into ASN.1 DER for OpenSSL.
     */
    private function ecdsaRawToDer(string $rawSig): ?string
    {
        // Already ASN.1 DER sequence
        if (strlen($rawSig) > 64 && ord($rawSig[0]) === 0x30) {
            return $rawSig;
        }

        if (strlen($rawSig) !== 64) {
            return null;
        }

        $r = substr($rawSig, 0, 32);
        $s = substr($rawSig, 32, 32);

        $rDer = $this->encodeAsn1PositiveInteger($r);
        $sDer = $this->encodeAsn1PositiveInteger($s);
        $body = "\x02" . chr(strlen($rDer)) . $rDer . "\x02" . chr(strlen($sDer)) . $sDer;

        return "\x30" . $this->encodeAsn1Length(strlen($body)) . $body;
    }

    private function encodeAsn1PositiveInteger(string $bytes): string
    {
        $trimmed = ltrim($bytes, "\x00");
        if ($trimmed === '') {
            return "\x00";
        }
        if ((ord($trimmed[0]) & 0x80) !== 0) {
            return "\x00" . $trimmed;
        }

        return $trimmed;
    }

    private function encodeAsn1Length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        return "\x81" . chr($length);
    }
}
