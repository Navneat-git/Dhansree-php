<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Review\AdminReviewsService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RandomizeReviewDatesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reviews:randomize-dates
                            {--from=2026-05-01 : Earliest date (YYYY-MM-DD)}
                            {--to= : Latest date (defaults to current time)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Randomize created_at, published_at, and moderated_at timestamps across reviews between a start date and now';

    /**
     * Execute the console command.
     */
    public function handle(AdminReviewsService $reviewsService): int
    {
        $fromOpt = (string) ($this->option('from') ?: '2026-05-01');
        $toOpt = $this->option('to');

        $startDate = Carbon::parse($fromOpt, config('app.timezone'));
        $endDate = !empty($toOpt) ? Carbon::parse((string) $toOpt, config('app.timezone')) : null;

        $count = $reviewsService->randomizeReviewDates($startDate, $endDate);

        $this->info("Updated {$count} review(s) with randomized dates from {$startDate->format('Y-m-d')} to " . ($endDate ? $endDate->format('Y-m-d') : now()->format('Y-m-d')) . '.');

        return Command::SUCCESS;
    }
}
