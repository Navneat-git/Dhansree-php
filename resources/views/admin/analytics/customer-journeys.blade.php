@extends('layouts.admin')

@section('title', 'Customer Journeys & Traffic Analytics (GA4)')

@section('content')
@php
    $baseLocationParams = [];
    if (!empty($selectedCountry)) {
        $baseLocationParams['country'] = $selectedCountry;
    }
    if (!empty($selectedStates)) {
        $baseLocationParams['states'] = $selectedStates;
    }
    if (!empty($selectedCities)) {
        $baseLocationParams['cities'] = $selectedCities;
    }
@endphp

<div class="max-w-7xl mx-auto space-y-6">
    <!-- Header & Date Controls -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <div class="flex items-center gap-2 text-sm text-slate-500 mb-1">
                <span>Customers & Analytics</span>
                <span>&rsaquo;</span>
                <span class="text-slate-800 font-medium">Customer Journeys</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Customer Journeys & Traffic Explorer</h1>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300">
                    GA4 Attribution
                </span>
                @if(!empty($selectedCountry) || !empty($selectedStates) || !empty($selectedCities))
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-900 border border-emerald-300">
                        <span>{{ str_contains(strtolower($selectedCountry), 'india') ? '🇮🇳' : '📍' }}</span>
                        <span>{{ $selectedCountry ?: 'Global' }}@if(!empty($selectedStates)) &middot; {{ count($selectedStates) }} {{ count($selectedStates) === 1 ? 'state' : 'states' }}@endif@if(!empty($selectedCities)) &middot; {{ count($selectedCities) }} {{ count($selectedCities) === 1 ? 'city' : 'cities' }}@endif</span>
                    </span>
                @endif
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Track who visited your store, landing URL, traffic source (Google CPC, Google Organic, Meta Ads, Instagram, Facebook, WhatsApp), device, location, and unique vs repeat visitor journey trails.
            </p>
        </div>

        <!-- Filter Period, Platform, Type & Search -->
        <form method="GET" action="{{ route('admin.analytics.journeys') }}" class="flex flex-wrap items-center gap-2.5">
            @if(!empty($selectedCountry))
                <input type="hidden" name="country" value="{{ $selectedCountry }}">
            @endif
            @foreach($selectedStates as $ss)
                <input type="hidden" name="states[]" value="{{ $ss }}">
            @endforeach
            @foreach($selectedCities as $sc)
                <input type="hidden" name="cities[]" value="{{ $sc }}">
            @endforeach

            <!-- Period Selector -->
            <div class="flex items-center bg-slate-100 p-1 rounded-lg border border-slate-200 text-xs font-semibold text-slate-600">
                <a href="{{ route('admin.analytics.journeys', array_merge(['period' => 'today', 'platform' => $selectedPlatform, 'visitor_type' => $selectedVisitorType, 'search' => $search], $baseLocationParams)) }}"
                   class="px-2.5 py-1.5 rounded-md transition-all {{ $period === 'today' ? 'bg-white text-slate-950 font-bold shadow-xs' : 'hover:text-slate-900' }}">
                    Today
                </a>
                <a href="{{ route('admin.analytics.journeys', array_merge(['period' => 'yesterday', 'platform' => $selectedPlatform, 'visitor_type' => $selectedVisitorType, 'search' => $search], $baseLocationParams)) }}"
                   class="px-2.5 py-1.5 rounded-md transition-all {{ $period === 'yesterday' ? 'bg-white text-slate-950 font-bold shadow-xs' : 'hover:text-slate-900' }}">
                    Yesterday
                </a>
                <a href="{{ route('admin.analytics.journeys', array_merge(['period' => '7days', 'platform' => $selectedPlatform, 'visitor_type' => $selectedVisitorType, 'search' => $search], $baseLocationParams)) }}"
                   class="px-2.5 py-1.5 rounded-md transition-all {{ $period === '7days' ? 'bg-white text-slate-950 font-bold shadow-xs' : 'hover:text-slate-900' }}">
                    Last 7 Days
                </a>
                <a href="{{ route('admin.analytics.journeys', array_merge(['period' => '30days', 'platform' => $selectedPlatform, 'visitor_type' => $selectedVisitorType, 'search' => $search], $baseLocationParams)) }}"
                   class="px-2.5 py-1.5 rounded-md transition-all {{ $period === '30days' ? 'bg-white text-slate-950 font-bold shadow-xs' : 'hover:text-slate-900' }}">
                    Last 30 Days
                </a>
                <a href="{{ route('admin.analytics.journeys', array_merge(['period' => 'all', 'platform' => $selectedPlatform, 'visitor_type' => $selectedVisitorType, 'search' => $search], $baseLocationParams)) }}"
                   class="px-2.5 py-1.5 rounded-md transition-all {{ $period === 'all' ? 'bg-white text-slate-950 font-bold shadow-xs' : 'hover:text-slate-900' }}">
                    All Time
                </a>
            </div>

            <!-- Visitor Type Filter -->
            <select name="visitor_type" onchange="this.form.submit()" class="px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 shadow-2xs font-medium">
                <option value="all" {{ $selectedVisitorType === 'all' ? 'selected' : '' }}>All Visitors</option>
                <option value="new" {{ $selectedVisitorType === 'new' ? 'selected' : '' }}>New Visitors</option>
                <option value="repeat" {{ $selectedVisitorType === 'repeat' ? 'selected' : '' }}>Repeat Visitors</option>
            </select>

            <!-- Platform Dropdown -->
            <select name="platform" onchange="this.form.submit()" class="px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-800 shadow-2xs font-medium">
                <option value="all" {{ $selectedPlatform === 'all' ? 'selected' : '' }}>All Traffic Sources</option>
                @foreach($allPlatforms as $p)
                    <option value="{{ $p }}" {{ $selectedPlatform === $p ? 'selected' : '' }}>{{ $p }}</option>
                @endforeach
            </select>

            <!-- Search box -->
            <div class="relative">
                <input type="text" name="search" value="{{ $search }}" placeholder="Search ID, email, IP, city..."
                       class="pl-8 pr-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 shadow-2xs w-48">
                <svg class="size-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
            </div>
            @if($search || $selectedPlatform !== 'all' || $selectedVisitorType !== 'all' || !empty($selectedCountry) || !empty($selectedStates) || !empty($selectedCities))
                <a href="{{ route('admin.analytics.journeys', ['period' => $period]) }}" class="text-xs text-rose-600 hover:underline px-1 font-medium">Reset</a>
            @endif
        </form>
    </div>

    <!-- KPI Summary Cards (5 Cards) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <!-- Unique Customers -->
        <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-xs flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </div>
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Unique Customers</div>
                <div class="text-xl font-bold tracking-tight text-slate-900">{{ number_format($uniqueCustomers) }}</div>
                <div class="text-[10px] text-slate-500">By Email & IP match</div>
            </div>
        </div>

        <!-- Repeat Visitors -->
        <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-xs flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            </div>
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Repeat Visitors</div>
                <div class="text-xl font-bold tracking-tight text-purple-700">{{ number_format($repeatVisitorsCount) }}</div>
                <div class="text-[10px] text-purple-600 font-semibold">{{ $repeatRate }}% repeat rate</div>
            </div>
        </div>

        <!-- New Visitors -->
        <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-xs flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
            </div>
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">New Visitors</div>
                <div class="text-xl font-bold tracking-tight text-emerald-700">{{ number_format($newVisitorsCount) }}</div>
                <div class="text-[10px] text-slate-500">First-time visitors</div>
            </div>
        </div>

        <!-- Total Sessions -->
        <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-xs flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
            </div>
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Total Visits</div>
                <div class="text-xl font-bold tracking-tight text-slate-900">{{ number_format($totalSessions) }}</div>
                <div class="text-[10px] text-slate-500">Active sessions</div>
            </div>
        </div>

        <!-- Top Platform -->
        <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-xs flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
            </div>
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Top Channel</div>
                <div class="text-base font-bold tracking-tight text-slate-900 truncate max-w-[130px]">{{ $topPlatform }}</div>
                <div class="text-[10px] text-amber-700 font-semibold">{{ $topPlatformShare }}% of traffic</div>
            </div>
        </div>
    </div>

    <!-- Traffic Sources & GA4 Breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- GA4 Acquisition Channels Breakdown -->
        <div class="lg:col-span-2 rounded-xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-3 flex items-center justify-between">
                <span>GA4 Acquisition Channels & Landing Platforms</span>
                <span class="text-xs font-normal text-slate-400">{{ count($platformBreakdown) }} sources active</span>
            </h2>

            <div class="space-y-3">
                @forelse($platformBreakdown as $pb)
                    @php
                        $pct = $totalSessions > 0 ? round(($pb->count / $totalSessions) * 100, 1) : 0;
                        $platformIcons = [
                            'Google CPC' => '🔍',
                            'Google Organic' => '🔍',
                            'Meta Ads' => '📢',
                            'Instagram' => '📸',
                            'Facebook' => '👥',
                            'WhatsApp' => '💬',
                            'YouTube' => '▶️',
                            'Twitter / X' => '🐦',
                            'Pinterest' => '📌',
                            'Email Marketing' => '✉️',
                            'Direct' => '🌐',
                            'Referral' => '🔗',
                        ];
                        $barColors = [
                            'Google CPC' => 'bg-amber-500',
                            'Google Organic' => 'bg-emerald-600',
                            'Meta Ads' => 'bg-indigo-600',
                            'Instagram' => 'bg-pink-500',
                            'Facebook' => 'bg-blue-600',
                            'WhatsApp' => 'bg-emerald-500',
                            'YouTube' => 'bg-red-500',
                            'Direct' => 'bg-slate-700',
                        ];
                    @endphp
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-800 flex items-center gap-2">
                                <span>{{ $platformIcons[$pb->platform] ?? '🌐' }}</span>
                                <span>{{ $pb->platform }}</span>
                                @if(str_contains($pb->platform, 'CPC') || str_contains($pb->platform, 'Ads'))
                                    <span class="text-[9px] px-1.5 py-0.2 rounded font-bold uppercase bg-amber-100 text-amber-800 border border-amber-200">Paid</span>
                                @endif
                            </span>
                            <span class="text-slate-500 font-mono">
                                <strong>{{ number_format($pb->count) }}</strong> sessions ({{ $pct }}%)
                            </span>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden">
                            <div class="h-2 rounded-full {{ $barColors[$pb->platform] ?? 'bg-slate-700' }}"
                                 style="width: {{ max(3, $pct) }}%"></div>
                        </div>
                    </div>
                @empty
                    <div class="py-8 text-center text-slate-400 text-xs">
                        No customer sessions recorded for this period yet.
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Geographic Locations & Top Campaigns -->
        <div class="space-y-6">
            <!-- Top Locations (Countries & Quick Cities) -->
            <div class="rounded-xl border border-slate-200/80 bg-white p-5 shadow-xs space-y-3" x-data="{ viewMode: '{{ !empty($selectedCountry) ? 'countries' : (!empty($selectedCities) ? 'cities' : 'countries') }}' }">
                <div class="border-b border-slate-100 pb-2.5 flex items-center justify-between">
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                            Top Visitor Locations
                        </h2>
                    </div>
                    <!-- View Mode Toggle -->
                    <div class="flex items-center gap-1 bg-slate-100 p-0.5 rounded-lg text-[11px] font-semibold">
                        <button type="button"
                                @click="viewMode = 'countries'"
                                :class="viewMode === 'countries' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-900'"
                                class="px-2 py-0.5 rounded transition-all">
                            Countries ({{ $countriesBreakdown->count() }})
                        </button>
                        <button type="button"
                                @click="viewMode = 'cities'"
                                :class="viewMode === 'cities' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-900'"
                                class="px-2 py-0.5 rounded transition-all">
                            Top Cities ({{ $locationsBreakdown->count() }})
                        </button>
                    </div>
                </div>

                <!-- Countries View -->
                <div x-show="viewMode === 'countries'" class="space-y-1.5 max-h-[340px] overflow-y-auto pr-1">
                    @if(!empty($selectedCountry))
                        <a href="{{ route('admin.analytics.journeys', array_merge(collect(request()->query())->except(['country', 'city', 'cities', 'state', 'states', 'page'])->all())) }}#city-summary"
                           class="flex items-center justify-between text-[11px] px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold transition-colors">
                            <span>← All Countries (Global)</span>
                            <span>Reset</span>
                        </a>
                    @endif
                    @forelse($countriesBreakdown as $c)
                        @php
                            $isIndia = str_contains(strtolower($c->country ?? ''), 'india');
                            $isSelectedCountry = !empty($selectedCountry) && $selectedCountry === $c->country;
                            $countryLinkParams = collect(request()->query())->except(['city', 'cities', 'state', 'states', 'page'])->all();
                            $countryLinkParams['country'] = $isSelectedCountry ? null : $c->country;
                        @endphp
                        <a href="{{ route('admin.analytics.journeys', $countryLinkParams) }}#city-summary"
                           title="{{ $isSelectedCountry ? 'Click to clear country filter' : 'Click to view all cities & customers for ' . $c->country }}"
                           class="flex items-center justify-between text-xs p-2 rounded-lg border transition-all cursor-pointer group {{ $isSelectedCountry ? 'bg-amber-100 border-amber-500 ring-2 ring-amber-500/30 shadow-xs' : ($isIndia ? 'bg-amber-50/70 border-amber-200/80 hover:bg-amber-100/70' : 'bg-slate-50 border-slate-100 hover:bg-slate-100') }}">
                            <span class="flex items-center gap-1.5 text-slate-800 truncate">
                                <span>{{ $isIndia ? '🇮🇳' : '🌐' }}</span>
                                <span class="{{ $isIndia || $isSelectedCountry ? 'text-amber-950 font-bold' : '' }} group-hover:underline">{{ $c->country }}</span>
                                @if($isIndia)
                                    <span class="text-[10px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold">Domestic</span>
                                @endif
                                @if($isSelectedCountry)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-600 text-white font-bold">Active</span>
                                @endif
                            </span>
                            <div class="flex items-center gap-2 shrink-0 ml-2 text-right">
                                <span class="text-[10px] text-slate-500 font-medium">{{ number_format($c->customers_count) }} cust</span>
                                <span class="text-slate-700 font-mono font-bold">{{ number_format($c->count) }}</span>
                                <svg class="size-3 text-slate-400 group-hover:text-amber-600 transition-colors" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                </svg>
                            </div>
                        </a>
                    @empty
                        <div class="py-4 text-center text-slate-400 text-xs">
                            No country data recorded yet.
                        </div>
                    @endforelse
                </div>

                <!-- Quick Cities View -->
                <div x-show="viewMode === 'cities'" x-cloak class="space-y-1.5 max-h-[340px] overflow-y-auto pr-1">
                    @forelse($locationsBreakdown->take(15) as $loc)
                        @php
                            $isIndia = str_contains(strtolower($loc->country ?? ''), 'india');
                            $isSelectedCity = in_array($loc->city, $selectedCities, true);
                            $nextCities = $isSelectedCity
                                ? array_values(array_diff($selectedCities, [$loc->city]))
                                : array_values(array_unique(array_merge($selectedCities, [$loc->city])));
                            $cityToggleParams = collect(request()->query())->except(['city', 'cities', 'page'])->all();
                            if (!empty($nextCities)) {
                                $cityToggleParams['cities'] = $nextCities;
                            }
                        @endphp
                        <a href="{{ route('admin.analytics.journeys', $cityToggleParams) }}#journeys-feed"
                           title="{{ $isSelectedCity ? 'Click to remove ' . $loc->city . ' from filter' : 'Click to add ' . $loc->city . ' to filter' }}"
                           class="flex items-center justify-between text-xs p-2 rounded-lg border transition-all cursor-pointer group {{ $isSelectedCity ? 'bg-amber-100 border-amber-500 ring-2 ring-amber-500/30 shadow-xs' : ($isIndia ? 'bg-amber-50/70 border-amber-200/80 hover:bg-amber-100/70' : 'bg-slate-50 border-slate-100 hover:bg-slate-100') }}">
                            <span class="flex items-center gap-1.5 text-slate-800 truncate">
                                <span>{{ $isIndia ? '🇮🇳' : '📍' }}</span>
                                <span class="{{ $isIndia || $isSelectedCity ? 'text-amber-950 font-bold' : '' }} group-hover:underline">{{ $loc->city ?: 'Unknown City' }}</span>
                                <span class="text-[11px] text-slate-400 font-normal truncate">({{ $loc->region ? $loc->region . ', ' : '' }}{{ $loc->country }})</span>
                                @if($isSelectedCity)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-600 text-white font-bold">Active</span>
                                @endif
                            </span>
                            <div class="flex items-center gap-2 shrink-0 ml-2">
                                <span class="text-[10px] text-slate-500 font-medium">{{ number_format($loc->customers_count) }} cust</span>
                                <span class="text-slate-700 font-mono font-bold">{{ number_format($loc->count) }}</span>
                                <svg class="size-3 text-slate-400 group-hover:text-amber-600 transition-colors" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                </svg>
                            </div>
                        </a>
                    @empty
                        <div class="py-4 text-center text-slate-400 text-xs">
                            Locations will appear as visitors arrive.
                        </div>
                    @endforelse
                </div>

                @if($locationsBreakdown->isNotEmpty())
                    <div class="pt-1 border-t border-slate-100">
                        <a href="#city-summary" class="text-[11px] font-semibold text-amber-700 hover:underline flex items-center justify-between">
                            <span>View all {{ $locationsBreakdown->count() }} cities &amp; multi-select filter</span>
                            <span>&darr;</span>
                        </a>
                    </div>
                @endif
            </div>

            <!-- Top Marketing Campaigns (UTM) -->
            <div class="rounded-xl border border-slate-200/80 bg-white p-5 shadow-xs space-y-3">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800 border-b border-slate-100 pb-2">
                    Top Marketing Campaigns (UTM)
                </h2>
                <div class="space-y-2">
                    @forelse($campaignsBreakdown as $cb)
                        <div class="p-2.5 rounded-lg border border-slate-100 bg-slate-50/70 space-y-0.5">
                            <div class="flex items-center justify-between text-xs font-semibold text-slate-900">
                                <span class="truncate font-mono">{{ $cb->utm_campaign }}</span>
                                <span class="text-slate-500 font-mono">{{ $cb->count }}</span>
                            </div>
                            <div class="text-[10px] text-slate-500 flex items-center gap-1">
                                <span>Source:</span>
                                <span class="font-semibold text-amber-700">{{ $cb->utm_source }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="py-4 text-center text-slate-400 text-xs">
                            No UTM campaigns tagged yet. Use parameters like:<br>
                            <code class="text-[10px] text-slate-600 bg-slate-100 px-1 py-0.5 rounded mt-1 inline-block">?utm_source=meta&utm_medium=cpc&utm_campaign=diwali</code>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- State & City-Wise Traffic Summary (State-First Expandable Table, 10-Row Scrollbox) -->
    @php
        $maxStateVisits = max(1, (int) ($statesBreakdown->max('count') ?? 1));
        $initialExpandedStates = [];
        foreach ($statesBreakdown as $stRow) {
            $stateCities = $citiesByState->get($stRow->state, collect());
            if ($stateCities->contains(fn ($c) => in_array($c->city, $selectedCities, true))) {
                $initialExpandedStates[] = (string) $stRow->state;
            }
        }
        $stateCitySearchIndex = [];
        foreach ($statesBreakdown as $stRow) {
            $childCities = $citiesByState->get($stRow->state, collect())->pluck('city')->implode(' ');
            $stateCitySearchIndex[(string) $stRow->state] = strtolower($stRow->state . ' ' . $childCities);
        }
    @endphp
    <div id="city-summary"
         x-data="{
            summaryOpen: true,
            metaMenuOpen: false,
            copyNotice: '',
            locationSearch: '',
            checkedStates: @js($selectedStates),
            checkedCities: @js($selectedCities),
            expandedStates: @js($initialExpandedStates),
            stateSearchMap: @js($stateCitySearchIndex),
            enrichedCities: @js(($enrichedCities ?? collect())->values()),
            exportEndpoint: @js(route('admin.analytics.journeys.export-locations')),
            baseQueryParams: @js([
                'period' => $period,
                'platform' => $selectedPlatform,
                'visitor_type' => $selectedVisitorType,
                'country' => $selectedCountry,
                'search' => $search,
            ]),
            toggleStateExpand(stateName) {
                if (this.expandedStates.includes(stateName)) {
                    this.expandedStates = this.expandedStates.filter(s => s !== stateName);
                } else {
                    this.expandedStates = [...this.expandedStates, stateName];
                }
            },
            matchesState(stateName) {
                const q = this.locationSearch.trim().toLowerCase();
                if (!q) return true;
                return (this.stateSearchMap[stateName] || stateName.toLowerCase()).includes(q);
            },
            matchesCityRow(stateName, cityName) {
                const q = this.locationSearch.trim().toLowerCase();
                if (!q) return this.expandedStates.includes(stateName);
                return cityName.toLowerCase().includes(q) || stateName.toLowerCase().includes(q);
            },
            expandAllStates() {
                this.expandedStates = Object.keys(this.stateSearchMap);
            },
            collapseAllStates() {
                this.expandedStates = [];
            },
            clearAllLocationFilters() {
                this.checkedStates = [];
                this.checkedCities = [];
            },
            get totalSelectedLocations() {
                return this.checkedStates.length + this.checkedCities.length;
            },
            getFilteredExportRows() {
                const q = this.locationSearch.trim().toLowerCase();
                const hasSelection = this.checkedStates.length > 0 || this.checkedCities.length > 0;
                return this.enrichedCities.filter(row => {
                    if (row.is_local_dev) return false;
                    if (hasSelection) {
                        return this.checkedStates.includes(row.state) || this.checkedCities.includes(row.city);
                    }
                    if (q) {
                        return row.city.toLowerCase().includes(q) || row.state.toLowerCase().includes(q);
                    }
                    return true;
                });
            },
            downloadMetaExport(format) {
                const params = new URLSearchParams();
                params.set('format', format);
                Object.entries(this.baseQueryParams).forEach(([k, v]) => {
                    if (v !== null && v !== undefined && String(v).trim() !== '') {
                        params.set(k, v);
                    }
                });
                if (this.locationSearch.trim() !== '') {
                    params.set('location_search', this.locationSearch.trim());
                }
                this.checkedStates.forEach(s => params.append('states[]', s));
                this.checkedCities.forEach(c => params.append('cities[]', c));
                this.metaMenuOpen = false;
                window.location.href = this.exportEndpoint + '?' + params.toString();
            },
            async copyText(text, successMsg) {
                try {
                    if (navigator.clipboard && window.isSecureContext) {
                        await navigator.clipboard.writeText(text);
                    } else {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        ta.style.position = 'fixed';
                        ta.style.opacity = '0';
                        document.body.appendChild(ta);
                        ta.focus();
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    }
                    this.copyNotice = successMsg;
                    setTimeout(() => { this.copyNotice = ''; }, 4000);
                } catch (e) {
                    this.copyNotice = 'Copy blocked by browser — use Download instead.';
                    setTimeout(() => { this.copyNotice = ''; }, 4000);
                }
                this.metaMenuOpen = false;
            },
            copyMetaCities() {
                const rows = this.getFilteredExportRows();
                const unique = [...new Set(rows.map(r => r.meta_city).filter(Boolean))];
                if (!unique.length) {
                    this.copyNotice = 'No matching cities to copy.';
                    setTimeout(() => { this.copyNotice = ''; }, 3000);
                    return;
                }
                this.copyText(unique.join('\n'), `Copied ${unique.length} city location(s) for Meta Ads bulk paste!`);
            },
            copyMetaPins() {
                const rows = this.getFilteredExportRows();
                const uniquePins = [...new Set(rows.flatMap(r => r.meta_postal_entries || []).filter(Boolean))];
                if (!uniquePins.length) {
                    this.copyNotice = 'No PIN codes available for selected cities.';
                    setTimeout(() => { this.copyNotice = ''; }, 3000);
                    return;
                }
                this.copyText(uniquePins.join('\n'), `Copied ${uniquePins.length} main PIN code(s) for Meta Ads bulk paste!`);
            }
         }"
         class="rounded-xl border border-slate-200/80 bg-white shadow-xs overflow-hidden scroll-mt-6">
        <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-1.5">
                    <span>{{ !empty($selectedCountry) && str_contains(strtolower($selectedCountry), 'india') ? '🇮🇳' : '🗺️' }}</span>
                    <span>
                        @if(!empty($selectedCountry))
                            State &amp; City Traffic Summary &mdash; {{ $selectedCountry }}
                        @else
                            State &amp; City Traffic Summary (All Countries)
                        @endif
                    </span>
                </h2>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-800">
                    {{ number_format($statesBreakdown->count()) }} {{ $statesBreakdown->count() === 1 ? 'state' : 'states' }} &middot; {{ number_format($locationsBreakdown->count()) }} {{ $locationsBreakdown->count() === 1 ? 'city' : 'cities' }}
                </span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">
                    {{ number_format($countryUniqueCustomers) }} customers
                </span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                    {{ number_format($countryTotalSessions) }} visits
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <input type="text" x-model="locationSearch" placeholder="Search state or city..."
                           class="pl-7 pr-2.5 py-1 bg-white border border-slate-300 rounded-lg text-xs text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 shadow-2xs w-44">
                    <svg class="size-3.5 text-slate-400 absolute left-2 top-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                </div>
                @if(empty($selectedCountry))
                    @php
                        $indiaQuickParams = collect(request()->query())->except(['city', 'cities', 'state', 'states', 'page'])->all();
                        $indiaQuickParams['country'] = 'India';
                    @endphp
                    <a href="{{ route('admin.analytics.journeys', $indiaQuickParams) }}#city-summary"
                       class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 text-[11px] font-bold transition-colors">
                        🇮🇳 India Summary
                    </a>
                @endif
                <button type="button" @click="summaryOpen = !summaryOpen"
                        class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 text-[11px] font-semibold cursor-pointer">
                    <span x-text="summaryOpen ? 'Hide Table' : 'Show Table'"></span>
                </button>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.analytics.journeys') }}#journeys-feed" x-show="summaryOpen">
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="platform" value="{{ $selectedPlatform }}">
            <input type="hidden" name="visitor_type" value="{{ $selectedVisitorType }}">
            @if($search !== '')
                <input type="hidden" name="search" value="{{ $search }}">
            @endif
            @if(!empty($selectedCountry))
                <input type="hidden" name="country" value="{{ $selectedCountry }}">
            @endif

            @if($statesBreakdown->isNotEmpty())
                <div class="px-4 py-2 border-b border-slate-100 bg-white flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[11px]">
                            <span x-text="checkedStates.length"></span> state(s), <span x-text="checkedCities.length"></span> city(ies) selected
                        </span>
                        <button type="button" @click="expandAllStates()"
                                class="px-2 py-0.5 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-medium transition-colors cursor-pointer">
                            Expand All
                        </button>
                        <button type="button" @click="collapseAllStates()"
                                class="px-2 py-0.5 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-medium transition-colors cursor-pointer">
                            Collapse All
                        </button>
                        <button type="button" @click="clearAllLocationFilters()" x-show="totalSelectedLocations > 0"
                                class="px-2 py-0.5 rounded border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-medium transition-colors cursor-pointer">
                            Clear Selection
                        </button>
                        <span class="text-[11px] text-slate-400 hidden md:inline">Check states/cities to filter or export selected; leave unchecked to export all listed cities.</span>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <button type="button" @click="metaMenuOpen = !metaMenuOpen"
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg border border-indigo-300 bg-indigo-50 hover:bg-indigo-100 text-indigo-900 font-bold text-xs transition-colors cursor-pointer">
                            <span>📍 Meta Ads Cities / PINs Export</span>
                            <span x-show="totalSelectedLocations > 0" class="px-1.5 rounded-full bg-indigo-600 text-white font-mono text-[10px]" x-text="totalSelectedLocations"></span>
                            <svg class="size-3.5 transition-transform" :class="metaMenuOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>
                        </button>
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 px-3.5 py-1 rounded-lg bg-slate-900 hover:bg-amber-700 text-white font-bold text-xs shadow-xs transition-colors cursor-pointer">
                            <span>Filter Customer Journeys</span>
                            <span x-show="totalSelectedLocations > 0" class="px-1.5 rounded-full bg-amber-400 text-slate-950 font-mono text-[10px]" x-text="totalSelectedLocations"></span>
                        </button>
                    </div>
                </div>

                <!-- Meta Ads Bulk Targeting Export Bar -->
                <div x-show="metaMenuOpen" x-cloak class="px-4 py-2.5 border-b border-indigo-100 bg-indigo-50/70 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="text-[11px] text-indigo-950">
                        <strong class="font-bold">Ready for Meta Ads Manager &rarr; Add locations in bulk:</strong>
                        <span class="text-indigo-800">
                            <span x-show="totalSelectedLocations > 0">Exporting <strong x-text="getFilteredExportRows().length"></strong> selected city(ies).</span>
                            <span x-show="totalSelectedLocations === 0">Exporting all <strong x-text="getFilteredExportRows().length"></strong> visible city(ies).</span>
                            Paste Cities under <em>Location type: Cities</em> or PINs under <em>Postal codes</em> for focused main-area ad spend.
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" @click="copyMetaCities()"
                                class="px-2.5 py-1 rounded-md bg-white hover:bg-indigo-600 hover:text-white text-indigo-900 border border-indigo-300 font-semibold text-[11px] transition-colors cursor-pointer">
                            📋 Copy Cities (Bulk)
                        </button>
                        <button type="button" @click="copyMetaPins()"
                                class="px-2.5 py-1 rounded-md bg-white hover:bg-indigo-600 hover:text-white text-indigo-900 border border-indigo-300 font-semibold text-[11px] transition-colors cursor-pointer">
                            📮 Copy Main PINs (Bulk)
                        </button>
                        <button type="button" @click="downloadMetaExport('csv')"
                                class="px-2.5 py-1 rounded-md bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-[11px] shadow-2xs transition-colors cursor-pointer">
                            ⬇ Cities + PINs (.csv)
                        </button>
                        <button type="button" @click="downloadMetaExport('meta_cities')"
                                class="px-2.5 py-1 rounded-md bg-slate-800 hover:bg-slate-900 text-white font-semibold text-[11px] transition-colors cursor-pointer">
                            ⬇ Meta Cities (.txt)
                        </button>
                        <button type="button" @click="downloadMetaExport('meta_pins')"
                                class="px-2.5 py-1 rounded-md bg-indigo-700 hover:bg-indigo-800 text-white font-semibold text-[11px] transition-colors cursor-pointer">
                            ⬇ Meta PINs (.txt)
                        </button>
                    </div>
                </div>

                <div x-show="copyNotice !== ''" x-cloak class="px-4 py-1.5 bg-emerald-50 border-b border-emerald-200 text-emerald-900 text-[11px] font-semibold flex items-center justify-between">
                    <span x-text="copyNotice"></span>
                    <button type="button" @click="copyNotice = ''" class="text-emerald-700 hover:text-emerald-950 font-bold cursor-pointer">&times;</button>
                </div>

                <!-- Scrollable 10-Row Viewport (explicit inline max-height so scrollbar always caps height) -->
                <div style="max-height: 325px; overflow-y: auto;">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 z-10 bg-slate-50 border-b border-slate-200 text-[10px] uppercase tracking-wider text-slate-500 font-bold">
                            <tr>
                                <th class="py-1.5 pl-4 pr-2 w-8"></th>
                                <th class="py-1.5 px-2">State / City</th>
                                <th class="py-1.5 px-2 text-right w-24">Cities</th>
                                <th class="py-1.5 px-2 text-right w-24">Customers</th>
                                <th class="py-1.5 px-2 text-right w-20">Visits</th>
                                <th class="py-1.5 px-3 w-36 hidden md:table-cell">Share</th>
                                <th class="py-1.5 pl-2 pr-4 text-right w-20">Quick</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($statesBreakdown as $st)
                                @php
                                    $stateName = (string) $st->state;
                                    $stateCities = $citiesByState->get($stateName, collect());
                                    $isIndiaCountry = !empty($selectedCountry) && str_contains(strtolower($selectedCountry), 'india');
                                    $stateShare = $countryTotalSessions > 0 ? round(($st->count / $countryTotalSessions) * 100, 1) : 0;
                                    $stateBarWidth = max(4, (int) round(($st->count / $maxStateVisits) * 100));
                                    $isStateChecked = in_array($stateName, $selectedStates, true);
                                    $singleStateParams = collect(request()->query())->except(['city', 'cities', 'state', 'states', 'page'])->all();
                                    $singleStateParams['states'] = [$stateName];
                                    if (!empty($selectedCountry)) {
                                        $singleStateParams['country'] = $selectedCountry;
                                    }
                                @endphp
                                <!-- Parent State Row -->
                                <tr x-show="matchesState(@js($stateName))"
                                    :class="checkedStates.includes(@js($stateName)) ? 'bg-amber-50/90' : 'bg-white hover:bg-slate-50'"
                                    class="transition-colors font-semibold">
                                    <td class="py-1.5 pl-4 pr-2">
                                        <input type="checkbox"
                                               name="states[]"
                                               value="{{ $stateName }}"
                                               x-model="checkedStates"
                                               {{ $isStateChecked ? 'checked' : '' }}
                                               title="Select entire {{ $stateName }} state"
                                               class="h-3.5 w-3.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500 cursor-pointer">
                                    </td>
                                    <td class="py-1.5 px-2 text-slate-900 whitespace-nowrap">
                                        <button type="button"
                                                @click="toggleStateExpand(@js($stateName))"
                                                class="inline-flex items-center gap-1.5 text-left hover:text-amber-800 cursor-pointer group">
                                            <svg class="size-3.5 text-slate-400 group-hover:text-amber-700 transition-transform duration-150"
                                                 :class="(expandedStates.includes(@js($stateName)) || locationSearch.trim() !== '') ? 'rotate-90 text-amber-700' : ''"
                                                 fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                            </svg>
                                            <span>{{ $isIndiaCountry ? '🇮🇳' : '🗺️' }}</span>
                                            <span class="font-bold group-hover:underline">{{ $stateName }}</span>
                                        </button>
                                    </td>
                                    <td class="py-1.5 px-2 text-right font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                        {{ number_format($st->cities_count) }} {{ (int) $st->cities_count === 1 ? 'city' : 'cities' }}
                                    </td>
                                    <td class="py-1.5 px-2 text-right whitespace-nowrap">
                                        <span class="inline-block px-2 py-0.5 rounded bg-blue-50 text-blue-800 border border-blue-200/70 font-mono font-bold text-[11px]">
                                            {{ number_format($st->customers_count) }}
                                        </span>
                                    </td>
                                    <td class="py-1.5 px-2 text-right font-mono font-bold text-slate-900 whitespace-nowrap">
                                        {{ number_format($st->count) }}
                                    </td>
                                    <td class="py-1.5 px-3 hidden md:table-cell">
                                        <div class="flex items-center gap-2">
                                            <div class="flex-1 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                                <div class="h-1.5 rounded-full {{ $isIndiaCountry ? 'bg-amber-500' : 'bg-slate-700' }}" style="width: {{ $stateBarWidth }}%"></div>
                                            </div>
                                            <span class="text-[10px] font-mono text-slate-500 w-10 text-right">{{ $stateShare }}%</span>
                                        </div>
                                    </td>
                                    <td class="py-1.5 pl-2 pr-4 text-right whitespace-nowrap">
                                        <a href="{{ route('admin.analytics.journeys', $singleStateParams) }}#journeys-feed"
                                           title="Filter journeys for {{ $stateName }} only"
                                           class="inline-block text-[10px] font-semibold px-2 py-0.5 rounded border border-slate-200 bg-white hover:bg-slate-900 hover:text-white hover:border-slate-900 text-slate-600 transition-colors">
                                            Only &rarr;
                                        </a>
                                    </td>
                                </tr>

                                <!-- Nested City Rows for This State (Visible When State Expanded or Searched) -->
                                @foreach($stateCities as $loc)
                                    @php
                                        $cityShare = $countryTotalSessions > 0 ? round(($loc->count / $countryTotalSessions) * 100, 1) : 0;
                                        $isCityChecked = in_array($loc->city, $selectedCities, true);
                                        $singleCityParams = collect(request()->query())->except(['city', 'cities', 'state', 'states', 'page'])->all();
                                        $singleCityParams['cities'] = [$loc->city];
                                        if (!empty($selectedCountry)) {
                                            $singleCityParams['country'] = $selectedCountry;
                                        }
                                        $cityPinInfo = ($cityPinsMap ?? [])[$loc->city . '||' . $stateName] ?? null;
                                        $cityPrimaryPin = $cityPinInfo['primary_pin'] ?? '';
                                        $cityAllPins = $cityPinInfo['pins'] ?? [];
                                    @endphp
                                    <tr x-show="matchesCityRow(@js($stateName), @js((string) $loc->city))"
                                        x-cloak
                                        :class="checkedCities.includes(@js((string) $loc->city)) ? 'bg-amber-100/70' : 'bg-slate-50/70 hover:bg-amber-50/40'"
                                        class="transition-colors">
                                        <td class="py-1 pl-8 pr-2">
                                            <input type="checkbox"
                                                   id="city_chk_{{ $loop->parent->index }}_{{ $loop->index }}"
                                                   name="cities[]"
                                                   value="{{ $loc->city }}"
                                                   x-model="checkedCities"
                                                   {{ $isCityChecked ? 'checked' : '' }}
                                                   class="h-3.5 w-3.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500 cursor-pointer">
                                        </td>
                                        <td class="py-1 pl-6 pr-2 text-slate-800 whitespace-nowrap">
                                            <label for="city_chk_{{ $loop->parent->index }}_{{ $loop->index }}" class="cursor-pointer inline-flex items-center gap-1.5">
                                                <span class="text-slate-300">&lfloor;</span>
                                                <span>🏙️</span>
                                                <span class="font-semibold">{{ $loc->city }}</span>
                                            </label>
                                        </td>
                                        <td class="py-1 px-2 text-right text-[10px] text-slate-400 whitespace-nowrap">
                                            @if($cityPrimaryPin !== '')
                                                <span title="{{ $cityPinInfo['pin_source'] }}: {{ implode(', ', $cityAllPins) }}"
                                                      class="inline-block px-1.5 py-0.2 rounded bg-indigo-50 text-indigo-800 border border-indigo-200/80 font-mono font-semibold text-[10px]">
                                                    {{ $cityPrimaryPin }}@if(count($cityAllPins) > 1)+{{ count($cityAllPins) - 1 }}@endif
                                                </span>
                                            @else
                                                City
                                            @endif
                                        </td>
                                        <td class="py-1 px-2 text-right whitespace-nowrap">
                                            <span class="inline-block px-1.5 py-0.2 rounded bg-white text-blue-700 border border-blue-200 font-mono font-semibold text-[11px]">
                                                {{ number_format($loc->customers_count) }}
                                            </span>
                                        </td>
                                        <td class="py-1 px-2 text-right font-mono font-semibold text-slate-700 whitespace-nowrap">
                                            {{ number_format($loc->count) }}
                                        </td>
                                        <td class="py-1 px-3 hidden md:table-cell text-right text-[10px] font-mono text-slate-500">
                                            {{ $cityShare }}%
                                        </td>
                                        <td class="py-1 pl-2 pr-4 text-right whitespace-nowrap">
                                            <a href="{{ route('admin.analytics.journeys', $singleCityParams) }}#journeys-feed"
                                               title="Filter journeys for {{ $loc->city }} only"
                                               class="inline-block text-[10px] font-semibold px-2 py-0.5 rounded border border-slate-200 bg-white hover:bg-slate-900 hover:text-white hover:border-slate-900 text-slate-600 transition-colors">
                                                Only &rarr;
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="py-4 text-center text-slate-400 text-xs">
                    No state or city traffic data recorded for the selected filters yet.
                </div>
            @endif
        </form>
    </div>

    <!-- Live Customer Journeys Feed -->
    <div id="journeys-feed" class="rounded-xl border border-slate-200/80 bg-white shadow-xs overflow-hidden scroll-mt-6">
        <div class="p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 bg-slate-50/50">
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800 flex items-center gap-2">
                    <span>Live Visitor Journeys & Exploration Trails</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-slate-200 text-slate-800">
                        {{ number_format($journeys->total()) }} sessions
                    </span>
                </h3>
                <p class="text-[11px] text-slate-500">
                    Showing unique customer IDs, repeat vs new status, arrival channel, location, landing page, and chronological steps.
                </p>
            </div>
            <div class="text-xs font-semibold text-slate-500">
                Page {{ $journeys->currentPage() }} of {{ $journeys->lastPage() }}
            </div>
        </div>

        <!-- Active Location Filter Banner (if country, states, or cities selected) -->
        @if(!empty($selectedCountry) || !empty($selectedStates) || !empty($selectedCities))
            <div class="px-4 py-2.5 bg-amber-500/10 border-b border-amber-500/20 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-slate-700 font-medium flex items-center gap-1.5">
                        <svg class="size-4 text-amber-600" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                        </svg>
                        <span>Active Location Filter:</span>
                    </span>
                    @if(!empty($selectedCountry))
                        @php
                            $clearCountryParams = collect(request()->query())->except(['country', 'page'])->all();
                        @endphp
                        <a href="{{ route('admin.analytics.journeys', $clearCountryParams) }}#journeys-feed"
                           title="Remove country filter"
                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white hover:bg-rose-50 border border-amber-300 text-amber-950 font-bold shadow-2xs transition-colors">
                            <span>{{ str_contains(strtolower($selectedCountry), 'india') ? '🇮🇳' : '🌐' }}</span>
                            <span>{{ $selectedCountry }}</span>
                            <span class="text-slate-400 hover:text-rose-600 ml-0.5">&times;</span>
                        </a>
                    @endif
                    @foreach($selectedStates as $ss)
                        @php
                            $remainingStates = array_values(array_diff($selectedStates, [$ss]));
                            $removeStateParams = collect(request()->query())->except(['state', 'states', 'page'])->all();
                            if (!empty($remainingStates)) {
                                $removeStateParams['states'] = $remainingStates;
                            }
                        @endphp
                        <a href="{{ route('admin.analytics.journeys', $removeStateParams) }}#journeys-feed"
                           title="Remove {{ $ss }} state from filter"
                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-800 hover:bg-slate-900 text-white font-bold shadow-2xs transition-colors">
                            <span>🗺️ {{ $ss }}</span>
                            <span class="text-slate-300 hover:text-white ml-0.5">&times;</span>
                        </a>
                    @endforeach
                    @foreach($selectedCities as $sc)
                        @php
                            $remainingCities = array_values(array_diff($selectedCities, [$sc]));
                            $removeCityParams = collect(request()->query())->except(['city', 'cities', 'page'])->all();
                            if (!empty($remainingCities)) {
                                $removeCityParams['cities'] = $remainingCities;
                            }
                        @endphp
                        <a href="{{ route('admin.analytics.journeys', $removeCityParams) }}#journeys-feed"
                           title="Remove {{ $sc }} city from filter"
                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-600 hover:bg-amber-700 text-white font-bold shadow-2xs transition-colors">
                            <span>🏙️ {{ $sc }}</span>
                            <span class="text-amber-100 hover:text-white ml-0.5">&times;</span>
                        </a>
                    @endforeach
                    <span class="text-[11px] font-mono text-slate-600">
                        ({{ number_format($uniqueCustomers) }} customers &middot; {{ number_format($journeys->total()) }} sessions)
                    </span>
                </div>
                <a href="{{ route('admin.analytics.journeys', collect(request()->query())->except(['country', 'city', 'cities', 'state', 'states', 'page'])->all()) }}#journeys-feed"
                   class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 font-semibold text-xs transition-colors shadow-2xs">
                    <span>&times; Clear Location Filter</span>
                </a>
            </div>
        @endif

        <div class="divide-y divide-slate-100">
            @forelse($journeys as $session)
                @php
                    $durationTotal = $session->started_at && $session->last_activity_at
                        ? max(0, $session->last_activity_at->diffInSeconds($session->started_at))
                        : 0;

                    $platformStyles = [
                        'Google CPC' => 'bg-amber-50 text-amber-900 border-amber-300',
                        'Google Organic' => 'bg-emerald-50 text-emerald-800 border-emerald-300',
                        'Meta Ads' => 'bg-indigo-50 text-indigo-800 border-indigo-300',
                        'Instagram' => 'bg-pink-50 text-pink-700 border-pink-200',
                        'Facebook' => 'bg-blue-50 text-blue-700 border-blue-200',
                        'WhatsApp' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'Direct' => 'bg-slate-100 text-slate-700 border-slate-200',
                        'Referral' => 'bg-cyan-50 text-cyan-800 border-cyan-200',
                    ];
                @endphp
                <div class="p-5 hover:bg-slate-50/60 transition-colors space-y-3" x-data="{ expanded: false }">
                    <!-- Session Summary Bar -->
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                        <div class="flex items-center gap-2 flex-wrap">
                            <!-- Unique Customer ID Badge -->
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-mono font-bold bg-slate-900 text-amber-300 shadow-2xs"
                                  title="Unique Customer ID (assigned by Email & IP matching)">
                                <span>👤</span>
                                <span>{{ $session->customer_code ?: 'CUST-' . substr($session->visitor_uuid, 0, 8) }}</span>
                            </span>

                            <!-- New vs Repeat Visitor Badge -->
                            @if($session->is_repeat_visitor)
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-purple-100 text-purple-800 border border-purple-200">
                                    <span>🔄 Repeat Visitor</span>
                                    @if($session->visit_number > 1)
                                        <span class="text-[10px] font-normal">(Visit #{{ $session->visit_number }})</span>
                                    @endif
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    <span>✨ New Visitor</span>
                                </span>
                            @endif

                            <!-- Platform / Source Tag -->
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $platformStyles[$session->platform] ?? 'bg-slate-100 text-slate-700 border-slate-200' }}">
                                @if(str_contains($session->platform, 'Google'))
                                    <span>🔍</span>
                                @elseif(str_contains($session->platform, 'Meta'))
                                    <span>📢</span>
                                @elseif($session->platform === 'Instagram')
                                    <span>📸</span>
                                @elseif($session->platform === 'Facebook')
                                    <span>👥</span>
                                @elseif($session->platform === 'WhatsApp')
                                    <span>💬</span>
                                @else
                                    <span>🌐</span>
                                @endif
                                <span>{{ $session->platform }}</span>
                            </span>

                            <!-- Location Badge -->
                            @if($session->city || $session->country)
                                @php
                                    $rowLocParams = collect(request()->query())->except(['city', 'cities', 'page'])->all();
                                    $rowLocParams['country'] = $session->country;
                                    if (!empty($session->city)) {
                                        $rowLocParams['cities'] = [$session->city];
                                    }
                                @endphp
                                <a href="{{ route('admin.analytics.journeys', $rowLocParams) }}#journeys-feed"
                                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 hover:bg-amber-100 hover:text-amber-950 text-slate-700 border border-slate-200 transition-colors"
                                   title="Click to filter journeys for {{ $session->city ?: $session->country }}">
                                    <span>{{ str_contains(strtolower($session->country ?? ''), 'india') ? '🇮🇳' : '📍' }}</span>
                                    <span>{{ $session->city ? ($session->city . ($session->region ? ', ' . $session->region : '')) : ($session->region ?: $session->country) }}</span>
                                </a>
                            @endif

                            <!-- Device & OS Badge -->
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-600">
                                @if($session->device_type === 'mobile')
                                    <span>📱</span>
                                @elseif($session->device_type === 'tablet')
                                    <span>📟</span>
                                @else
                                    <span>💻</span>
                                @endif
                                <span>{{ ucfirst($session->device_type) }} &bull; {{ $session->browser ?? 'Browser' }}</span>
                            </span>

                            <!-- Customer Name / Phone / Email / IP if known -->
                            @if($session->customer?->name)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">
                                    🙋 {{ $session->customer->name }}
                                </span>
                            @endif

                            @if($session->customer?->phone)
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                    📞 {{ $session->customer->phone }}
                                </span>
                            @endif

                            @if($session->customer_email || $session->customer?->email)
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                                    ✉️ {{ $session->customer_email ?: $session->customer?->email }}
                                </span>
                            @endif

                            @if($session->ip_address)
                                <span class="font-mono text-[10px] text-slate-400">
                                    IP: {{ $session->ip_address }}
                                </span>
                            @endif

                            @if($session->utm_campaign)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200 font-mono">
                                    UTM: {{ $session->utm_campaign }}
                                </span>
                            @endif
                        </div>

                        <div class="flex items-center gap-2.5 text-[11px] text-slate-500 shrink-0">
                            <span>Started: <strong class="text-slate-700">{{ $session->started_at->format('M j, Y h:i A') }}</strong></span>
                            <span>&bull;</span>
                            <span>Pages: <strong class="text-slate-900 font-bold">{{ $session->page_views_count }}</strong></span>
                            @if($durationTotal > 0)
                                <span>&bull;</span>
                                <span>Active: <strong class="text-slate-700">{{ $durationTotal < 60 ? $durationTotal . 's' : round($durationTotal / 60, 1) . 'm' }}</strong></span>
                            @endif
                        </div>
                    </div>

                    <!-- Landing URL & Exploration Trail -->
                    <div class="space-y-2">
                        <!-- Step-by-Step Path Preview -->
                        <div class="flex items-center gap-2 overflow-x-auto py-1 scrollbar-thin">
                            @foreach($session->pageViews as $index => $pv)
                                <div class="inline-flex items-center gap-1.5 shrink-0 px-2.5 py-1 rounded-lg border text-xs {{ $index === 0 ? 'bg-amber-50/70 border-amber-200 text-amber-900 font-medium' : 'bg-white border-slate-200 text-slate-700' }}">
                                    <span class="w-4 h-4 rounded-full bg-slate-200 text-slate-700 text-[10px] font-bold flex items-center justify-center shrink-0">
                                        {{ $pv->step_number }}
                                    </span>
                                    <span class="truncate max-w-[200px]" title="{{ $pv->path }}">
                                        {{ $pv->page_title ?: $pv->path }}
                                    </span>
                                    @if($pv->duration_seconds)
                                        <span class="text-[10px] text-slate-400 font-mono">
                                            ({{ $pv->duration_seconds < 60 ? $pv->duration_seconds . 's' : round($pv->duration_seconds / 60, 1) . 'm' }})
                                        </span>
                                    @endif
                                </div>

                                @if(!$loop->last)
                                    <svg class="w-3.5 h-3.5 text-slate-300 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                @endif
                            @endforeach
                        </div>

                        <!-- Full Details Accordion Toggle -->
                        <div class="flex items-center justify-between text-[11px] pt-1">
                            <div class="text-slate-500 truncate max-w-xl">
                                Landing Page: <a href="{{ $session->landing_page }}" target="_blank" class="text-amber-700 hover:underline font-mono">{{ $session->landing_path }}</a>
                                @if($session->referrer_domain)
                                    &bull; Via: <strong class="text-slate-600">{{ $session->referrer_domain }}</strong>
                                @endif
                                @if($session->display_location !== 'Location Unknown')
                                    &bull; Location: <strong class="text-slate-600">{{ $session->display_location }}</strong>
                                @endif
                            </div>

                            <button type="button" @click="expanded = !expanded" class="text-amber-700 hover:underline font-semibold flex items-center gap-1">
                                <span x-text="expanded ? 'Hide Details' : 'View Full Trail Details'"></span>
                                <svg class="w-3.5 h-3.5 transition-transform" :class="expanded ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                        </div>

                        <!-- Expanded Full Journey Details -->
                        <div x-show="expanded" x-cloak class="mt-3 p-4 bg-slate-50 rounded-xl border border-slate-200/80 space-y-3">
                            <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Chronological Journey Trail:</h4>
                            <div class="space-y-2">
                                @foreach($session->pageViews as $pv)
                                    <div class="flex items-start justify-between gap-4 text-xs bg-white p-2.5 rounded-lg border border-slate-200/60 shadow-2xs">
                                        <div class="flex items-center gap-3">
                                            <span class="w-6 h-6 rounded-full bg-slate-900 text-white font-bold text-[11px] flex items-center justify-center shrink-0">
                                                {{ $pv->step_number }}
                                            </span>
                                            <div>
                                                <div class="font-semibold text-slate-900">{{ $pv->page_title ?: $pv->path }}</div>
                                                <a href="{{ $pv->url }}" target="_blank" class="text-[11px] text-amber-700 hover:underline font-mono truncate block max-w-md">
                                                    {{ $pv->path }}
                                                </a>
                                            </div>
                                        </div>
                                        <div class="text-right text-[11px] text-slate-500 shrink-0">
                                            <div>{{ $pv->created_at->format('h:i:s A') }}</div>
                                            @if($pv->duration_seconds)
                                                <div class="text-slate-400 font-mono">Stayed {{ $pv->duration_seconds }}s</div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-16 text-center text-slate-400 text-xs">
                    No customer journeys recorded for this filter. As visitors browse your storefront, their paths, customer IDs, and GA4 channels will appear here live!
                </div>
            @endforelse
        </div>

        @if($journeys->hasPages())
            <div class="p-4 border-t border-slate-200 bg-slate-50/50">
                {{ $journeys->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
