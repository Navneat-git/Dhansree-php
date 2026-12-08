<?php

declare(strict_types=1);

namespace App\Services\Review;

use App\Enums\AuditActorType;
use App\Enums\ReviewStatus;
use App\Models\AdminUser;
use App\Models\Review;
use App\Support\Audit\AuditLogger;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class AdminReviewsService
{
    /**
     * List reviews for staff moderation.
     *
     * @return array{
     *     items: \Illuminate\Support\Collection<int, Review>,
     *     paginator: LengthAwarePaginator,
     *     stats: array{total: int, pending: int, approved: int, rejected: int, hidden: int}
     * }
     */
    public function list(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $query = Review::query()
            ->with([
                'product:id,name,slug',
                'customer:id,name',
                'order:id,order_number',
                'orderItem:id,variant_title',
                'reviewInvite:id,token',
                'moderatedByAdminUser:id,name',
            ]);

        if (!empty($filters['status'])) {
            $status = strtoupper(trim((string) $filters['status']));
            if (in_array($status, ReviewStatus::values(), true)) {
                $query->where('status', $status);
            }
        }

        if (!empty($filters['rating'])) {
            $query->where('rating', (int) $filters['rating']);
        }

        if (!empty($filters['product_id'])) {
            $query->where('product_id', (int) $filters['product_id']);
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim((string) $filters['search']) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', $search)
                    ->orWhere('body', 'like', $search)
                    ->orWhereHas('product', function ($pq) use ($search) {
                        $pq->where('name', 'like', $search);
                    })
                    ->orWhereHas('order', function ($oq) use ($search) {
                        $oq->where('order_number', 'like', $search);
                    })
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', $search);
                    })
                    ->orWhere('reviewer_name', 'like', $search)
                    ->orWhere('reviewer_email', 'like', $search);
            });
        }

        // Reviews pending decision first, then newest
        $query->orderByRaw("CASE WHEN status = 'PENDING' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at');

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        // Quick moderation stats
        $stats = [
            'total' => Review::count(),
            'pending' => Review::where('status', ReviewStatus::PENDING)->count(),
            'approved' => Review::where('status', ReviewStatus::APPROVED)->count(),
            'rejected' => Review::where('status', ReviewStatus::REJECTED)->count(),
            'hidden' => Review::where('status', ReviewStatus::HIDDEN)->count(),
        ];

        return [
            'items' => collect($paginator->items()),
            'paginator' => $paginator,
            'stats' => $stats,
        ];
    }

    /**
     * Fast count of reviews awaiting staff moderation.
     */
    public function pendingCount(): int
    {
        return Review::where('status', ReviewStatus::PENDING)->count();
    }

    /**
     * Create a customer review recorded by admin (e.g. from WhatsApp / Instagram / offline buyer feedback).
     */
    public function createManualReview(
        array $data,
        AdminUser $admin,
        ?Request $request = null
    ): Review {
        $publishNow = !empty($data['publish_immediately']);
        $reviewTimestamp = now();
        if (!empty($data['review_date'])) {
            $parsedDate = $data['review_date'] instanceof \Carbon\CarbonInterface
                ? \Carbon\Carbon::instance($data['review_date'])
                : $this->parseReviewDate((string) $data['review_date']);
            if ($parsedDate !== null) {
                $reviewTimestamp = $parsedDate;
            }
        }

        $status = $publishNow ? ReviewStatus::APPROVED : ReviewStatus::PENDING;
        $publishedAt = $publishNow ? $reviewTimestamp : null;
        $moderatedAt = $publishNow ? $reviewTimestamp : null;
        $moderatedBy = $publishNow ? $admin->id : null;

        $review = Review::create([
            'product_id' => (int) $data['product_id'],
            'customer_id' => null,
            'reviewer_name' => trim((string) $data['reviewer_name']),
            'order_id' => null,
            'order_item_id' => null,
            'variant_label' => !empty($data['variant_label']) ? trim((string) $data['variant_label']) : null,
            'rating' => (int) $data['rating'],
            'title' => !empty($data['title']) ? mb_substr(trim((string) $data['title']), 0, 80) : null,
            'body' => trim((string) $data['body']),
            'is_verified_purchase' => (bool) ($data['is_verified_purchase'] ?? false),
            'status' => $status,
            'published_at' => $publishedAt,
            'moderated_at' => $moderatedAt,
            'moderated_by_admin_user_id' => $moderatedBy,
            'moderation_note' => !empty($data['moderation_note']) ? mb_substr(trim((string) $data['moderation_note']), 0, 255) : 'Added via Admin Review Manager',
            'version' => 0,
            'created_at' => $reviewTimestamp,
            'updated_at' => $reviewTimestamp,
        ]);

        AuditLogger::log(
            action: 'REVIEW_CREATED_BY_ADMIN',
            actorType: AuditActorType::ADMIN,
            actorAdminUserId: $admin->id,
            entityType: 'review',
            entityId: $review->id,
            metadata: [
                'productId' => $review->product_id,
                'rating' => $review->rating,
                'status' => $status->value,
            ],
            request: $request
        );

        return $review;
    }

    /**
     * Moderate a review: APPROVE, REJECT, or HIDE.
     * Enforces the database CHECK constraint:
     * - status = 'APPROVED' <=> published_at IS NOT NULL
     * - moderated_at IS NOT NULL when status != 'PENDING'
     */
    public function moderate(
        int $id,
        string $action,
        ?string $note,
        AdminUser $admin,
        ?Request $request = null
    ): Review {
        /** @var Review|null $review */
        $review = Review::find($id);
        if (!$review) {
            throw new NotFoundHttpException('We could not find that review.');
        }

        $actionUpper = strtoupper(trim($action));
        $now = now();

        $auditAction = match ($actionUpper) {
            'APPROVE' => 'REVIEW_APPROVED',
            'REJECT' => 'REVIEW_REJECTED',
            'HIDE' => 'REVIEW_HIDDEN',
            default => throw new UnprocessableEntityHttpException("Invalid moderation action: {$action}"),
        };

        $newStatus = match ($actionUpper) {
            'APPROVE' => ReviewStatus::APPROVED,
            'REJECT' => ReviewStatus::REJECTED,
            'HIDE' => ReviewStatus::HIDDEN,
        };

        $publishedAt = ($newStatus === ReviewStatus::APPROVED) ? $now : null;

        $review->update([
            'status' => $newStatus,
            'published_at' => $publishedAt,
            'moderated_at' => $now,
            'moderated_by_admin_user_id' => $admin->id,
            'moderation_note' => $note ? mb_substr(trim($note), 0, 255) : null,
            'version' => $review->version + 1,
        ]);

        AuditLogger::log(
            action: $auditAction,
            actorType: AuditActorType::ADMIN,
            actorAdminUserId: $admin->id,
            entityType: 'review',
            entityId: $review->id,
            metadata: [
                'productId' => $review->product_id,
                'rating' => $review->rating,
                'status' => $newStatus->value,
                'note' => $note,
            ],
            request: $request
        );

        return $review->fresh(['product:id,name', 'customer:id,name', 'moderatedByAdminUser:id,name']);
    }

    /**
     * Bulk import customer reviews from a filled CSV template file.
     *
     * @return array{imported: int, skipped: int, errors: array<int, string>}
     */
    public function importFromCsv(
        string $filePath,
        AdminUser $admin,
        bool $defaultVerifiedPurchase = true,
        bool $defaultPublishNow = true,
        ?Request $request = null
    ): array {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new UnprocessableEntityHttpException('Unable to read the uploaded CSV file.');
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                throw new UnprocessableEntityHttpException('The uploaded CSV file is empty.');
            }

            $delimiter = $this->detectCsvDelimiter($firstLine);
            rewind($handle);

            $rawHeaders = fgetcsv($handle, 0, $delimiter);
            if ($rawHeaders === false || empty($rawHeaders)) {
                throw new UnprocessableEntityHttpException('Could not parse CSV header row.');
            }

            $headers = array_map(fn ($h) => $this->normalizeImportHeader((string) $h), $rawHeaders);

            if (!in_array('reviewer_name', $headers, true) || !in_array('rating', $headers, true) || !in_array('review_body', $headers, true)) {
                throw new UnprocessableEntityHttpException('Missing required CSV columns (reviewer_name, rating, review_body). Please use the downloadable template.');
            }

            // Preload product & SKU lookups cleanly
            $productsById = [];
            $productsBySlug = [];
            $productsByName = [];
            foreach (\App\Models\Product::get(['id', 'slug', 'name']) as $prod) {
                $productsById[(int) $prod->id] = (int) $prod->id;
                $productsBySlug[strtolower(trim((string) $prod->slug))] = (int) $prod->id;
                $productsByName[strtolower(trim((string) $prod->name))] = (int) $prod->id;
            }

            $productsBySku = [];
            foreach (\App\Models\ProductVariant::get(['product_id', 'sku']) as $var) {
                $skuKey = strtoupper(trim((string) $var->sku));
                if ($skuKey !== '' && !isset($productsBySku[$skuKey])) {
                    $productsBySku[$skuKey] = (int) $var->product_id;
                }
            }

            $imported = 0;
            $skipped = 0;
            $errors = [];
            $rowNumber = 1;

            while (($rawRow = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rowNumber++;

                // Ignore completely empty lines
                if (count($rawRow) === 1 && trim((string) $rawRow[0]) === '') {
                    continue;
                }

                $row = [];
                foreach ($headers as $idx => $key) {
                    if ($key === '') {
                        continue;
                    }
                    $row[$key] = isset($rawRow[$idx]) ? trim((string) $rawRow[$idx]) : '';
                }

                $reviewerName = $row['reviewer_name'] ?? '';
                $ratingRaw = $row['rating'] ?? '';
                $reviewTitle = $row['review_title'] ?? '';
                $reviewBody = $row['review_body'] ?? '';

                // Skip unfilled product template rows gracefully
                if ($reviewerName === '' && $ratingRaw === '' && $reviewBody === '' && $reviewTitle === '') {
                    $skipped++;
                    continue;
                }

                // Resolve product_id via product_id, product_slug, sku, or product_name
                $productId = null;
                if (!empty($row['product_id']) && ctype_digit((string) $row['product_id'])) {
                    $productId = $productsById[(int) $row['product_id']] ?? null;
                }
                if (!$productId && !empty($row['product_slug'])) {
                    $productId = $productsBySlug[strtolower($row['product_slug'])] ?? null;
                }
                if (!$productId && !empty($row['sku'])) {
                    $productId = $productsBySku[strtoupper($row['sku'])] ?? null;
                }
                if (!$productId && !empty($row['product_name'])) {
                    $productId = $productsByName[strtolower($row['product_name'])] ?? null;
                }

                if (!$productId) {
                    $errors[] = "Row {$rowNumber}: Product not found (check product_id, product_slug, or sku).";
                    continue;
                }

                $nameLen = mb_strlen($reviewerName);
                if ($nameLen < 2 || $nameLen > 100) {
                    $errors[] = "Row {$rowNumber}: Customer name must be 2–100 characters.";
                    continue;
                }

                if (!is_numeric($ratingRaw) || (int) $ratingRaw < 1 || (int) $ratingRaw > 5 || (string) (int) $ratingRaw !== (string) trim($ratingRaw)) {
                    $errors[] = "Row {$rowNumber}: Rating must be a whole number between 1 and 5.";
                    continue;
                }

                $bodyLen = mb_strlen($reviewBody);
                if ($bodyLen < 10 || $bodyLen > 2000) {
                    $errors[] = "Row {$rowNumber}: Review text must be between 10 and 2000 characters.";
                    continue;
                }

                $reviewDate = null;
                $rawReviewDate = trim((string) ($row['review_date'] ?? ''));
                if ($rawReviewDate !== '') {
                    try {
                        $reviewDate = $this->parseReviewDate($rawReviewDate, true);
                    } catch (\InvalidArgumentException $e) {
                        $errors[] = "Row {$rowNumber}: {$e->getMessage()}";
                        continue;
                    }
                }

                $isVerified = $this->parseCsvBool($row['verified_purchase'] ?? '', $defaultVerifiedPurchase);
                $publishNow = $this->parseCsvBool($row['publish_now'] ?? '', $defaultPublishNow);

                $this->createManualReview([
                    'product_id' => $productId,
                    'reviewer_name' => $reviewerName,
                    'variant_label' => !empty($row['variant_label']) ? mb_substr($row['variant_label'], 0, 120) : null,
                    'rating' => (int) $ratingRaw,
                    'title' => $reviewTitle !== '' ? $reviewTitle : null,
                    'body' => $reviewBody,
                    'review_date' => $reviewDate,
                    'moderation_note' => !empty($row['source_note']) ? $row['source_note'] : 'Imported via Admin CSV Template',
                    'is_verified_purchase' => $isVerified,
                    'publish_immediately' => $publishNow,
                ], $admin, $request);

                $imported++;
            }

            return [
                'imported' => $imported,
                'skipped' => $skipped,
                'errors' => $errors,
            ];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Spread review timestamps randomly between $startDate (default: 2026-05-01) and $endDate (default: now).
     * Updates created_at, updated_at, and preserves DB check constraints on published_at / moderated_at.
     */
    public function randomizeReviewDates(?CarbonInterface $startDate = null, ?CarbonInterface $endDate = null): int
    {
        $start = ($startDate ? Carbon::instance($startDate) : Carbon::create(2026, 5, 1, 9, 0, 0, config('app.timezone')))
            ->copy()
            ->startOfDay()
            ->setTime(9, 0, 0);

        $maxBound = now()->subMinutes(5);
        $end = $endDate ? Carbon::instance($endDate)->copy() : $maxBound->copy();
        if ($end->gt($maxBound)) {
            $end = $maxBound;
        }
        if ($end->lte($start)) {
            $end = $start->copy()->addHour();
        }

        $startTs = $start->getTimestamp();
        $endTs = $end->getTimestamp();
        $updated = 0;

        Review::query()->orderBy('id')->chunkById(200, function ($reviews) use ($startTs, $endTs, &$updated) {
            foreach ($reviews as $review) {
                // Pick a random day + realistic daytime/evening hour (09:00 - 22:59)
                $rawTs = random_int($startTs, $endTs);
                $candidate = Carbon::createFromTimestamp($rawTs, config('app.timezone'))
                    ->setTime(random_int(9, 22), random_int(0, 59), random_int(0, 59));

                if ($candidate->getTimestamp() < $startTs) {
                    $candidate->setTimestamp(random_int($startTs, $endTs));
                } elseif ($candidate->getTimestamp() > $endTs) {
                    $candidate = Carbon::createFromTimestamp(random_int($startTs, $endTs), config('app.timezone'));
                }

                $review->timestamps = false;
                $review->created_at = $candidate;
                $review->updated_at = $candidate;

                if ($review->status === ReviewStatus::APPROVED) {
                    $review->published_at = $candidate;
                }
                if ($review->moderated_at !== null || $review->status !== ReviewStatus::PENDING) {
                    $review->moderated_at = $candidate;
                }

                $review->save();
                $updated++;
            }
        });

        return $updated;
    }

    /**
     * Parse an optional review date string from Admin form or CSV upload.
     * Supports ISO (YYYY-MM-DD), Indian Excel formats (DD-MM-YYYY / DD/MM/YYYY), and natural dates.
     */
    public function parseReviewDate(string $value, bool $strict = false): ?Carbon
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $tz = config('app.timezone');
        $dateTimeFormats = [
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'd/m/Y H:i:s',
            'd/m/Y H:i',
        ];
        $matchedDateTime = null;
        foreach ($dateTimeFormats as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $trimmed, $tz);
                if ($dt !== false) {
                    $matchedDateTime = $dt;
                    break;
                }
            } catch (\Throwable) {
                // Continue trying other formats
            }
        }
        if ($matchedDateTime !== null) {
            if ($matchedDateTime->gt(now()->endOfDay())) {
                throw new \InvalidArgumentException("Invalid review_date '{$trimmed}': date cannot be in the future.");
            }
            return $matchedDateTime->gt(now()) ? now() : $matchedDateTime;
        }

        $dateOnlyFormats = [
            'Y-m-d',
            'd-m-Y',
            'd/m/Y',
            'Y/m/d',
            'd M Y',
            'd-M-Y',
            'd M, Y',
            'M d, Y',
        ];

        $parsedDate = null;
        foreach ($dateOnlyFormats as $fmt) {
            try {
                $dt = Carbon::createFromFormat('!' . $fmt, $trimmed, $tz);
                if ($dt !== false) {
                    $parsedDate = $dt;
                    break;
                }
            } catch (\Throwable) {
                // Continue trying other formats
            }
        }

        if ($parsedDate === null) {
            try {
                $parsedDate = Carbon::parse($trimmed, $tz);
            } catch (\Throwable) {
                if ($strict) {
                    throw new \InvalidArgumentException("Invalid review_date '{$trimmed}'. Use YYYY-MM-DD or DD-MM-YYYY.");
                }
                return null;
            }
        }

        if ($parsedDate->copy()->startOfDay()->gt(now()->endOfDay())) {
            throw new \InvalidArgumentException("Invalid review_date '{$trimmed}': date cannot be in the future.");
        }

        // Assign a realistic daytime/evening time when date-only was supplied
        $withTime = $parsedDate->copy()->setTime(random_int(9, 22), random_int(0, 59), random_int(0, 59));
        if ($withTime->gt(now())) {
            $withTime = now()->copy()->subMinutes(random_int(1, 30));
        }

        return $withTime;
    }

    protected function detectCsvDelimiter(string $line): string
    {
        $counts = [
            ',' => substr_count($line, ','),
            ';' => substr_count($line, ';'),
            "\t" => substr_count($line, "\t"),
        ];
        arsort($counts);
        $top = array_key_first($counts);
        return ($top !== null && $counts[$top] > 0) ? $top : ',';
    }

    protected function normalizeImportHeader(string $header): string
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $header);
        $clean = strtolower(trim((string) $clean));
        $clean = str_replace([' ', '-', '/'], '_', $clean);
        $clean = preg_replace('/_+/', '_', $clean);

        return match ($clean) {
            'id', 'prod_id' => 'product_id',
            'slug' => 'product_slug',
            'name', 'customer_name', 'customer', 'author_name' => 'reviewer_name',
            'variant', 'size_color', 'color_size', 'size' => 'variant_label',
            'stars', 'star_rating' => 'rating',
            'title', 'headline', 'heading' => 'review_title',
            'body', 'review', 'review_text', 'feedback', 'comment', 'comments' => 'review_body',
            'is_verified_purchase', 'verified', 'verified_buyer' => 'verified_purchase',
            'publish', 'publish_immediately', 'approved' => 'publish_now',
            'date', 'review_date', 'created_at', 'published_at', 'published_date', 'feedback_date', 'order_date' => 'review_date',
            'note', 'source', 'moderation_note' => 'source_note',
            default => (string) $clean,
        };
    }

    protected function parseCsvBool(string $value, bool $default): bool
    {
        $v = strtolower(trim($value));
        if ($v === '') {
            return $default;
        }
        if (in_array($v, ['1', 'yes', 'y', 'true', 'approved'], true)) {
            return true;
        }
        if (in_array($v, ['0', 'no', 'n', 'false', 'pending'], true)) {
            return false;
        }

        return $default;
    }

    /**
     * Create a shareable review link for a specific product (no customer login required).
     */
    public function createReviewInvite(
        array $data,
        AdminUser $admin,
        ?Request $request = null
    ): \App\Models\ReviewInvite {
        $product = \App\Models\Product::find((int) ($data['product_id'] ?? 0));
        if (!$product) {
            throw new NotFoundHttpException('Selected product was not found.');
        }

        do {
            $token = 'rv-' . strtolower(\Illuminate\Support\Str::random(8));
        } while (\App\Models\ReviewInvite::where('token', $token)->exists());

        $invite = \App\Models\ReviewInvite::create([
            'token' => $token,
            'product_id' => $product->id,
            'customer_name' => !empty($data['customer_name']) ? mb_substr(trim((string) $data['customer_name']), 0, 100) : null,
            'customer_email' => !empty($data['customer_email']) ? mb_substr(strtolower(trim((string) $data['customer_email'])), 0, 191) : null,
            'customer_phone' => !empty($data['customer_phone']) ? mb_substr(trim((string) $data['customer_phone']), 0, 30) : null,
            'variant_label' => !empty($data['variant_label']) ? mb_substr(trim((string) $data['variant_label']), 0, 120) : null,
            'created_by_admin_user_id' => $admin->id,
            'submission_count' => 0,
        ]);

        $invite->setRelation('product', $product);

        AuditLogger::log(
            action: 'REVIEW_INVITE_CREATED',
            actorType: AuditActorType::ADMIN,
            actorAdminUserId: $admin->id,
            entityType: 'review_invite',
            entityId: $invite->id,
            metadata: [
                'productId' => $product->id,
                'token' => $invite->token,
                'customerPhone' => $invite->customer_phone,
                'customerEmail' => $invite->customer_email,
            ],
            request: $request
        );

        return $invite;
    }

    /**
     * Build a ready-to-share message, direct URL, and WhatsApp wa.me deep link for an invite.
     *
     * @return array{review_url: string, whatsapp_url: string, message: string, product_name: string}
     */
    public function buildSharePayload(\App\Models\ReviewInvite $invite): array
    {
        $invite->loadMissing('product:id,name,slug');
        $productName = $invite->product?->name ?? 'your Dhansree Trends order';
        $reviewUrl = $invite->review_url;

        $greeting = $invite->customer_name
            ? "Namaste {$invite->customer_name} Ji,"
            : 'Namaste!';

        $variantLine = $invite->variant_label ? " ({$invite->variant_label})" : '';

        $message = "{$greeting}\n\n"
            . "Thank you for shopping with *Dhansree Trends*! We would love to hear your valuable feedback for:\n"
            . "*{$productName}{$variantLine}*\n\n"
            . "Please tap this link to share your review in 30 seconds (no login needed):\n"
            . "{$reviewUrl}\n\n"
            . "Warm regards,\n"
            . "Team Dhansree Trends";

        $digits = preg_replace('/\D+/', '', (string) ($invite->customer_phone ?? ''));
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }

        $encodedMsg = rawurlencode($message);
        $whatsappUrl = $digits !== ''
            ? "https://wa.me/{$digits}?text={$encodedMsg}"
            : "https://wa.me/?text={$encodedMsg}";

        return [
            'review_url' => $reviewUrl,
            'whatsapp_url' => $whatsappUrl,
            'message' => $message,
            'product_name' => $productName,
        ];
    }
}
