<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Product;
use App\Services\Review\AdminReviewsService;
use App\Support\Rbac\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminReviewWebController extends Controller
{
    public function __construct(
        protected AdminReviewsService $reviewsService
    ) {}

    /**
     * Review moderation listing.
     */
    public function index(Request $request): View
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::REVIEW_VIEW)) {
            abort(403, 'You do not have permission to view reviews.');
        }

        $filters = [
            'status' => $request->query('status'),
            'rating' => $request->query('rating'),
            'search' => $request->query('search'),
        ];
        $page = max(1, (int) $request->query('page', 1));

        $data = $this->reviewsService->list($filters, $page, 25);

        $products = Product::where('status', ProductStatus::ACTIVE)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return view('admin.reviews.index', [
            'reviews' => $data['items'],
            'paginator' => $data['paginator'],
            'stats' => $data['stats'],
            'filters' => $filters,
            'products' => $products,
            'canModerate' => $admin->hasPermission(Permissions::REVIEW_MODERATE),
        ]);
    }

    /**
     * Create a genuine customer review (e.g. received via WhatsApp, Instagram, or offline order).
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::REVIEW_MODERATE)) {
            abort(403, 'You do not have permission to add reviews.');
        }

        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'reviewer_name' => 'required|string|min:2|max:100',
            'variant_label' => 'nullable|string|max:120',
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:80',
            'body' => 'required|string|min:10|max:2000',
            'review_date' => 'nullable|date|before_or_equal:today',
            'moderation_note' => 'nullable|string|max:255',
            'is_verified_purchase' => 'nullable|boolean',
            'publish_immediately' => 'nullable|boolean',
        ]);

        $review = $this->reviewsService->createManualReview([
            'product_id' => $validated['product_id'],
            'reviewer_name' => $validated['reviewer_name'],
            'variant_label' => $validated['variant_label'] ?? null,
            'rating' => $validated['rating'],
            'title' => $validated['title'] ?? null,
            'body' => $validated['body'],
            'review_date' => $validated['review_date'] ?? null,
            'moderation_note' => $validated['moderation_note'] ?? null,
            'is_verified_purchase' => $request->boolean('is_verified_purchase', true),
            'publish_immediately' => $request->boolean('publish_immediately', true),
        ], $admin, $request);

        $msg = $review->status->value === 'APPROVED'
            ? "Customer review #{$review->id} has been published on the storefront."
            : "Customer review #{$review->id} saved as pending.";

        return back()->with('success', $msg);
    }

    /**
     * Download pre-filled CSV template with all active products for offline/phone customer reviews.
     */
    public function downloadTemplate()
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::REVIEW_MODERATE)) {
            abort(403, 'You do not have permission to download the review template.');
        }

        $products = Product::where('status', ProductStatus::ACTIVE)
            ->with(['variants' => fn ($q) => $q->whereNull('archived_at')->orderBy('id')])
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $filename = 'dhansree-customer-reviews-template-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($products) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel opening
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'product_id',
                'product_name',
                'product_slug',
                'sku',
                'reviewer_name',
                'variant_label',
                'rating',
                'review_title',
                'review_body',
                'verified_purchase',
                'publish_now',
                'review_date',
            ]);

            foreach ($products as $product) {
                $firstSku = $product->variants->first()?->sku ?? '';
                fputcsv($out, [
                    $product->id,
                    $product->name,
                    $product->slug,
                    $firstSku,
                    '',
                    '',
                    '',
                    '',
                    '',
                    'YES',
                    'YES',
                    '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Upload and import filled CSV template of offline/call customer reviews.
     */
    public function import(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::REVIEW_MODERATE)) {
            abort(403, 'You do not have permission to upload customer reviews.');
        }

        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:5120',
            'default_verified_purchase' => 'nullable|boolean',
            'default_publish_immediately' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        try {
            $result = $this->reviewsService->importFromCsv(
                filePath: $file->getRealPath(),
                admin: $admin,
                defaultVerifiedPurchase: $request->boolean('default_verified_purchase', true),
                defaultPublishNow: $request->boolean('default_publish_immediately', true),
                request: $request
            );
        } catch (\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException $e) {
            return back()->with('error', $e->getMessage());
        }

        $redirect = back();

        if ($result['imported'] > 0) {
            $summary = "{$result['imported']} customer " . \Illuminate\Support\Str::plural('review', $result['imported']) . ' imported successfully.';
            if ($result['skipped'] > 0) {
                $summary .= " ({$result['skipped']} blank template " . \Illuminate\Support\Str::plural('row', $result['skipped']) . ' skipped.)';
            }
            $redirect = $redirect->with('success', $summary);
        } elseif (!empty($result['errors'])) {
            $redirect = $redirect->with('error', 'No reviews were imported. Please fix the row errors below and try again.');
        } else {
            $redirect = $redirect->with('error', 'No filled review rows were found in the uploaded CSV. Please fill in reviewer_name, rating, and review_body.');
        }

        if (!empty($result['errors'])) {
            $redirect = $redirect->with('import_errors', $result['errors']);
        }

        return $redirect;
    }

    /**
     * Generate a shareable product review invite link + WhatsApp share message.
     */
    public function createInvite(Request $request)
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::REVIEW_MODERATE)) {
            abort(403, 'You do not have permission to send review links.');
        }

        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'customer_name' => 'nullable|string|max:100',
            'customer_email' => 'nullable|email|max:191',
            'customer_phone' => 'nullable|string|max:30',
            'variant_label' => 'nullable|string|max:120',
        ]);

        $invite = $this->reviewsService->createReviewInvite($validated, $admin, $request);
        $share = $this->reviewsService->buildSharePayload($invite);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'invite_id' => $invite->id,
                'token' => $invite->token,
                'review_url' => $share['review_url'],
                'whatsapp_url' => $share['whatsapp_url'],
                'message' => $share['message'],
                'product_name' => $share['product_name'],
            ]);
        }

        return back()
            ->with('success', "Review link generated for {$share['product_name']}.")
            ->with('generated_invite', $share);
    }

    /**
     * Moderate a review (APPROVE, REJECT, or HIDE).
     */
    public function moderate(Request $request, int $id): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::REVIEW_MODERATE)) {
            abort(403, 'You do not have permission to moderate reviews.');
        }

        $validated = $request->validate([
            'action' => 'required|string|in:APPROVE,REJECT,HIDE',
            'note' => 'nullable|string|max:255',
        ]);

        $review = $this->reviewsService->moderate(
            id: $id,
            action: $validated['action'],
            note: $validated['note'] ?? null,
            admin: $admin,
            request: $request
        );

        $actionWord = match ($validated['action']) {
            'APPROVE' => 'approved and published',
            'REJECT' => 'rejected',
            'HIDE' => 'hidden from storefront',
        };

        return back()->with('success', "Review #{$id} has been {$actionWord}.");
    }
}
