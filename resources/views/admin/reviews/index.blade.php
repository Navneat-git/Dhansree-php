@extends('layouts.admin')

@section('title', 'Product Reviews')

@section('content')
<div class="space-y-6" x-data="{
    moderateModalOpen: false,
    addModalOpen: false,
    importModalOpen: false,
    inviteModalOpen: false,
    addRating: 5,
    selectedReviewId: null,
    selectedAction: '',
    actionTitle: '',
    moderationNote: '',
    inviteForm: {
        product_id: '',
        customer_name: '',
        customer_phone: '',
        customer_email: '',
        variant_label: ''
    },
    inviteLoading: false,
    inviteError: '',
    inviteResult: null,
    copiedField: '',
    openModal(id, action, title) {
        this.selectedReviewId = id;
        this.selectedAction = action;
        this.actionTitle = title;
        this.moderationNote = '';
        this.moderateModalOpen = true;
    },
    openInviteModal() {
        this.inviteError = '';
        this.inviteResult = null;
        this.copiedField = '';
        this.inviteModalOpen = true;
    },
    async generateInvite() {
        if (!this.inviteForm.product_id) {
            this.inviteError = 'Please select a product first.';
            return;
        }
        this.inviteLoading = true;
        this.inviteError = '';
        try {
            const res = await fetch('{{ route('admin.reviews.invite') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                },
                body: JSON.stringify(this.inviteForm)
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                this.inviteError = data.message || 'Could not generate review link. Please check your inputs.';
            } else {
                this.inviteResult = data;
            }
        } catch (e) {
            this.inviteError = 'Network error while generating review link.';
        } finally {
            this.inviteLoading = false;
        }
    },
    get inviteWhatsappHref() {
        if (!this.inviteResult) return '#';
        let digits = (this.inviteForm.customer_phone || '').replace(/\D+/g, '');
        if (digits.length === 10) digits = '91' + digits;
        const encoded = encodeURIComponent(this.inviteResult.message || '');
        return digits ? ('https://wa.me/' + digits + '?text=' + encoded) : ('https://wa.me/?text=' + encoded);
    },
    async copyInviteText(text, fieldKey) {
        try {
            await navigator.clipboard.writeText(text);
            this.copiedField = fieldKey;
            setTimeout(() => { if (this.copiedField === fieldKey) this.copiedField = ''; }, 2500);
        } catch (e) {}
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Product Reviews</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Customer reviews &amp; ratings. Approved reviews appear immediately on storefront product pages.
            </p>
        </div>
        @if($canModerate)
            <div class="flex flex-wrap items-center gap-2.5 self-start sm:self-auto">
                <button
                    type="button"
                    @click="openInviteModal()"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-xs transition-colors"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                    <span>Send Review Link</span>
                </button>
                <a
                    href="{{ route('admin.reviews.template') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-semibold shadow-2xs transition-colors"
                >
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>Download Template (CSV)</span>
                </a>
                <button
                    type="button"
                    @click="importModalOpen = true"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-xs transition-colors"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span>Bulk Upload CSV</span>
                </button>
                <button
                    type="button"
                    @click="addModalOpen = true"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold shadow-xs transition-colors"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Add Customer Review</span>
                </button>
            </div>
        @endif
    </div>

    <!-- Validation Errors -->
    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            @foreach($errors->all() as $err)
                <p>{{ $err }}</p>
            @endforeach
        </div>
    @endif

    <!-- Flash Alerts -->
    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center gap-3">
            <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm flex items-center gap-3">
            <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if(session('import_errors') && is_array(session('import_errors')))
        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs space-y-1">
            <p class="font-bold">Some CSV rows could not be imported:</p>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach(array_slice(session('import_errors'), 0, 10) as $rowErr)
                    <li>{{ $rowErr }}</li>
                @endforeach
            </ul>
            @if(count(session('import_errors')) > 10)
                <p class="text-amber-800 font-medium pt-1">...and {{ count(session('import_errors')) - 10 }} more row errors.</p>
            @endif
        </div>
    @endif

    <!-- Moderation Stats Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs">
            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Reviews</div>
            <div class="text-2xl font-bold text-slate-900 mt-1">{{ number_format($stats['total']) }}</div>
        </div>
        <div class="p-4 rounded-xl bg-white border {{ $stats['pending'] > 0 ? 'border-amber-300 bg-amber-50/50' : 'border-slate-200/80' }} shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold {{ $stats['pending'] > 0 ? 'text-amber-800' : 'text-slate-500' }} uppercase tracking-wider">Waiting Review</span>
                @if($stats['pending'] > 0)
                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                @endif
            </div>
            <div class="text-2xl font-bold {{ $stats['pending'] > 0 ? 'text-amber-700' : 'text-slate-900' }} mt-1">
                {{ number_format($stats['pending']) }}
            </div>
        </div>
        <div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs">
            <div class="text-xs font-semibold text-emerald-700 uppercase tracking-wider">Published</div>
            <div class="text-2xl font-bold text-emerald-700 mt-1">{{ number_format($stats['approved']) }}</div>
        </div>
        <div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs">
            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Rejected / Hidden</div>
            <div class="text-2xl font-bold text-slate-700 mt-1">{{ number_format($stats['rejected'] + $stats['hidden']) }}</div>
        </div>
    </div>

    <!-- Filters & Search -->
    <form method="GET" action="{{ route('admin.reviews.index') }}" class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs space-y-3 sm:space-y-0 sm:flex sm:items-center sm:gap-3">
        <div class="flex-1">
            <label for="search" class="sr-only">Search</label>
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input
                    type="search"
                    id="search"
                    name="search"
                    value="{{ $filters['search'] ?? '' }}"
                    placeholder="Search by review text, product, reviewer or order..."
                    class="w-full pl-9 pr-4 py-2 text-sm bg-white border border-slate-300 rounded-lg text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 shadow-2xs"
                >
            </div>
        </div>

        <div class="w-full sm:w-44">
            <select name="status" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500 shadow-2xs">
                <option value="">All Statuses</option>
                <option value="PENDING" {{ ($filters['status'] ?? '') === 'PENDING' ? 'selected' : '' }}>Waiting for Review</option>
                <option value="APPROVED" {{ ($filters['status'] ?? '') === 'APPROVED' ? 'selected' : '' }}>Published</option>
                <option value="REJECTED" {{ ($filters['status'] ?? '') === 'REJECTED' ? 'selected' : '' }}>Rejected</option>
                <option value="HIDDEN" {{ ($filters['status'] ?? '') === 'HIDDEN' ? 'selected' : '' }}>Hidden</option>
            </select>
        </div>

        <div class="w-full sm:w-36">
            <select name="rating" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500 shadow-2xs">
                <option value="">All Ratings</option>
                <option value="5" {{ ($filters['rating'] ?? '') === '5' ? 'selected' : '' }}>★ 5 Stars</option>
                <option value="4" {{ ($filters['rating'] ?? '') === '4' ? 'selected' : '' }}>★ 4 Stars</option>
                <option value="3" {{ ($filters['rating'] ?? '') === '3' ? 'selected' : '' }}>★ 3 Stars</option>
                <option value="2" {{ ($filters['rating'] ?? '') === '2' ? 'selected' : '' }}>★ 2 Stars</option>
                <option value="1" {{ ($filters['rating'] ?? '') === '1' ? 'selected' : '' }}>★ 1 Star</option>
            </select>
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg transition-colors shadow-xs">
                Filter
            </button>
            @if(!empty($filters['search']) || !empty($filters['status']) || !empty($filters['rating']))
                <a href="{{ route('admin.reviews.index') }}" class="px-3 py-2 text-sm text-slate-500 hover:text-slate-800 font-medium transition-colors">
                    Reset
                </a>
            @endif
        </div>
    </form>

    <!-- Reviews Table -->
    <div class="rounded-xl bg-white border border-slate-200/80 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-700">
                <thead class="bg-slate-50 text-xs uppercase font-bold text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-4">Rating</th>
                        <th class="px-6 py-4">Review Content</th>
                        <th class="px-6 py-4">Product & Order</th>
                        <th class="px-6 py-4">Reviewer</th>
                        <th class="px-6 py-4">Status</th>
                        <th class="px-6 py-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($reviews as $review)
                        <tr class="hover:bg-slate-50/70 transition-colors {{ $review->status->value === 'PENDING' ? 'bg-amber-50/40' : '' }}">
                            <!-- Rating -->
                            <td class="px-6 py-4 whitespace-nowrap align-top">
                                <div class="flex items-center gap-1 text-amber-500">
                                    @for($i = 1; $i <= 5; $i++)
                                        <svg class="w-4 h-4 {{ $i <= $review->rating ? 'fill-amber-400 text-amber-400' : 'text-slate-300' }}" viewBox="0 0 20 20" fill="currentColor">
                                            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                        </svg>
                                    @endfor
                                    <span class="ml-1 text-xs font-semibold text-slate-700">({{ $review->rating }}/5)</span>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-1">
                                    {{ $review->created_at->format('d M Y, h:i A') }}
                                </div>
                            </td>

                            <!-- Review Content -->
                            <td class="px-6 py-4 align-top max-w-md">
                                @if($review->title)
                                    <div class="font-bold text-slate-900 text-sm mb-1">
                                        {{ $review->title }}
                                    </div>
                                @endif
                                <p class="text-slate-700 text-xs leading-relaxed whitespace-pre-line">
                                    {{ $review->body }}
                                </p>
                                @if($review->moderation_note)
                                    <div class="mt-2 text-[11px] p-2 rounded-lg bg-slate-50 border border-slate-200 text-slate-600">
                                        <span class="font-bold text-slate-800">Internal Note:</span> {{ $review->moderation_note }}
                                        @if($review->moderatedByAdminUser)
                                            <span class="text-slate-500">({{ $review->moderatedByAdminUser->name }})</span>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <!-- Product & Order -->
                            <td class="px-6 py-4 align-top">
                                <div class="font-semibold text-slate-900 text-xs">
                                    {{ $review->product?->name ?? 'Product #' . $review->product_id }}
                                </div>
                                @php
                                    $variantDisplay = ($review->orderItem?->variant_title && $review->orderItem->variant_title !== 'Default')
                                        ? $review->orderItem->variant_title
                                        : ($review->variant_label ?? null);
                                @endphp
                                @if($variantDisplay)
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        Variant: {{ $variantDisplay }}
                                    </div>
                                @endif
                                <div class="mt-1">
                                    @if($review->order_id)
                                        <a href="{{ url('/admin/orders') }}?search={{ $review->order?->order_number }}" class="text-[11px] font-mono text-amber-700 hover:underline">
                                            {{ $review->order?->order_number ?? '#' . $review->order_id }}
                                        </a>
                                    @elseif($review->review_invite_id)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-medium">
                                            Via Review Link
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-medium">
                                            Direct / Offline Feedback
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <!-- Reviewer -->
                            <td class="px-6 py-4 align-top whitespace-nowrap">
                                <div class="text-xs font-semibold text-slate-900">
                                    {{ $review->reviewer_name ?: ($review->customer?->name ?? 'Customer') }}
                                </div>
                                @if($review->reviewer_email || $review->customer?->email)
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        {{ $review->reviewer_email ?: $review->customer?->email }}
                                    </div>
                                @endif
                                @if($review->order_item_id || $review->is_verified_purchase)
                                    <div class="text-[11px] text-emerald-700 font-medium flex items-center gap-1 mt-0.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Verified Buyer
                                    </div>
                                @else
                                    <div class="text-[11px] text-slate-500 mt-0.5">Customer Feedback</div>
                                @endif
                            </td>

                            <!-- Status -->
                            <td class="px-6 py-4 align-top whitespace-nowrap">
                                @if($review->status->value === 'APPROVED')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Published
                                    </span>
                                @elseif($review->status->value === 'PENDING')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Waiting Review
                                    </span>
                                @elseif($review->status->value === 'REJECTED')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                        Rejected
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        Hidden
                                    </span>
                                @endif

                                @if($review->published_at)
                                    <div class="text-[10px] text-slate-400 mt-1">
                                        Pub: {{ $review->published_at->format('d M, H:i') }}
                                    </div>
                                @endif
                            </td>

                            <!-- Actions -->
                            <td class="px-6 py-4 align-top text-right whitespace-nowrap">
                                @if($canModerate)
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if($review->status->value !== 'APPROVED')
                                            <button
                                                type="button"
                                                @click="openModal({{ $review->id }}, 'APPROVE', 'Approve & Publish Review #{{ $review->id }}')"
                                                class="px-2.5 py-1 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-300 hover:bg-emerald-100 rounded-lg transition-colors shadow-2xs"
                                                title="Approve and make public on storefront"
                                            >
                                                Approve
                                            </button>
                                        @endif

                                        @if($review->status->value !== 'REJECTED')
                                            <button
                                                type="button"
                                                @click="openModal({{ $review->id }}, 'REJECT', 'Reject Review #{{ $review->id }}')"
                                                class="px-2.5 py-1 text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-300 hover:bg-rose-100 rounded-lg transition-colors shadow-2xs"
                                                title="Reject review"
                                            >
                                                Reject
                                            </button>
                                        @endif

                                        @if($review->status->value === 'APPROVED')
                                            <button
                                                type="button"
                                                @click="openModal({{ $review->id }}, 'HIDE', 'Hide Review #{{ $review->id }} from Storefront')"
                                                class="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg transition-colors shadow-2xs"
                                                title="Hide review"
                                            >
                                                Hide
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">Read only</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-400">
                                <svg class="w-10 h-10 mx-auto text-slate-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.562.562 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.562.562 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5Z"/></svg>
                                No reviews match the selected filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($paginator->hasPages())
            <div class="p-4 border-t border-slate-200 bg-slate-50">
                {{ $paginator->links() }}
            </div>
        @endif
    </div>

    <!-- Moderation Modal -->
    <div
        x-show="moderateModalOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/75 flex items-center justify-center p-4"
    >
        <div
            @click.away="moderateModalOpen = false"
            class="w-full max-w-md bg-white border border-slate-200 rounded-2xl p-6 shadow-2xl space-y-4"
        >
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-lg font-bold text-slate-900" x-text="actionTitle"></h3>
                <button type="button" @click="moderateModalOpen = false" class="text-slate-400 hover:text-slate-700">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form :action="'/admin/reviews/' + selectedReviewId + '/moderate'" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="action" :value="selectedAction">

                <div>
                    <label for="note" class="block text-xs font-semibold text-slate-700 mb-1">
                        Internal Moderator Note (Optional)
                    </label>
                    <textarea
                        id="note"
                        name="note"
                        x-model="moderationNote"
                        rows="3"
                        placeholder="e.g. Verified quality feedback, or Spurious abuse content..."
                        class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg text-slate-900 placeholder-slate-400 focus:outline-none focus:border-amber-500 shadow-2xs"
                    ></textarea>
                    <p class="text-[11px] text-slate-500 mt-1">This note is visible only to internal staff.</p>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <button
                        type="button"
                        @click="moderateModalOpen = false"
                        class="px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 bg-white border border-slate-300 rounded-lg transition-colors shadow-2xs"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-4 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg transition-colors shadow-xs"
                    >
                        Confirm Decision
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if($canModerate)
        <!-- Add Customer Review Modal -->
        <div
            x-show="addModalOpen"
            x-cloak
            class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/75 flex items-center justify-center p-4"
        >
            <div
                @click.away="addModalOpen = false"
                class="w-full max-w-lg bg-white border border-slate-200 rounded-2xl p-6 shadow-2xl space-y-4"
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Add Customer Review</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Publish genuine customer feedback received via WhatsApp, Instagram, phone, or offline sales.</p>
                    </div>
                    <button type="button" @click="addModalOpen = false" class="text-slate-400 hover:text-slate-700">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form action="{{ route('admin.reviews.store') }}" method="POST" class="space-y-4">
                    @csrf

                    <div>
                        <label for="add_product_id" class="block text-xs font-semibold text-slate-700 mb-1">Product *</label>
                        <select id="add_product_id" name="product_id" required class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500">
                            <option value="">Select a product...</option>
                            @foreach($products ?? [] as $prod)
                                <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="add_reviewer_name" class="block text-xs font-semibold text-slate-700 mb-1">Customer Name *</label>
                            <input type="text" id="add_reviewer_name" name="reviewer_name" required maxlength="100"
                                   placeholder="e.g. Priya S."
                                   class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500">
                        </div>
                        <div>
                            <label for="add_variant_label" class="block text-xs font-semibold text-slate-700 mb-1">Color / Size (Optional)</label>
                            <input type="text" id="add_variant_label" name="variant_label" maxlength="120"
                                   placeholder="e.g. Yellow / L or Super Jumbo"
                                   class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Rating (1 to 5 Stars) *</label>
                            <div class="flex items-center gap-1.5 pt-1">
                                <template x-for="star in [1, 2, 3, 4, 5]" :key="star">
                                    <button type="button" @click="addRating = star"
                                            class="text-2xl leading-none transition-transform hover:scale-110"
                                            :class="star <= addRating ? 'text-amber-400' : 'text-slate-300'">★</button>
                                </template>
                                <input type="hidden" name="rating" :value="addRating">
                                <span class="text-xs font-semibold text-slate-600 ml-2" x-text="addRating + ' / 5'"></span>
                            </div>
                        </div>
                        <div>
                            <label for="add_review_date" class="block text-xs font-semibold text-slate-700 mb-1">Review Date (Optional)</label>
                            <input type="date" id="add_review_date" name="review_date" max="{{ now()->format('Y-m-d') }}"
                                   class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500">
                            <p class="text-[10px] text-slate-400 mt-0.5">Leave blank for today's date.</p>
                        </div>
                    </div>

                    <div>
                        <label for="add_title" class="block text-xs font-semibold text-slate-700 mb-1">Review Headline (Optional)</label>
                        <input type="text" id="add_title" name="title" maxlength="80"
                               placeholder="e.g. Soft cotton & vibrant print!"
                               class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500">
                    </div>

                    <div>
                        <label for="add_body" class="block text-xs font-semibold text-slate-700 mb-1">Review Text (Min 10 characters) *</label>
                        <textarea id="add_body" name="body" rows="3" required minlength="10" maxlength="2000"
                                  placeholder="Enter customer's actual feedback..."
                                  class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-amber-500"></textarea>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-4 pt-1">
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="is_verified_purchase" value="1" checked class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                            <span>Mark as Verified Purchase</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="publish_immediately" value="1" checked class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                            <span>Publish immediately on website</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-100">
                        <button type="button" @click="addModalOpen = false" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 bg-white border border-slate-300 rounded-lg">
                            Cancel
                        </button>
                        <button type="submit" class="px-5 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg shadow-xs">
                            Save Review
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Bulk Upload Reviews CSV Modal -->
        <div
            x-show="importModalOpen"
            x-cloak
            class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/75 flex items-center justify-center p-4"
        >
            <div
                @click.away="importModalOpen = false"
                class="w-full max-w-lg bg-white border border-slate-200 rounded-2xl p-6 shadow-2xl space-y-4"
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Bulk Upload Customer Reviews (CSV)</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Upload offline, WhatsApp, Instagram, or phone call reviews in bulk.</p>
                    </div>
                    <button type="button" @click="importModalOpen = false" class="text-slate-400 hover:text-slate-700">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs text-slate-700 space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-slate-900">How it works:</span>
                        <a href="{{ route('admin.reviews.template') }}" class="text-amber-700 hover:text-amber-800 font-semibold underline">
                            Download Pre-Filled Template (.csv)
                        </a>
                    </div>
                    <ol class="list-decimal pl-4 space-y-1 text-[11px] text-slate-600">
                        <li>The downloaded CSV comes pre-filled with all active products (<code class="text-slate-800">product_id</code>, <code class="text-slate-800">product_name</code>, <code class="text-slate-800">product_slug</code>, <code class="text-slate-800">sku</code>).</li>
                        <li>Fill in <code class="text-slate-800">reviewer_name</code>, <code class="text-slate-800">rating</code> (1–5), and <code class="text-slate-800">review_body</code> (min 10 chars). Optionally fill <code class="text-slate-800">variant_label</code>, <code class="text-slate-800">review_title</code>, and <code class="text-slate-800">review_date</code> (e.g. <code class="text-slate-800">2026-08-15</code> or <code class="text-slate-800">15-08-2026</code>; blank defaults to today).</li>
                        <li>Leave unfilled product rows blank (they are skipped automatically). Duplicate rows are supported to add multiple reviews for one product.</li>
                    </ol>
                </div>

                <form action="{{ route('admin.reviews.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <div>
                        <label for="reviews_csv_file" class="block text-xs font-semibold text-slate-700 mb-1.5">Select Filled CSV File *</label>
                        <input
                            type="file"
                            id="reviews_csv_file"
                            name="file"
                            accept=".csv,text/csv"
                            required
                            class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-800 hover:file:bg-amber-100 border border-slate-300 rounded-lg p-1.5 bg-white"
                        >
                        <p class="text-[11px] text-slate-500 mt-1">Supports CSV files saved from Excel or Google Sheets (up to 5 MB).</p>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-4 pt-1">
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="default_verified_purchase" value="1" checked class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                            <span>Default Verified Purchase (if blank)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="default_publish_immediately" value="1" checked class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                            <span>Publish immediately</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-100">
                        <button type="button" @click="importModalOpen = false" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 bg-white border border-slate-300 rounded-lg">
                            Cancel
                        </button>
                        <button type="submit" class="px-5 py-2 text-xs font-semibold text-white bg-slate-900 hover:bg-slate-800 rounded-lg shadow-xs">
                            Upload &amp; Import Reviews
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Send Review Link Modal -->
        <div
            x-show="inviteModalOpen"
            x-cloak
            class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/75 flex items-center justify-center p-4"
        >
            <div
                @click.away="inviteModalOpen = false"
                class="w-full max-w-lg bg-white border border-slate-200 rounded-2xl p-6 shadow-2xl space-y-4"
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Send Customer Review Link</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Select the product and generate a direct review link + WhatsApp message. Customer can submit without logging in; you approve before publishing.</p>
                    </div>
                    <button type="button" @click="inviteModalOpen = false" class="text-slate-400 hover:text-slate-700">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <template x-if="inviteError">
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium" x-text="inviteError"></div>
                </template>

                <div class="space-y-3">
                    <div>
                        <label for="invite_product_id" class="block text-xs font-semibold text-slate-700 mb-1">Select Product *</label>
                        <select id="invite_product_id" x-model="inviteForm.product_id"
                                class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-emerald-600">
                            <option value="">Choose a product for the review...</option>
                            @foreach($products ?? [] as $prod)
                                <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="invite_customer_name" class="block text-xs font-semibold text-slate-700 mb-1">Customer Name (Optional)</label>
                            <input type="text" id="invite_customer_name" x-model="inviteForm.customer_name" maxlength="100"
                                   placeholder="e.g. Priya Sharma"
                                   class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-emerald-600">
                        </div>
                        <div>
                            <label for="invite_customer_phone" class="block text-xs font-semibold text-slate-700 mb-1">WhatsApp / Phone (Optional)</label>
                            <input type="text" id="invite_customer_phone" x-model="inviteForm.customer_phone" maxlength="30"
                                   placeholder="e.g. 9876543210"
                                   class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-emerald-600">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="invite_customer_email" class="block text-xs font-semibold text-slate-700 mb-1">Customer Email (Optional)</label>
                            <input type="email" id="invite_customer_email" x-model="inviteForm.customer_email" maxlength="191"
                                   placeholder="e.g. priya@example.com"
                                   class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-emerald-600">
                        </div>
                        <div>
                            <label for="invite_variant_label" class="block text-xs font-semibold text-slate-700 mb-1">Variant / Size (Optional)</label>
                            <input type="text" id="invite_variant_label" x-model="inviteForm.variant_label" maxlength="120"
                                   placeholder="e.g. Yellow / Size M"
                                   class="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-emerald-600">
                        </div>
                    </div>

                    <div class="pt-1 flex justify-end">
                        <button type="button"
                                @click="generateInvite()"
                                :disabled="inviteLoading"
                                class="px-4 py-2 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 rounded-lg shadow-xs transition-colors">
                            <span x-text="inviteLoading ? 'Generating...' : (inviteResult ? 'Generate New Link' : 'Generate Review Link & Message')"></span>
                        </button>
                    </div>
                </div>

                <!-- Generated Link & Shareable Message -->
                <template x-if="inviteResult">
                    <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200 space-y-3">
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-emerald-900 mb-1">Direct Review Link (No Login Required)</label>
                            <div class="flex items-center gap-2">
                                <input type="text" readonly :value="inviteResult.review_url"
                                       class="flex-1 px-3 py-1.5 text-xs font-mono bg-white border border-emerald-300 rounded-lg text-slate-800">
                                <button type="button"
                                        @click="copyInviteText(inviteResult.review_url, 'url')"
                                        class="px-3 py-1.5 text-xs font-semibold bg-white hover:bg-emerald-100 text-emerald-800 border border-emerald-300 rounded-lg shrink-0">
                                    <span x-text="copiedField === 'url' ? 'Copied!' : 'Copy Link'"></span>
                                </button>
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-emerald-900">Ready-to-Share Message</label>
                                <button type="button"
                                        @click="copyInviteText(inviteResult.message, 'msg')"
                                        class="text-[11px] font-semibold text-emerald-800 hover:underline">
                                    <span x-text="copiedField === 'msg' ? 'Message Copied!' : 'Copy Message'"></span>
                                </button>
                            </div>
                            <textarea x-model="inviteResult.message" rows="5"
                                      class="w-full px-3 py-2 text-xs bg-white border border-emerald-300 rounded-lg text-slate-800 focus:outline-none focus:border-emerald-600"></textarea>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <a :href="inviteWhatsappHref"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-xs transition-colors">
                                <span>Open in WhatsApp</span>
                                <span>→</span>
                            </a>
                            <button type="button"
                                    @click="inviteModalOpen = false"
                                    class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg">
                                Done
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    @endif
</div>
@endsection
