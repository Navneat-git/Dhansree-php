<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MetaAdsLocationExportService
{
    /**
     * Curated main commercial & residential PIN codes for major Indian cities so Meta Ads
     * can focus budget on primary urban pin codes rather than broad 25-mile rural radii.
     *
     * @var array<string, list<string>>
     */
    private const INDIA_CITY_MAIN_PINS = [
        'jaipur' => ['302001', '302004', '302015', '302017', '302018', '302019', '302020', '302021', '302039'],
        'mumbai' => ['400001', '400014', '400050', '400053', '400064', '400076', '400093'],
        'bombay' => ['400001', '400014', '400050', '400053', '400064', '400076', '400093'],
        'new delhi' => ['110001', '110016', '110017', '110024', '110048', '110075'],
        'delhi' => ['110001', '110007', '110017', '110024', '110034', '110092'],
        'bengaluru' => ['560001', '560034', '560038', '560043', '560064', '560066', '560078'],
        'bangalore' => ['560001', '560034', '560038', '560043', '560064', '560066', '560078'],
        'hyderabad' => ['500001', '500032', '500033', '500034', '500081', '500084'],
        'secunderabad' => ['500003', '500015', '500026'],
        'pune' => ['411001', '411004', '411014', '411038', '411045', '411057'],
        'ahmedabad' => ['380001', '380009', '380015', '380054', '380058'],
        'kolkata' => ['700001', '700019', '700029', '700053', '700064', '700091'],
        'calcutta' => ['700001', '700019', '700029', '700053', '700064', '700091'],
        'chennai' => ['600001', '600006', '600017', '600020', '600040', '600042'],
        'surat' => ['395001', '395007', '395009', '395017'],
        'udaipur' => ['313001', '313002'],
        'jodhpur' => ['342001', '342003', '342008'],
        'ajmer' => ['305001', '305004'],
        'kota' => ['324001', '324005', '324009'],
        'bikaner' => ['334001', '334003'],
        'alwar' => ['301001'],
        'indore' => ['452001', '452010', '452014'],
        'bhopal' => ['462001', '462011', '462016'],
        'gwalior' => ['474001', '474002', '474011'],
        'jabalpur' => ['482001', '482002'],
        'lucknow' => ['226001', '226010', '226016', '226024'],
        'kanpur' => ['208001', '208002', '208014'],
        'varanasi' => ['221001', '221002', '221010'],
        'agra' => ['282001', '282002', '282004'],
        'noida' => ['201301', '201303', '201304', '201309'],
        'greater noida' => ['201306', '201308', '201310'],
        'ghaziabad' => ['201001', '201002', '201010', '201014'],
        'gurugram' => ['122001', '122002', '122009', '122018'],
        'gurgaon' => ['122001', '122002', '122009', '122018'],
        'faridabad' => ['121001', '121002', '121007'],
        'chandigarh' => ['160001', '160017', '160022', '160036'],
        'mohali' => ['160055', '160059', '160062'],
        'panchkula' => ['134109', '134112', '134113'],
        'ludhiana' => ['141001', '141002', '141012'],
        'amritsar' => ['143001', '143002'],
        'jalandhar' => ['144001', '144003'],
        'patna' => ['800001', '800013', '800020'],
        'ranchi' => ['834001', '834002', '834008'],
        'jamshedpur' => ['831001', '831005', '831011'],
        'bhubaneswar' => ['751001', '751010', '751024'],
        'cuttack' => ['753001', '753003', '753014'],
        'guwahati' => ['781001', '781005', '781006', '781021'],
        'dimapur' => ['797112', '797113'],
        'kohima' => ['797001'],
        'shillong' => ['793001', '793003'],
        'agartala' => ['799001', '799006'],
        'imphal' => ['795001'],
        'nagpur' => ['440001', '440010', '440015', '440022'],
        'nashik' => ['422001', '422005', '422009'],
        'thane' => ['400601', '400602', '400607', '400615'],
        'navi mumbai' => ['400703', '400705', '400706', '410210'],
        'kalyan' => ['421301', '421306'],
        'badlapur' => ['421503'],
        'aurangabad' => ['431001', '431003', '431005'],
        'vadodara' => ['390001', '390007', '390020'],
        'rajkot' => ['360001', '360005', '360007'],
        'kochi' => ['682001', '682011', '682018', '682020'],
        'ernakulam' => ['682011', '682016', '682018'],
        'thiruvananthapuram' => ['695001', '695010', '695014'],
        'kozhikode' => ['673001', '673004'],
        'coimbatore' => ['641001', '641002', '641018'],
        'madurai' => ['625001', '625002', '625020'],
        'visakhapatnam' => ['530001', '530003', '530016'],
        'vijayawada' => ['520001', '520008', '520010'],
        'tirupati' => ['517501', '517502'],
        'dehradun' => ['248001', '248006'],
        'raipur' => ['492001', '492004', '492007'],
        'panaji' => ['403001', '403002'],
        'srinagar' => ['190001', '190008'],
        'jammu' => ['180001', '180004'],
        'shimla' => ['171001', '171002'],
    ];

    private const CITY_ALIASES = [
        'bangalore' => ['bengaluru', 'bangalore'],
        'bengaluru' => ['bengaluru', 'bangalore'],
        'bombay' => ['mumbai', 'bombay'],
        'mumbai' => ['mumbai', 'bombay'],
        'calcutta' => ['kolkata', 'calcutta'],
        'kolkata' => ['kolkata', 'calcutta'],
        'gurgaon' => ['gurugram', 'gurgaon'],
        'gurugram' => ['gurugram', 'gurgaon'],
        'new delhi' => ['new delhi', 'delhi'],
        'delhi' => ['delhi', 'new delhi'],
    ];

    private const STATE_META_NORMALIZATION = [
        'national capital territory of delhi' => 'Delhi',
        'nct of delhi' => 'Delhi',
        'orissa' => 'Odisha',
        'pondicherry' => 'Puducherry',
        'uttaranchal' => 'Uttarakhand',
    ];

    /**
     * Build enriched city + PIN code rows for Meta Ads targeting and display.
     *
     * @param  Builder  $scopedQuery  VisitorSession query already scoped to period/platform/country/state/city filters.
     * @return Collection<int, array<string, mixed>>
     */
    public function buildCityExportRows(Builder $scopedQuery, int $countryTotalSessions, int $limit = 500): Collection
    {
        $stateExpr = "coalesce(nullif(region, ''), nullif(country, ''), 'Unknown State')";

        $cities = (clone $scopedQuery)
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->select(
                'city',
                'country',
                DB::raw("max(country_code) as country_code"),
                DB::raw("{$stateExpr} as state"),
                DB::raw('count(*) as count'),
                DB::raw("count(distinct coalesce(nullif(customer_code, ''), visitor_uuid)) as customers_count")
            )
            ->groupBy('city', 'country', DB::raw($stateExpr))
            ->orderByDesc('count')
            ->take($limit)
            ->get();

        if ($cities->isEmpty()) {
            return collect();
        }

        // 1. Observed postal codes captured on VisitorSessions (IP / Cloudflare geolocation)
        $sessionPinsByCity = [];
        if (Schema::hasColumn('visitor_sessions', 'postal_code')) {
            $sessionPinRows = (clone $scopedQuery)
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->whereNotNull('postal_code')
                ->where('postal_code', '!=', '')
                ->select('city', 'postal_code', DB::raw('count(*) as cnt'))
                ->groupBy('city', 'postal_code')
                ->orderByDesc('cnt')
                ->get();

            foreach ($sessionPinRows as $r) {
                $key = strtolower(trim((string) $r->city));
                $pin = trim((string) $r->postal_code);
                if ($key !== '' && $pin !== '') {
                    $sessionPinsByCity[$key][] = $pin;
                }
            }
        }

        // 2. Real customer delivery postal codes from Orders (order_addresses)
        $orderPinsByCity = [];
        if (Schema::hasTable('order_addresses')) {
            $orderPinRows = DB::table('order_addresses')
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->whereNotNull('postal_code')
                ->where('postal_code', '!=', '')
                ->selectRaw('LOWER(TRIM(city)) as city_key, postal_code, count(*) as cnt')
                ->groupBy(DB::raw('LOWER(TRIM(city))'), 'postal_code')
                ->orderByDesc('cnt')
                ->get();

            foreach ($orderPinRows as $r) {
                $key = (string) $r->city_key;
                $pin = trim((string) $r->postal_code);
                if ($key !== '' && $pin !== '') {
                    $orderPinsByCity[$key][] = $pin;
                }
            }
        }

        return $cities->map(function ($row) use ($countryTotalSessions, $sessionPinsByCity, $orderPinsByCity) {
            $city = trim((string) $row->city);
            $state = trim((string) $row->state);
            $country = trim((string) ($row->country ?: 'India'));
            $countryCode = strtoupper(trim((string) ($row->country_code ?: 'IN')));
            $cityKey = strtolower($city);
            $isIndia = str_contains(strtolower($country), 'india') || $countryCode === 'IN';
            $isLocalDev = $cityKey === 'local / dev' || str_contains(strtolower($country), '(local)');

            $observed = [];
            foreach (self::CITY_ALIASES[$cityKey] ?? [$cityKey] as $aliasKey) {
                foreach ($orderPinsByCity[$aliasKey] ?? [] as $p) {
                    if (!in_array($p, $observed, true)) {
                        $observed[] = $p;
                    }
                }
                foreach ($sessionPinsByCity[$aliasKey] ?? [] as $p) {
                    if (!in_array($p, $observed, true)) {
                        $observed[] = $p;
                    }
                }
            }

            $mainHubPins = ($isIndia && !$isLocalDev) ? (self::INDIA_CITY_MAIN_PINS[$cityKey] ?? []) : [];

            $allPins = $observed;
            foreach ($mainHubPins as $hubPin) {
                if (!in_array($hubPin, $allPins, true)) {
                    $allPins[] = $hubPin;
                }
            }

            if (!empty($observed) && !empty($mainHubPins)) {
                $pinSource = 'Visitor/Order + Main Hub';
            } elseif (!empty($observed)) {
                $pinSource = 'Visitor/Order';
            } elseif (!empty($mainHubPins)) {
                $pinSource = 'Main City Hub';
            } else {
                $pinSource = 'Not Available';
            }

            $metaCity = $isLocalDev ? '' : $this->formatMetaCity($city, $state, $country);
            $metaCountrySuffix = $isIndia ? 'India' : $country;
            $metaPostalEntries = array_values(array_map(
                fn (string $pin) => $metaCountrySuffix !== '' ? "{$pin}, {$metaCountrySuffix}" : $pin,
                $allPins
            ));

            $visits = (int) $row->count;
            $sharePct = $countryTotalSessions > 0 ? round(($visits / $countryTotalSessions) * 100, 1) : 0.0;

            return [
                'city' => $city,
                'state' => $state,
                'country' => $country,
                'country_code' => $countryCode,
                'customers' => (int) $row->customers_count,
                'visits' => $visits,
                'share_pct' => $sharePct,
                'primary_pin' => $allPins[0] ?? '',
                'pins' => $allPins,
                'observed_pins' => $observed,
                'pin_source' => $pinSource,
                'meta_city' => $metaCity,
                'meta_postal_entries' => $metaPostalEntries,
                'is_local_dev' => $isLocalDev,
            ];
        })->values();
    }

    /**
     * Format clean city string accepted by Meta Ads Manager "Add locations in bulk" -> Cities.
     */
    public function formatMetaCity(string $city, string $state, string $country): string
    {
        $cleanCountry = str_contains(strtolower($country), 'india') ? 'India' : trim($country);
        $stateLower = strtolower(trim($state));
        $cleanState = self::STATE_META_NORMALIZATION[$stateLower] ?? trim($state);

        if ($cleanState === '' || strtolower($cleanState) === 'unknown state' || strcasecmp($cleanState, $city) === 0 || strcasecmp($cleanState, $cleanCountry) === 0) {
            return trim("{$city}, {$cleanCountry}", ', ');
        }

        return "{$city}, {$cleanState}, {$cleanCountry}";
    }

    /**
     * Render CSV spreadsheet containing city metrics, main PIN codes, and ready Meta formats.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public function toCsv(Collection $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");

        fputcsv($stream, [
            'City',
            'State',
            'Country',
            'Customers',
            'Visits',
            'Share (%)',
            'Primary PIN Code',
            'Main & Observed PIN Codes',
            'Observed Order/Visitor PINs',
            'PIN Source',
            'Meta Bulk Cities Format',
            'Meta Bulk Postal Codes Format',
        ]);

        foreach ($rows as $row) {
            fputcsv($stream, [
                $row['city'],
                $row['state'],
                $row['country'],
                $row['customers'],
                $row['visits'],
                $row['share_pct'],
                $row['primary_pin'],
                implode('; ', $row['pins']),
                implode('; ', $row['observed_pins']),
                $row['pin_source'],
                $row['meta_city'],
                implode('; ', $row['meta_postal_entries']),
            ]);
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * One location per line formatted for Meta Ads Manager -> Add locations in bulk (Cities).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public function toMetaCitiesText(Collection $rows): string
    {
        return $rows
            ->pluck('meta_city')
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->unique()
            ->implode("\n");
    }

    /**
     * One PIN code per line formatted for Meta Ads Manager -> Add locations in bulk (Postal codes).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public function toMetaPinsText(Collection $rows): string
    {
        return $rows
            ->flatMap(fn (array $row) => $row['meta_postal_entries'] ?? [])
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->unique()
            ->implode("\n");
    }
}
