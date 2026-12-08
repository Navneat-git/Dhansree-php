<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Marketing\MetaConversionsApiService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class MetaTrackingController extends Controller
{
    public function __construct(
        protected MetaConversionsApiService $metaCapi
    ) {}

    /**
     * Receive non-Purchase storefront events from dhansreeTrack() and forward them
     * to Meta Conversions API with matching event_id for deduplication.
     */
    public function store(Request $request): Response
    {
        $validated = $request->validate([
            'event_name' => ['required', 'string', Rule::in(MetaConversionsApiService::ALLOWED_BROWSER_BRIDGE_EVENTS)],
            'event_id' => ['required', 'string', 'max:120'],
            'event_source_url' => ['nullable', 'string', 'max:1000'],
            'custom_data' => ['nullable', 'array'],
        ]);

        /** @var \App\Models\Customer|null $customer */
        $customer = Auth::guard('customer')->user();

        $this->metaCapi->sendBrowserBridgeEvent(
            eventName: $validated['event_name'],
            eventId: $validated['event_id'],
            eventSourceUrl: $validated['event_source_url'] ?? null,
            customData: $validated['custom_data'] ?? [],
            customer: $customer,
            request: $request
        );

        return response()->noContent();
    }
}
