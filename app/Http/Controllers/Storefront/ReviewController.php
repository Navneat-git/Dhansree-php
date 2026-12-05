<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Customer;
use App\Models\Product;
use App\Services\Review\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(
        protected ReviewService $reviewService
    ) {}

    /**
     * Customer's written reviews in Account Portal.
     */
    public function index(Request $request): View|JsonResponse
    {
        /** @var Customer $customer */
        $customer = auth('customer')->user();
        $page = max(1, (int) $request->query('page', 1));
        $reviews = $this->reviewService->customerReviews($customer->id, $page);

        if ($request->wantsJson()) {
            return ApiResponse::success([
                'reviews' => $reviews->items(),
                'paginator' => [
                    'current_page' => $reviews->currentPage(),
                    'last_page' => $reviews->lastPage(),
                    'total' => $reviews->total(),
                ],
            ]);
        }

        return view('store.account.reviews', [
            'customer' => $customer,
            'reviews' => $reviews,
        ]);
    }

    /**
     * Submit a customer review for a delivered order item.
     */
    public function submit(Request $request): RedirectResponse|JsonResponse
    {
        /** @var Customer $customer */
        $customer = auth('customer')->user();

        $validated = $request->validate([
            'order_item_id' => 'required|integer',
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:80',
            'body' => 'required|string|min:10|max:2000',
        ]);

        $review = $this->reviewService->submit($customer, $validated, $request);

        if ($request->wantsJson()) {
            return ApiResponse::success(
                $review,
                201,
                ['message' => 'Thank you! Your review has been submitted and will appear on the store once approved.']
            );
        }

        return back()->with('success', 'Thank you! Your review has been submitted and will appear on the store once approved.');
    }

    /**
     * Update an existing review within 30 days.
     */
    public function update(Request $request, int $id): RedirectResponse|JsonResponse
    {
        /** @var Customer $customer */
        $customer = auth('customer')->user();

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:80',
            'body' => 'required|string|min:10|max:2000',
        ]);

        $review = $this->reviewService->edit($customer, $id, $validated, $request);

        if ($request->wantsJson()) {
            return ApiResponse::success(
                $review,
                200,
                ['message' => 'Your review has been updated and is awaiting moderation.']
            );
        }

        return back()->with('success', 'Your review has been updated and is awaiting moderation.');
    }

    /**
     * Public paginated reviews for a product (HTML page for shoppers, JSON for API/AJAX).
     */
    public function productReviews(Request $request, string $slug): JsonResponse|View
    {
        $product = Product::with(['category.parent', 'primaryImage', 'variants'])
            ->where('slug', $slug)
            ->firstOrFail();

        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(25, (int) $request->query('per_page', ReviewService::REVIEWS_PAGE_SIZE)));
        $rawRating = $request->query('rating');
        $ratingFilter = ($rawRating !== null && $rawRating !== '' && is_numeric($rawRating))
            ? (int) $rawRating
            : null;
        if ($ratingFilter !== null && ($ratingFilter < 1 || $ratingFilter > 5)) {
            $ratingFilter = null;
        }

        $data = $this->reviewService->publicForProduct($product->id, $page, $perPage, $ratingFilter);

        if ($request->expectsJson()) {
            return ApiResponse::success($data);
        }

        $catalogService = app(\App\Services\Storefront\CatalogBrowsingService::class);
        $customerReviewState = null;
        if (auth('customer')->check()) {
            /** @var Customer $loggedCustomer */
            $loggedCustomer = auth('customer')->user();
            $customerReviewState = $this->reviewService->customerProductReviewState($loggedCustomer, $product->id);
        }

        $store = \App\Models\StoreSettings::current();
        $totalReviews = $data['summary']['count'] ?? $data['total_items'];

        return view('store.product-reviews', [
            'product' => $product,
            'store' => $store,
            'reviewSummary' => $data['summary'],
            'reviews' => $data['reviews'],
            'totalFiltered' => $data['total_items'],
            'currentPage' => $data['current_page'],
            'lastPage' => $data['last_page'],
            'perPage' => $perPage,
            'ratingFilter' => $ratingFilter,
            'customerReviewState' => $customerReviewState,
            'quickLinksData' => $catalogService->resolveQuickLinksForProduct($product) ?? $catalogService->resolveGlobalQuickLinks(),
            'faqs' => $catalogService->resolveFaqsForProduct($product),
            'bottomSeoData' => $product->category ? $catalogService->resolveBottomContentForCategory($product->category) : null,
            'seoImage' => $product->primary_image_url,
            'seoTitle' => "Customer Reviews & Ratings ({$totalReviews}) — {$product->name} | Dhansree",
            'seoDescription' => "Read verified customer reviews and ratings for {$product->name} at Dhansree Trends. Real feedback on fabric quality, sizing, fit, and delivery.",
        ]);
    }

    /**
     * Show public guest review submission form for an admin-generated product review link.
     */
    public function showInvite(string $token): View
    {
        $invite = \App\Models\ReviewInvite::with([
            'product.category',
            'product.images',
            'product.variants' => fn ($q) => $q->whereNull('archived_at'),
        ])
            ->where('token', $token)
            ->firstOrFail();

        if ($invite->isExpired()) {
            abort(410, 'This review link has expired.');
        }

        $product = $invite->product;
        $variantLabels = $product?->variants
            ?->map(fn ($v) => $v->display_option_label ?: $v->sku)
            ->filter()
            ->unique()
            ->values()
            ->all() ?? [];

        return view('store.review-invite', [
            'invite' => $invite,
            'product' => $product,
            'variantLabels' => $variantLabels,
            'isSmartLivingHub' => false,
            'seoImage' => $product?->primary_image_url,
            'seoTitle' => $product ? "Write a Review for {$product->name} | Dhansree Trends" : 'Write a Product Review | Dhansree Trends',
            'seoDescription' => $product ? "Share your shopping experience and review for {$product->name} at Dhansree Trends." : 'Share your feedback for Dhansree Trends.',
        ]);
    }

    /**
     * Handle guest review submission via review invite link (saved as PENDING for admin approval).
     */
    public function submitInvite(Request $request, string $token): RedirectResponse
    {
        $invite = \App\Models\ReviewInvite::with('product')
            ->where('token', $token)
            ->firstOrFail();

        $validated = $request->validate([
            'reviewer_name' => 'required|string|min:2|max:100',
            'reviewer_email' => 'nullable|email|max:191',
            'variant_label' => 'nullable|string|max:120',
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:80',
            'body' => 'required|string|min:10|max:2000',
        ]);

        try {
            $this->reviewService->submitViaInvite($invite, $validated, $request);
        } catch (\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('review_submitted', true)
            ->with('success', 'Thank you! Your review has been received and will appear on the product page after a quick quality check.');
    }
}
