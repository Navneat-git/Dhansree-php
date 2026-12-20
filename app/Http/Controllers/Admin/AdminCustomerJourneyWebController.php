<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VisitorSession;
use App\Services\Analytics\MetaAdsLocationExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminCustomerJourneyWebController extends Controller
{
    /**
     * Display the GA4-style customer journey analytics dashboard.
     */
    public function index(Request $request, MetaAdsLocationExportService $metaExportService): View
    {
        $ctx = $this->buildLocationContext($request);
        $baseQuery = $ctx['baseQuery'];
        $countryScopedQuery = $ctx['countryScopedQuery'];
        $hasCountryFilter = $ctx['hasCountryFilter'];
        $countryFilter = $ctx['countryFilter'];
        $selectedStates = $ctx['selectedStates'];
        $selectedCities = $ctx['selectedCities'];
        $stateExpr = $ctx['stateExpr'];

        // Countries breakdown stays unscoped by country/state/city so admin can always switch countries
        $countriesBreakdown = (clone $baseQuery)
            ->whereNotNull('country')
            ->where('country', '!=', '')
            ->select(
                'country',
                DB::raw('count(*) as count'),
                DB::raw("count(distinct coalesce(nullif(customer_code, ''), visitor_uuid)) as customers_count")
            )
            ->groupBy('country')
            ->orderByDesc('count')
            ->take(25)
            ->get();

        $countryTotalSessions = (clone $countryScopedQuery)->count();
        $countryUniqueCustomers = $this->countUniqueVisitors(clone $countryScopedQuery);

        $statesBreakdown = (clone $countryScopedQuery)
            ->select(
                DB::raw("{$stateExpr} as state"),
                DB::raw("count(distinct nullif(city, '')) as cities_count"),
                DB::raw('count(*) as count'),
                DB::raw("count(distinct coalesce(nullif(customer_code, ''), visitor_uuid)) as customers_count")
            )
            ->groupBy(DB::raw($stateExpr))
            ->orderByDesc('count')
            ->take($hasCountryFilter ? 100 : 30)
            ->get();

        $locationsBreakdown = (clone $countryScopedQuery)
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->select(
                'city',
                'country',
                DB::raw("{$stateExpr} as state"),
                DB::raw("{$stateExpr} as region"),
                DB::raw('count(*) as count'),
                DB::raw("count(distinct coalesce(nullif(customer_code, ''), visitor_uuid)) as customers_count")
            )
            ->groupBy('city', 'country', DB::raw($stateExpr))
            ->orderByDesc('count')
            ->take($hasCountryFilter ? 500 : 80)
            ->get();

        $citiesByState = $locationsBreakdown->groupBy('state');

        $enrichedCities = $metaExportService->buildCityExportRows(
            clone $countryScopedQuery,
            $countryTotalSessions,
            $hasCountryFilter ? 500 : 80
        );
        $cityPinsMap = [];
        foreach ($enrichedCities as $entry) {
            $cityPinsMap[$entry['city'] . '||' . $entry['state']] = $entry;
        }

        // Scope KPIs, Acquisition Channels, UTM Campaigns, and Journeys by Country + Multi-State/Multi-City selection
        $locationScopedQuery = $this->applyStateCityFilter(clone $countryScopedQuery, $selectedStates, $selectedCities, $stateExpr);

        // 1. KPI Aggregations
        $totalSessions = (clone $locationScopedQuery)->count();
        $uniqueCustomers = $this->countUniqueVisitors(clone $locationScopedQuery);

        $newVisitorsCount = (clone $locationScopedQuery)->where('is_repeat_visitor', false)->count();
        $repeatVisitorsCount = (clone $locationScopedQuery)->where('is_repeat_visitor', true)->count();
        $repeatRate = $totalSessions > 0 ? round(($repeatVisitorsCount / $totalSessions) * 100, 1) : 0;

        $totalPageViews = (clone $locationScopedQuery)->sum('page_views_count');
        $avgPagesPerSession = $totalSessions > 0 ? round($totalPageViews / $totalSessions, 1) : 0;

        // 2. Acquisition Platform Breakdown (GA4 channels)
        $platformBreakdown = (clone $locationScopedQuery)
            ->select('platform', DB::raw('count(*) as count'))
            ->groupBy('platform')
            ->orderByDesc('count')
            ->get();

        $topPlatform = $platformBreakdown->first();
        $topPlatformShare = ($totalSessions > 0 && $topPlatform)
            ? round(($topPlatform->count / $totalSessions) * 100, 1)
            : 0;

        // 3. Device Breakdown (Mobile vs Desktop vs Tablet)
        $deviceBreakdown = (clone $locationScopedQuery)
            ->select('device_type', DB::raw('count(*) as count'))
            ->groupBy('device_type')
            ->orderByDesc('count')
            ->get();

        // 5. UTM Campaigns breakdown (if any)
        $campaignsBreakdown = (clone $locationScopedQuery)
            ->whereNotNull('utm_campaign')
            ->select('utm_campaign', 'utm_source', DB::raw('count(*) as count'))
            ->groupBy('utm_campaign', 'utm_source')
            ->orderByDesc('count')
            ->take(5)
            ->get();

        // 6. Detailed Customer Journeys Feed (Paginated)
        $journeys = (clone $locationScopedQuery)
            ->with(['pageViews', 'trackedVisitor', 'customer:id,name,email,phone'])
            ->latest('started_at')
            ->paginate(25)
            ->withQueryString();

        // List of all platforms for filter dropdown
        $allPlatforms = VisitorSession::distinct()->pluck('platform')->filter()->values();

        return view('admin.analytics.customer-journeys', [
            'journeys' => $journeys,
            'totalSessions' => $totalSessions,
            'uniqueCustomers' => $uniqueCustomers,
            'newVisitorsCount' => $newVisitorsCount,
            'repeatVisitorsCount' => $repeatVisitorsCount,
            'repeatRate' => $repeatRate,
            'avgPagesPerSession' => $avgPagesPerSession,
            'topPlatform' => $topPlatform?->platform ?? 'Direct',
            'topPlatformShare' => $topPlatformShare,
            'platformBreakdown' => $platformBreakdown,
            'deviceBreakdown' => $deviceBreakdown,
            'statesBreakdown' => $statesBreakdown,
            'citiesByState' => $citiesByState,
            'locationsBreakdown' => $locationsBreakdown,
            'cityPinsMap' => $cityPinsMap,
            'enrichedCities' => $enrichedCities,
            'countriesBreakdown' => $countriesBreakdown,
            'countryTotalSessions' => $countryTotalSessions,
            'countryUniqueCustomers' => $countryUniqueCustomers,
            'campaignsBreakdown' => $campaignsBreakdown,
            'allPlatforms' => $allPlatforms,
            'period' => $ctx['period'],
            'selectedPlatform' => $ctx['platformFilter'],
            'selectedVisitorType' => $ctx['visitorTypeFilter'],
            'selectedCountry' => $hasCountryFilter ? $countryFilter : '',
            'selectedStates' => $selectedStates,
            'selectedCities' => $selectedCities,
            'selectedCity' => $selectedCities[0] ?? '',
            'search' => $ctx['search'],
        ]);
    }

    /**
     * Download Cities / PIN Codes lists formatted for Meta Ads Manager bulk location targeting.
     */
    public function exportLocations(Request $request, MetaAdsLocationExportService $metaExportService): Response
    {
        $ctx = $this->buildLocationContext($request);
        $countryScopedQuery = $ctx['countryScopedQuery'];
        $stateExpr = $ctx['stateExpr'];
        $countryTotalSessions = (clone $countryScopedQuery)->count();

        $exportQuery = $this->applyStateCityFilter(
            clone $countryScopedQuery,
            $ctx['selectedStates'],
            $ctx['selectedCities'],
            $stateExpr
        );

        $locationSearch = trim((string) $request->input('location_search', ''));
        if ($locationSearch !== '') {
            $exportQuery->where(function (Builder $q) use ($locationSearch, $stateExpr) {
                $q->where('city', 'like', "%{$locationSearch}%")
                    ->orWhere(DB::raw($stateExpr), 'like', "%{$locationSearch}%");
            });
        }

        $rows = $metaExportService->buildCityExportRows($exportQuery, $countryTotalSessions, 500);
        $format = strtolower(trim((string) $request->input('format', 'csv')));
        $countrySlug = $ctx['hasCountryFilter']
            ? strtolower(preg_replace('/[^a-z0-9]+/i', '-', $ctx['countryFilter']))
            : 'all-countries';
        $dateSuffix = now()->format('Y-m-d');

        if ($format === 'meta_cities') {
            $content = $metaExportService->toMetaCitiesText($rows);
            return response($content, 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"dhansree-meta-cities-{$countrySlug}-{$dateSuffix}.txt\"",
            ]);
        }

        if ($format === 'meta_pins') {
            $content = $metaExportService->toMetaPinsText($rows);
            return response($content, 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"dhansree-meta-pincodes-{$countrySlug}-{$dateSuffix}.txt\"",
            ]);
        }

        $csv = $metaExportService->toCsv($rows);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"dhansree-cities-pincodes-{$countrySlug}-{$dateSuffix}.csv\"",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLocationContext(Request $request): array
    {
        $period = (string) $request->input('period', '7days');
        $platformFilter = (string) $request->input('platform', 'all');
        $visitorTypeFilter = (string) $request->input('visitor_type', 'all');
        $countryFilter = trim((string) $request->input('country', ''));
        $search = trim((string) $request->input('search', ''));

        $selectedStates = $this->parseListFilter($request->input('states', []), $request->input('state', []));
        $selectedCities = $this->parseListFilter($request->input('cities', []), $request->input('city', []));

        $startDate = match ($period) {
            'today' => Carbon::today(),
            'yesterday' => Carbon::yesterday(),
            '30days' => Carbon::now()->subDays(30),
            'all' => Carbon::createFromTimestamp(0),
            default => Carbon::now()->subDays(7),
        };

        $endDate = match ($period) {
            'yesterday' => Carbon::yesterday()->endOfDay(),
            default => Carbon::now(),
        };

        $baseQuery = VisitorSession::whereBetween('started_at', [$startDate, $endDate]);

        if ($platformFilter !== 'all' && $platformFilter !== '') {
            $baseQuery->where('platform', $platformFilter);
        }

        if ($visitorTypeFilter === 'new') {
            $baseQuery->where('is_repeat_visitor', false);
        } elseif ($visitorTypeFilter === 'repeat') {
            $baseQuery->where('is_repeat_visitor', true);
        }

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('customer_code', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('region', 'like', "%{$search}%")
                    ->orWhere('country', 'like', "%{$search}%")
                    ->orWhere('utm_campaign', 'like', "%{$search}%")
                    ->orWhere('landing_path', 'like', "%{$search}%");
            });
        }

        $hasCountryFilter = $countryFilter !== '' && strtolower($countryFilter) !== 'all';
        $countryScopedQuery = clone $baseQuery;
        if ($hasCountryFilter) {
            $countryScopedQuery->where('country', $countryFilter);
        }

        return [
            'period' => $period,
            'platformFilter' => $platformFilter,
            'visitorTypeFilter' => $visitorTypeFilter,
            'countryFilter' => $countryFilter,
            'hasCountryFilter' => $hasCountryFilter,
            'search' => $search,
            'selectedStates' => $selectedStates,
            'selectedCities' => $selectedCities,
            'stateExpr' => "coalesce(nullif(region, ''), nullif(country, ''), 'Unknown State')",
            'baseQuery' => $baseQuery,
            'countryScopedQuery' => $countryScopedQuery,
        ];
    }

    /**
     * @param  array<int, string>  $selectedStates
     * @param  array<int, string>  $selectedCities
     */
    private function applyStateCityFilter(Builder $query, array $selectedStates, array $selectedCities, string $stateExpr): Builder
    {
        if (!empty($selectedStates) || !empty($selectedCities)) {
            $query->where(function (Builder $q) use ($selectedStates, $selectedCities, $stateExpr) {
                if (!empty($selectedStates)) {
                    $q->whereIn(DB::raw($stateExpr), $selectedStates);
                }
                if (!empty($selectedCities)) {
                    if (!empty($selectedStates)) {
                        $q->orWhereIn('city', $selectedCities);
                    } else {
                        $q->whereIn('city', $selectedCities);
                    }
                }
            });
        }

        return $query;
    }

    /**
     * @return array<int, string>
     */
    private function parseListFilter(mixed $primary, mixed $fallback = []): array
    {
        return collect(Arr::wrap($primary))
            ->merge(Arr::wrap($fallback))
            ->flatMap(fn ($val) => is_string($val) ? explode(',', $val) : [$val])
            ->map(fn ($val) => trim((string) $val))
            ->filter(fn ($val) => $val !== '' && strtolower($val) !== 'all')
            ->unique()
            ->values()
            ->all();
    }

    private function countUniqueVisitors(Builder $query): int
    {
        return (int) ($query
            ->selectRaw("count(distinct coalesce(nullif(customer_code, ''), visitor_uuid)) as agg")
            ->value('agg') ?? 0);
    }
}
