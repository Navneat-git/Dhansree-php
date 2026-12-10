<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OrderAddressType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderNote;
use App\Models\OrderStatusHistory;
use App\Models\Shipment;
use App\Models\StoreSettings;
use App\Services\Orders\OrderFulfillmentService;
use App\Services\Shipping\DelhiveryService;
use App\Services\Shipping\PdfLabelA4Imposer;
use App\Services\Shipping\ShiprocketService;
use App\Support\Commerce\IndianStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class AdminOrderWebController extends Controller
{
    public function __construct(
        protected OrderFulfillmentService $fulfillmentService,
        protected ShiprocketService $shiprocketService,
        protected DelhiveryService $delhiveryService,
    ) {}

    /**
     * Orders listing with search and filters.
     */
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $paymentStatus = $request->query('payment_status');
        $search = trim((string) $request->query('search', ''));
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $query = Order::query()
            ->with(['shippingAddress', 'payments', 'shipments', 'items'])
            ->latest('placed_at');

        if (!empty($status) && $status !== 'ALL') {
            $query->where('status', $status);
        }

        if (!empty($paymentStatus) && $paymentStatus !== 'ALL') {
            $query->where('payment_status', $paymentStatus);
        }

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        if (!empty($dateFrom)) {
            $query->where('placed_at', '>=', Carbon::parse($dateFrom)->startOfDay());
        }

        if (!empty($dateTo)) {
            $query->where('placed_at', '<=', Carbon::parse($dateTo)->endOfDay());
        }

        $orders = $query->paginate(20)->withQueryString();

        $counts = [
            'ALL' => Order::count(),
            'CONFIRMED' => Order::where('status', OrderStatus::CONFIRMED)->count(),
            'PROCESSING' => Order::where('status', OrderStatus::PROCESSING)->count(),
            'SHIPPED' => Order::where('status', OrderStatus::SHIPPED)->count(),
            'DELIVERED' => Order::where('status', OrderStatus::DELIVERED)->count(),
            'CANCELLED' => Order::where('status', OrderStatus::CANCELLED)->count(),
            'PENDING_PAYMENT' => Order::where('status', OrderStatus::PENDING_PAYMENT)->count(),
        ];

        return view('admin.orders.index', [
            'orders' => $orders,
            'counts' => $counts,
            'currentStatus' => $status ?? 'ALL',
            'currentPaymentStatus' => $paymentStatus ?? 'ALL',
            'search' => $search,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]);
    }

    /**
     * Show single order detail with fulfillment controls.
     */
    public function show(Order $order): View
    {
        $order->load([
            'items.product.images',
            'items.variant.product.images',
            'shippingAddress',
            'billingAddress',
            'payments',
            'shipments.items',
            'shipments.trackingEvents',
            'notes.authorAdminUser',
            'statusHistory.actorAdminUser',
        ]);

        $activeShipment = $order->shipments()
            ->where('active_order_id', $order->id)
            ->latest('id')
            ->first();

        // Automatically sync live tracking with courier if shipment has AWB and is not in final status
        if ($activeShipment && !empty($activeShipment->awb) && !in_array($activeShipment->status, [ShipmentStatus::DELIVERED, ShipmentStatus::CANCELLED, ShipmentStatus::RTO_DELIVERED], true)) {
            $lastSynced = $activeShipment->last_synced_at;
            if (!$lastSynced || $lastSynced->diffInMinutes(now()) >= 2) {
                try {
                    $this->fulfillmentService->syncShipmentTracking($activeShipment);
                    $activeShipment->refresh();
                    $order->refresh();
                } catch (Throwable $e) {
                    Log::warning("Auto tracking sync on order view failed: {$e->getMessage()}");
                }
            }
        }

        $availableCouriers = [];
        if (!$activeShipment && in_array($order->status, [OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)) {
            try {
                $store = StoreSettings::current();
                $originPin = (string) ($store->shipping_origin_postal_code ?? '302039');
                $destPin = (string) ($order->shippingAddress?->postal_code ?? '302001');
                $weightGrams = max(100, $order->shipping_weight_grams ?? 500);
                $isCod = $order->payment_method->value === 'COD';

                // 1. Delhivery Couriers (Direct Account - DHANSREE)
                if ($this->delhiveryService->isEnabled()) {
                    $delhiveryCouriers = $this->delhiveryService->checkServiceability(
                        pickupPincode: $originPin,
                        deliveryPincode: $destPin,
                        weightGrams: $weightGrams,
                        isCod: $isCod
                    );
                    $availableCouriers = array_merge($availableCouriers, $delhiveryCouriers);
                }

                // 2. Shiprocket Couriers (if enabled)
                if ($this->shiprocketService->isEnabled()) {
                    $srCouriers = $this->shiprocketService->checkServiceability(
                        pickupPincode: $originPin,
                        deliveryPincode: $destPin,
                        weightGrams: $weightGrams,
                        isCod: $isCod
                    );
                    $availableCouriers = array_merge($availableCouriers, $srCouriers);
                }
            } catch (Throwable $e) {
                Log::warning('Could not fetch couriers for order preview', ['error' => $e->getMessage()]);
            }
        }

        return view('admin.orders.show', [
            'order' => $order,
            'activeShipment' => $activeShipment,
            'availableCouriers' => $availableCouriers,
            'indianStates' => IndianStates::all(),
        ]);
    }

    /**
     * Update or create the shipping address on an order before booking courier pickup.
     */
    public function updateShippingAddress(Request $request, Order $order): RedirectResponse
    {
        $rawDigits = preg_replace('/\D+/', '', (string) $request->input('phone', '')) ?? '';
        if (strlen($rawDigits) === 11 && str_starts_with($rawDigits, '0')) {
            $rawDigits = substr($rawDigits, 1);
        } elseif (strlen($rawDigits) === 12 && str_starts_with($rawDigits, '91')) {
            $rawDigits = substr($rawDigits, 2);
        }
        $normalizedPhone = strlen($rawDigits) === 10 ? ('+91' . $rawDigits) : trim((string) $request->input('phone', ''));
        $request->merge(['phone' => $normalizedPhone]);

        $validated = $request->validate([
            'recipient_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^\+91[6-9][0-9]{9}$/'],
            'line1' => ['required', 'string', 'max:150'],
            'line2' => ['nullable', 'string', 'max:150'],
            'landmark' => ['nullable', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'state_code' => ['required', 'string', 'in:' . implode(',', array_keys(IndianStates::STATES))],
            'postal_code' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
        ], [
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number (starting with 6-9).',
            'postal_code.regex' => 'Enter a valid 6-digit Indian pincode.',
        ]);

        $stateName = IndianStates::getName($validated['state_code']) ?? $validated['state_code'];
        $admin = auth('admin')->user();

        DB::transaction(function () use ($order, $validated, $stateName, $admin): void {
            $previous = $order->shippingAddress()->first();

            OrderAddress::updateOrCreate(
                [
                    'order_id' => $order->id,
                    'type' => OrderAddressType::SHIPPING,
                ],
                [
                    'recipient_name' => trim($validated['recipient_name']),
                    'phone' => $validated['phone'],
                    'line1' => trim($validated['line1']),
                    'line2' => !empty(trim((string) ($validated['line2'] ?? ''))) ? trim((string) $validated['line2']) : null,
                    'landmark' => !empty(trim((string) ($validated['landmark'] ?? ''))) ? trim((string) $validated['landmark']) : null,
                    'city' => trim($validated['city']),
                    'state_code' => $validated['state_code'],
                    'state_name' => $stateName,
                    'postal_code' => $validated['postal_code'],
                    'country' => 'IN',
                ]
            );

            $prevSummary = $previous
                ? "{$previous->recipient_name}, {$previous->line1}, {$previous->city} - {$previous->postal_code} ({$previous->phone})"
                : 'None';
            $newSummary = trim($validated['recipient_name']) . ', ' . trim($validated['line1'])
                . (!empty(trim((string) ($validated['line2'] ?? ''))) ? ', ' . trim((string) $validated['line2']) : '')
                . (!empty(trim((string) ($validated['landmark'] ?? ''))) ? ', Landmark: ' . trim((string) $validated['landmark']) : '')
                . ', ' . trim($validated['city']) . ", {$stateName} - {$validated['postal_code']} ({$validated['phone']})";

            OrderNote::create([
                'order_id' => $order->id,
                'author_admin_user_id' => $admin?->id,
                'body' => "Shipping address updated.\nPrevious: {$prevSummary}\nUpdated: {$newSummary}",
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Shipping address updated! Courier booking & tracking now use the updated address.');
    }

    /**
     * Update order status manually.
     */
    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:' . implode(',', OrderStatus::values()),
            'note' => 'nullable|string|max:500',
        ]);

        $targetStatus = OrderStatus::from($validated['status']);
        $admin = auth('admin')->user();
        $adminId = $admin?->id;
        $note = $validated['note'] ?? "Status updated to {$targetStatus->value} by admin";

        try {
            if ($targetStatus === OrderStatus::CANCELLED) {
                $this->fulfillmentService->cancelOrder($order, $note, $adminId);
                return back()->with('success', "Order {$order->order_number} cancelled successfully and reservations released.");
            }

            if ($targetStatus === OrderStatus::DELIVERED) {
                $this->fulfillmentService->markDelivered($order, null, $adminId);
                return back()->with('success', "Order {$order->order_number} marked as DELIVERED.");
            }

            DB::transaction(function () use ($order, $targetStatus, $adminId, $note) {
                $prevStatus = $order->status;
                $order->update(['status' => $targetStatus]);

                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => $prevStatus,
                    'to_status' => $targetStatus,
                    'actor_type' => \App\Enums\OrderActorType::ADMIN,
                    'actor_admin_user_id' => $adminId,
                    'note' => $note,
                    'created_at' => now(),
                ]);
            });

            return back()->with('success', "Order status successfully updated to {$targetStatus->value}.");
        } catch (Throwable $e) {
            Log::error('Order status transition failed', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', "Failed to update status: {$e->getMessage()}");
        }
    }

    /**
     * Add staff note to order.
     */
    public function addNote(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'body' => 'required|string|max:1000',
        ]);

        $admin = auth('admin')->user();

        OrderNote::create([
            'order_id' => $order->id,
            'author_admin_user_id' => $admin?->id,
            'body' => trim($validated['body']),
            'created_at' => now(),
        ]);

        return back()->with('success', 'Staff note added to order.');
    }

    /**
     * Book courier and generate AWB via Delhivery or Shiprocket.
     */
    public function createShipment(Request $request, Order $order): RedirectResponse
    {
        $admin = auth('admin')->user();
        $courierId = $request->input('courier_id');
        $provider = $request->input('provider');

        try {
            $shipment = $this->fulfillmentService->createShipmentForOrder(
                $order,
                $courierId,
                $admin?->id,
                $provider
            );

            return back()->with('success', "Courier booked! AWB: {$shipment->awb} ({$shipment->courier_name}).");
        } catch (Throwable $e) {
            Log::error('Shipment booking failed', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', "Booking failed: {$e->getMessage()}");
        }
    }

    /**
     * Schedule or reschedule Delhivery pickup agent.
     */
    public function scheduleDelhiveryPickup(Request $request, Order $order, Shipment $shipment): RedirectResponse
    {
        $validated = $request->validate([
            'pickup_date' => 'nullable|date|after_or_equal:today',
            'pickup_time' => 'nullable|string',
        ]);

        try {
            $result = $this->fulfillmentService->scheduleDelhiveryPickup(
                $shipment,
                $validated['pickup_date'] ?? null,
                $validated['pickup_time'] ?? null,
                auth('admin')->id()
            );

            if ($result['success']) {
                return back()->with('success', "Delhivery pickup scheduled! Date: {$result['pickup_date']} at {$result['pickup_time']} (ID: {$result['pickup_id']}).");
            }

            return back()->with('error', "Delhivery pickup failed: {$result['message']}");
        } catch (Throwable $e) {
            return back()->with('error', "Pickup scheduling error: {$e->getMessage()}");
        }
    }

    /**
     * Manually synchronize live courier tracking status with Delhivery.
     */
    public function syncShipmentTracking(Order $order, Shipment $shipment): RedirectResponse
    {
        try {
            $result = $this->fulfillmentService->syncShipmentTracking($shipment);

            if ($result['success']) {
                return back()->with('success', $result['message']);
            }

            return back()->with('error', $result['message'] ?? 'Could not synchronize tracking status with courier.');
        } catch (Throwable $e) {
            Log::error('Shipment tracking sync failed', [
                'shipment' => $shipment->id,
                'awb' => $shipment->awb,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', "Tracking sync error: {$e->getMessage()}");
        }
    }

    /**
     * Download or view courier shipping label PDF.
     * Supports ?slot=top-left (default), top-right, bottom-left, bottom-right, or 4r.
     */
    public function downloadShippingLabel(Request $request, Order $order, Shipment $shipment): \Symfony\Component\HttpFoundation\Response
    {
        if ($shipment->provider === 'delhivery') {
            $slot = PdfLabelA4Imposer::normalizeSlot($request->query('slot'));
            $label = $this->delhiveryService->getShippingLabel($shipment->awb, '4R');
            if (!empty($label['pdf'])) {
                $pdfBytes = PdfLabelA4Imposer::placeOnA4Slot($label['pdf'], $slot);

                return response($pdfBytes, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => "inline; filename=\"delhivery-label-{$shipment->awb}-{$slot}.pdf\"",
                ]);
            }

            if (!empty($label['url'])) {
                return redirect()->away($label['url']);
            }

            return back()->with('error', 'Could not generate Delhivery shipping label. Please ensure the shipment is confirmed on Delhivery.');
        }

        if ($shipment->provider === 'shiprocket') {
            $labelUrl = $this->shiprocketService->generateLabel($shipment->provider_shipment_id);
            if ($labelUrl) {
                return redirect()->away($labelUrl);
            }
        }

        return back()->with('error', 'Shipping label not available for this courier provider.');
    }

    /**
     * Dispatch parcel and deduct inventory under locks.
     */
    public function dispatch(Order $order, Shipment $shipment): RedirectResponse
    {
        $admin = auth('admin')->user();

        try {
            $this->fulfillmentService->dispatchShipment($shipment, $admin?->id);

            return back()->with('success', "Order {$order->order_number} marked as SHIPPED. Inventory deducted.");
        } catch (Throwable $e) {
            Log::error('Dispatch shipment failed', [
                'shipment' => $shipment->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', "Dispatch failed: {$e->getMessage()}");
        }
    }

    /**
     * Fulfill order via local by-hand delivery.
     */
    public function createLocalDelivery(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_person' => 'required|string|max:100',
            'delivery_phone' => 'nullable|string|max:20',
            'note' => 'nullable|string|max:500',
            'delivery_action' => 'required|string|in:dispatch,deliver_now',
        ]);

        $admin = auth('admin')->user();
        $markDelivered = $validated['delivery_action'] === 'deliver_now';

        try {
            $shipment = $this->fulfillmentService->createLocalDeliveryShipment(
                order: $order,
                deliveryPerson: trim($validated['delivery_person']),
                deliveryPhone: !empty($validated['delivery_phone']) ? trim($validated['delivery_phone']) : null,
                note: !empty($validated['note']) ? trim($validated['note']) : null,
                adminUserId: $admin?->id,
                markDeliveredImmediately: $markDelivered
            );

            $msg = $markDelivered
                ? "Order {$order->order_number} marked as DELIVERED by hand ({$validated['delivery_person']})."
                : "Order {$order->order_number} marked as OUT FOR LOCAL DELIVERY by {$validated['delivery_person']}.";

            return back()->with('success', $msg);
        } catch (Throwable $e) {
            Log::error('Local delivery failed', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', "Local delivery failed: {$e->getMessage()}");
        }
    }

    /**
     * Cancel order with reason.
     */
    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:255',
        ]);

        $admin = auth('admin')->user();

        try {
            $this->fulfillmentService->cancelOrder($order, $validated['reason'], $admin?->id);

            return back()->with('success', "Order {$order->order_number} has been cancelled.");
        } catch (Throwable $e) {
            return back()->with('error', "Cancellation failed: {$e->getMessage()}");
        }
    }

    /**
     * Printable GST Tax Invoice.
     */
    public function invoice(Order $order): View
    {
        $order->load([
            'items.variant',
            'shippingAddress',
            'billingAddress',
            'payments',
        ]);

        // Auto-assign invoice number if absent
        if (empty($order->invoice_number)) {
            $invNum = 'INV-' . substr($order->order_number, 3);
            $order->update([
                'invoice_number' => $invNum,
                'invoice_issued_at' => now(),
            ]);
        }

        $store = StoreSettings::current();
        $placeOfSupplyState = IndianStates::getName($order->place_of_supply_state_code);
        $storeState = IndianStates::getName($store->state_code ?? '08');

        return view('admin.orders.invoice', [
            'order' => $order,
            'store' => $store,
            'placeOfSupplyState' => $placeOfSupplyState,
            'storeState' => $storeState,
        ]);
    }
}
