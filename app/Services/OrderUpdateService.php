<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Manifest;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrderUpdateService
{
    public function update(Request $request, Company $company, Order $order, array $options = []): RedirectResponse
    {
        $portal = (bool) ($options['portal'] ?? false);
        $forceOrderType = $options['force_order_type'] ?? null;
        $redirectRoute = $options['redirect_route'] ?? 'v2.orders.edit';

        $ordersLog = \Log::channel('orders');
        $ordersLog->info('=== Order Update Started ===', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'user_id' => Auth::id(),
            'customer_id' => Auth::guard('customer')->user()?->customer_id,
            'portal' => $portal,
            'order_type' => $request->input('order_type'),
        ]);

        try {
            $stopsData = json_decode($request->input('stops', '[]'), true);
            $quoteData = json_decode($request->input('quote_data', '{}'), true);
            $saveAsDraft = $request->input('save_as_draft') === '1';
            $submissionMode = $request->input('submission_mode', 'new');

            $ordersLog->info('Parsed form data', [
                'stops_count' => count($stopsData ?? []),
                'has_quote_data' => !empty($quoteData),
                'save_as_draft' => $saveAsDraft,
                'submission_mode' => $submissionMode,
            ]);

            $validated = $request->validate([
                'order_type' => 'required|string',
                'ref_number' => 'nullable|string|max:255',
                'customer_po_number' => 'nullable|string|max:255',
                'container_number' => 'nullable|string|max:255',
                'special_instructions' => 'nullable|string',
            ]);

            if ($forceOrderType) {
                $validated['order_type'] = $forceOrderType;
            } elseif (! $portal && $order->isPortalCreated()) {
                // The customer started this one from the portal, where it is
                // always origin-to-destination. Staff editing it afterwards
                // must not be able to switch that away - enforced here, not
                // only in the form, so a direct POST can't bypass the lock.
                $validated['order_type'] = $order->order_type;
            }

            $topContainerNumber = trim((string) ($validated['container_number'] ?? ''));
            if (!empty($topContainerNumber) && is_array($stopsData)) {
                foreach ($stopsData as &$stopData) {
                    if (!isset($stopData['billing']) || !is_array($stopData['billing'])) {
                        $stopData['billing'] = [];
                    }
                    $stopData['billing']['container_number'] = $topContainerNumber;
                }
                unset($stopData);
            }

            // A customer at their credit limit cannot submit new work from the portal.
            // Drafts are still allowed, and staff may still submit on their behalf.
            if ($portal && !$saveAsDraft && app(CustomerCreditService::class)->isOverLimit($order->customer)) {
                $usage = app(CustomerCreditService::class)->usage($order->customer);

                \Log::channel('portal')->warning('Order submission blocked: credit limit reached', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer_id' => $order->customer_id,
                    'used' => $usage['used'],
                    'limit' => $usage['limit'],
                ]);

                return back()->withInput()->with('error', sprintf(
                    'This order cannot be submitted: the account has reached its credit limit ($%s of $%s used). It is saved as a draft — please contact us to continue.',
                    number_format($usage['used'], 2),
                    number_format($usage['limit'], 2),
                ));
            }

            $previousStatus = $order->status;
            // A booked order's price is agreed. It is changed by reverting to Quoted first.
            $quoteLocked = ! $portal && \App\Enums\OrderStatus::isPastBooking($previousStatus);
            // "Save changes" stores the order details and leaves quote and status alone
            $detailsOnly = ! $portal && $submissionMode === 'update' && ! $saveAsDraft && $previousStatus !== 'draft';

            if (! $portal && ! $saveAsDraft && ! $quoteLocked && ! $detailsOnly) {
                $this->assertWithinCreditLimit($order, $quoteData, $submissionMode);
            }

            // The customer's "require dimensions" setting was only checked in the
            // browser, and only on the staff quote path: the portal's Submit Order
            // and any direct request skipped it. Drafts stay exempt so work in
            // progress can always be saved.
            if (! $saveAsDraft) {
                $this->assertDimensionsPresent($order, $stopsData, $ordersLog);
                $this->assertDatesInOrder($validated['order_type'], $stopsData);
            }

            if ($portal) {
                $nextStatus = $saveAsDraft ? 'draft' : 'new';
            } else {
                $quoteHasContent = $this->quoteHasContent($quoteData);
                $nextStatus = 'new';
                if ($saveAsDraft) {
                    $nextStatus = 'draft';
                } elseif ($submissionMode === 'quote') {
                    $nextStatus = $quoteHasContent ? 'quoted' : 'no_quote';
                }
            }

            if ($detailsOnly) {
                $nextStatus = $previousStatus;
            }

            // Once booked, status is owned by the booking action and the driver app —
            // editing the order (details, quote, manifests) must not reset it.
            if (\App\Enums\OrderStatus::isPastBooking($order->status)) {
                $nextStatus = $order->status;
            }

            $previousManifestIds = $order->stops()->pluck('manifest_id')->filter()->unique()->values()->all();

            $order->update([
                'order_type' => $validated['order_type'] ?? $order->order_type,
                'ref_number' => $validated['ref_number'] ?? $order->ref_number,
                'customer_po_number' => $validated['customer_po_number'] ?? $order->customer_po_number,
                'container_number' => $validated['container_number'] ?? $order->container_number,
                'special_instructions' => $validated['special_instructions'] ?? $order->special_instructions,
                'status' => $nextStatus,
            ]);

            $ordersLog->info('Updated order basic fields', [
                'status' => $order->status,
                'ref_number' => $order->ref_number,
            ]);

            if (!empty($stopsData)) {
                $this->processStops($order, $stopsData, $ordersLog, $portal);
            }

            if (!$portal && !empty($quoteData) && !$quoteLocked && !$detailsOnly) {
                $this->processQuote($order, $quoteData, $ordersLog);
            }

            if ($quoteLocked || $detailsOnly) {
                // The figures stay as they are, but follow the order to a new manifest
                $this->moveCarrierCost($order, $previousManifestIds, $ordersLog);
            } elseif (!$portal && is_array($quoteData) && !empty($quoteData['carrier_rows'])) {
                $this->applyCarrierCostToManifest($order, $quoteData['carrier_rows'], $previousManifestIds, $ordersLog);
            }

            if (!$portal) {
                $this->saveContactBookEntries($request, $company, $ordersLog);
            }

            $ordersLog->info('=== Order Update Completed Successfully ===', [
                'order_id' => $order->id,
            ]);

            $this->dispatchOrderNotifications(
                $order->fresh(['customer', 'stops']),
                $company,
                $portal,
                $previousStatus,
                $saveAsDraft,
                $previousManifestIds,
            );

            $message = $saveAsDraft ? 'Order saved as draft.' : 'Order submitted successfully.';

            if ($portal && !$saveAsDraft) {
                return redirect()
                    ->route('portal.orders.show', ['company' => $company->slug, 'order' => $order->id])
                    ->with('success', $message);
            }

            $redirect = redirect()
                ->route($redirectRoute, ['company' => $company->slug, 'order' => $order->id])
                ->with('success', $message);

            // Staff are warned rather than blocked when the customer is at their limit
            if (!$portal && !$saveAsDraft && app(CustomerCreditService::class)->isOverLimit($order->customer)) {
                $usage = app(CustomerCreditService::class)->usage($order->customer);
                $redirect->with('warning', sprintf(
                    '%s has reached its credit limit ($%s of $%s used).',
                    $order->customer->name,
                    number_format($usage['used'], 2),
                    number_format($usage['limit'], 2),
                ));
            }

            return $redirect;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $ordersLog->warning('Order update validation failed', [
                'order_id' => $order->id,
                'errors' => $e->errors(),
            ]);

            return back()->withErrors($e->errors())->withInput();
        } catch (\Exception $e) {
            $ordersLog->error('Order update failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->with('error', 'Failed to update order: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Mirrors checkOrderBeforeSubmit() in the order form. Cube-priced stops do
     * not use dimensions, so they are skipped there and here.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function assertDimensionsPresent(Order $order, mixed $stopsData, $log): void
    {
        if (! $order->customer?->require_dimensions || ! is_array($stopsData)) {
            return;
        }

        $blank = fn ($value) => $value === null || $value === '' || ! is_numeric($value) || (float) $value <= 0;
        $messages = [];

        foreach (array_values($stopsData) as $index => $stop) {
            if (! is_array($stop) || ($stop['service_type'] ?? null) === 'cube') {
                continue;
            }

            foreach ((array) ($stop['commodities'] ?? []) as $commodity) {
                if (! is_array($commodity)) {
                    continue;
                }

                if ($blank($commodity['length'] ?? null) || $blank($commodity['width'] ?? null) || $blank($commodity['height'] ?? null)) {
                    $messages[] = 'Stop '.($index + 1).': This customer requires length, width and height on every commodity.';
                    break;
                }
            }
        }

        if ($messages !== []) {
            $log->warning('Order submission blocked: missing commodity dimensions', [
                'order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'stops' => $messages,
            ]);

            throw \Illuminate\Validation\ValidationException::withMessages(['stops' => $messages]);
        }
    }

    protected function saveContactBookEntries(Request $request, Company $company, $log): void
    {
        $entries = json_decode($request->input('contact_book_entries', '[]'), true);

        if (!is_array($entries) || count($entries) === 0) {
            return;
        }

        try {
            $saved = app(ContactBookService::class)->saveEntries($company->id, $entries);
            $log->info('Contact book entries saved', ['count' => $saved]);
        } catch (\Throwable $e) {
            $log->warning('Contact book save failed (order save unaffected)', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function processStops(Order $order, array $stopsData, $log, bool $portal = false): void
    {
        $log->info('Processing stops', ['count' => count($stopsData)]);

        $existingStopIds = $order->stops->pluck('id')->toArray();
        $processedStopIds = [];

        foreach ($stopsData as $index => $stopData) {
            $stopId = $stopData['id'] ?? null;

            $shipperReadyStartRaw = $stopData['shipper']['ready_start_at']
                ?? $stopData['shipper']['ready_start_at_picker']
                ?? $stopData['shipper']['ready_at']
                ?? null;
            $shipperReadyEndRaw = $stopData['shipper']['ready_end_at']
                ?? $stopData['shipper']['ready_end_at_picker']
                ?? $shipperReadyStartRaw;

            $consigneeRequestedStartRaw = $stopData['consignee']['requested_start_at']
                ?? $stopData['consignee']['requested_start_at_picker']
                ?? null;
            $consigneeRequestedEndRaw = $stopData['consignee']['requested_end_at']
                ?? $stopData['consignee']['requested_end_at_picker']
                ?? $stopData['consignee']['ready_at']
                ?? $consigneeRequestedStartRaw;

            $startTime = $this->parseOrderDateTime($shipperReadyStartRaw);
            if ($startTime === null) {
                $startTime = $this->parseOrderDateTime($stopData['shipper']['ready_at'] ?? null);
            }
            if ($startTime === null && !empty($stopData['shipper']['ready_date'])) {
                $legacyTime = !empty($stopData['shipper']['ready_time']) ? $stopData['shipper']['ready_time'] : '00:00';
                $startTime = $this->parseOrderDateTime($stopData['shipper']['ready_date'] . ' ' . $legacyTime);
            }

            $endTime = $this->parseOrderDateTime($consigneeRequestedEndRaw);
            if ($endTime === null) {
                $endTime = $this->parseOrderDateTime($stopData['consignee']['ready_at'] ?? null);
            }
            if ($endTime === null && !empty($stopData['consignee']['ready_date'])) {
                $legacyTime = !empty($stopData['consignee']['ready_time']) ? $stopData['consignee']['ready_time'] : '23:59';
                $endTime = $this->parseOrderDateTime($stopData['consignee']['ready_date'] . ' ' . $legacyTime);
            }

            $consigneePayload = $stopData['consignee'] ?? [];
            $consigneePayload['shipper_ready_start_at'] = $startTime ? $this->formatOrderDateTime($startTime) : ($consigneePayload['shipper_ready_start_at'] ?? '');
            $consigneePayload['shipper_ready_end_at'] = ($this->parseOrderDateTime($shipperReadyEndRaw) ? $this->formatOrderDateTime($this->parseOrderDateTime($shipperReadyEndRaw)) : ($consigneePayload['shipper_ready_end_at'] ?? ''));
            $consigneePayload['requested_start_at'] = ($this->parseOrderDateTime($consigneeRequestedStartRaw) ? $this->formatOrderDateTime($this->parseOrderDateTime($consigneeRequestedStartRaw)) : ($consigneePayload['requested_start_at'] ?? ''));
            $consigneePayload['requested_end_at'] = $endTime ? $this->formatOrderDateTime($endTime) : ($consigneePayload['requested_end_at'] ?? '');
            $consigneePayload['lat'] = $this->sanitizeCoordinate($consigneePayload['lat'] ?? null);
            $consigneePayload['lng'] = $this->sanitizeCoordinate($consigneePayload['lng'] ?? null);

            $manifestId = $portal ? null : (!empty($stopData['manifest_id']) ? $stopData['manifest_id'] : null);

            $stopFields = [
                'order_id' => $order->id,
                'stop_type' => 'mixed',
                'sequence_number' => $index + 1,
                'service_type' => $stopData['service_type'] ?? 'truckload',
                'measurement_type' => $stopData['measurements'] ?? 'in_lbs',
                'manifest_id' => $manifestId,
                'company_name' => $stopData['shipper']['company_name'] ?? '',
                'address_1' => $stopData['shipper']['address_1'] ?? '',
                'address_2' => $stopData['shipper']['address_2'] ?? '',
                'city' => $stopData['shipper']['city'] ?? '',
                'state' => $stopData['shipper']['state'] ?? '',
                'postal_code' => $stopData['shipper']['zip'] ?? '',
                'country' => $stopData['shipper']['country'] ?? 'US',
                'lat' => $this->sanitizeCoordinate($stopData['shipper']['lat'] ?? null),
                'lng' => $this->sanitizeCoordinate($stopData['shipper']['lng'] ?? null),
                'contact_name' => $stopData['shipper']['contact_name'] ?? '',
                'contact_phone' => $stopData['shipper']['phone'] ?? '',
                'contact_email' => $stopData['shipper']['email'] ?? '',
                'opening_time' => $stopData['shipper']['opening_time'] ?? null,
                'closing_time' => $stopData['shipper']['closing_time'] ?? null,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'is_appointment' => (bool) ($stopData['shipper']['appointment'] ?? false),
                'notes' => $stopData['shipper']['notes'] ?? '',
                'special_instructions' => $stopData['special_instructions'] ?? '',
                'consignee_data' => $consigneePayload,
                'billing_data' => $stopData['billing'] ?? [],
            ];

            if ($stopId && in_array($stopId, $existingStopIds)) {
                $stop = \App\Models\OrderStop::find($stopId);
                $stop->update($stopFields);
                $processedStopIds[] = $stopId;
                $log->info('Updated stop', ['stop_id' => $stopId, 'sequence' => $index + 1]);
            } else {
                $stop = \App\Models\OrderStop::create($stopFields);
                $processedStopIds[] = $stop->id;
                $log->info('Created stop', ['stop_id' => $stop->id, 'sequence' => $index + 1]);
            }

            $this->processCommodities($stop, $stopData['commodities'] ?? [], $log, $stopData['measurements'] ?? 'imperial');

            $accessorialIds = array_map('intval', $stopData['accessorials'] ?? []);
            $stop->accessorials()->sync($accessorialIds);
            $log->info('Synced accessorials', ['stop_id' => $stop->id, 'count' => count($accessorialIds)]);
        }

        $stopsToDelete = array_diff($existingStopIds, $processedStopIds);
        if (!empty($stopsToDelete)) {
            // Deleted through the model so each removal is audited; a mass
            // delete here would drop stops off an order with no trace.
            \App\Models\OrderStop::whereIn('id', $stopsToDelete)
                ->get()
                ->each->delete();
            $log->info('Deleted stops', ['count' => count($stopsToDelete)]);
        }
    }

    protected function processCommodities(\App\Models\OrderStop $stop, array $commoditiesData, $log, string $measurementType = 'imperial'): void
    {
        $stop->commodities()->delete();

        foreach ($commoditiesData as $comData) {
            $blankToNull = fn ($value) => ($value === '' || $value === null) ? null : $value;

            \App\Models\OrderStopCommodity::create([
                'order_stop_id' => $stop->id,
                'description' => $comData['description'] ?? '',
                'type' => $comData['type'] ?? 'skid',
                'quantity' => $comData['qty'] ?? 1,
                'pieces' => $blankToNull($comData['pcs'] ?? null) ?? 0,
                'weight' => $blankToNull($comData['weight'] ?? null) ?? 0,
                'length' => $blankToNull($comData['length'] ?? null),
                'width' => $blankToNull($comData['width'] ?? null),
                'height' => $blankToNull($comData['height'] ?? null),
                'linear_feet' => $blankToNull($comData['lf'] ?? null),
                'cube' => $blankToNull($comData['cube'] ?? null),
                'freight_class' => $comData['freight_class'] ?? null,
                'measurement_type' => $measurementType,
            ]);
        }

        $log->info('Recreated commodities', ['stop_id' => $stop->id, 'count' => count($commoditiesData)]);
    }

    protected function processQuote(Order $order, array $quoteData, $log): void
    {
        $quote = $order->quote ?? new \App\Models\OrderQuote(['order_id' => $order->id]);

        $quote->fill([
            // Missing keys must not abort the whole order save
            'service_id' => ($quoteData['service_id'] ?? null) ?: null,
            'delivery_start_date' => $this->parseQuoteDate($quoteData['delivery_start'] ?? null),
            'delivery_end_date' => $this->parseQuoteDate($quoteData['delivery_end'] ?? null),
        ]);
        $quote->save();

        $quote->costs()->delete();

        $calcFreightSubtotal = function (array $rows): float {
            return collect($rows)->reduce(function ($carry, $row) {
                $t = strtolower($row['type'] ?? '');
                if ($t === 'freight' || $t === 'freight (per mile)') {
                    return $carry + ((float) ($row['qty'] ?? 0)) * ((float) ($row['rate'] ?? 0));
                }

                return $carry;
            }, 0.0);
        };

        $customerFreightBase = $calcFreightSubtotal($quoteData['customer_rows'] ?? []);

        foreach ($quoteData['customer_rows'] ?? [] as $row) {
            $typeStr = strtolower($row['type'] ?? '');
            $isSurcharge = ($typeStr === 'fuel (surcharge)');
            $qty = (float) ($row['qty'] ?? 0);
            $rate = (float) ($row['rate'] ?? 0);

            $cost = $isSurcharge
                ? round($customerFreightBase * ($qty / 100), 2)
                : round($qty * $rate, 2);

            $quote->costs()->create([
                'category' => 'customer',
                'type' => $row['type'] ?? 'Freight',
                'description' => $row['description'] ?? '',
                'qty' => $qty,
                'rate' => $isSurcharge ? $customerFreightBase : $rate,
                'cost' => $cost,
                'percentage' => $isSurcharge ? $qty : null,
            ]);
        }

        // Carrier cost belongs to the manifest once there is one. Until then it is quoted on
        // the order, so it is kept here and moves across when a manifest is assigned.
        if ($order->stops()->whereNotNull('manifest_id')->doesntExist()) {
            $carrierFreightBase = $calcFreightSubtotal($quoteData['carrier_rows'] ?? []);

            foreach ($quoteData['carrier_rows'] ?? [] as $row) {
                $isSurcharge = strtolower($row['type'] ?? '') === 'fuel (surcharge)';
                $qty = (float) ($row['qty'] ?? 0);
                $rate = (float) ($row['rate'] ?? 0);
                $cost = $isSurcharge
                    ? round($carrierFreightBase * ($qty / 100), 2)
                    : round($qty * $rate, 2);

                if ($cost <= 0 && blank($row['description'] ?? null)) {
                    continue;
                }

                $quote->costs()->create([
                    'category' => 'carrier',
                    'type' => $row['type'] ?? 'Freight',
                    'description' => $row['description'] ?? '',
                    'qty' => $qty,
                    'rate' => $isSurcharge ? $carrierFreightBase : $rate,
                    'cost' => $cost,
                    'percentage' => $isSurcharge ? $qty : null,
                ]);
            }
        }

        $log->info('Processed quote', [
            'quote_id' => $quote->id,
            'service_id' => $quote->service_id,
            'customer_rows' => count($quoteData['customer_rows'] ?? []),
        ]);
    }

    /**
     * Carrier cost is stored on the manifest, never on the order. The order screen may only
     * edit it when every stop sits on the same manifest, so one figure can never be split
     * ambiguously across trips — with several manifests the order panel is read-only.
     */
    protected function applyCarrierCostToManifest(Order $order, array $carrierRows, array $previousManifestIds, $log): void
    {
        $manifestIds = $order->stops()->pluck('manifest_id')->filter()->unique()->values();

        if ($manifestIds->count() !== 1) {
            $log->info('Carrier cost not written: order does not sit on exactly one manifest', [
                'manifest_count' => $manifestIds->count(),
            ]);

            return;
        }

        $manifest = Manifest::find($manifestIds->first());

        if (! $manifest) {
            return;
        }

        $manifests = app(ManifestService::class);

        // The screen only showed the manifest-wide lines if the order was already
        // on this manifest, alone, when it was opened
        $showedShared = in_array($manifest->id, $previousManifestIds) && $manifests->carriesOnlyOrder($manifest, $order->id);

        $manifests->replaceCostEstimates($manifest, $carrierRows, $order->id, $showedShared);
        $this->dropCarrierCostFromOtherManifests($order, $previousManifestIds, $manifest->id);

        // It now lives on the manifest, so the order's copy is dropped rather than double counted
        $order->quote?->costs()->where('category', 'carrier')->delete();

        $log->info('Carrier cost written to manifest', [
            'manifest_id' => $manifest->id,
            'rows' => count($carrierRows),
        ]);
    }

    /** An order that has left a manifest must not leave its cost behind to be counted twice. */
    protected function dropCarrierCostFromOtherManifests(Order $order, array $previousManifestIds, int $currentManifestId): void
    {
        $stillOn = $order->stops()->pluck('manifest_id')->filter()->all();
        $left = array_diff($previousManifestIds, $stillOn, [$currentManifestId]);

        foreach (Manifest::whereIn('id', $left)->get() as $old) {
            $old->costEstimates()->where('order_id', $order->id)->get()->each->delete();
        }
    }

    /** Moves the saved carrier cost to the order's new manifest without changing any figure. */
    protected function moveCarrierCost(Order $order, array $previousManifestIds, $log): void
    {
        $manifestIds = $order->stops()->pluck('manifest_id')->filter()->unique()->values();

        if ($manifestIds->count() !== 1 || in_array($manifestIds->first(), $previousManifestIds)) {
            return;
        }

        $onOrder = $order->quote?->costs()->where('category', 'carrier')->get() ?? collect();

        $rows = $onOrder->map(fn ($cost) => [
            'type' => $cost->type,
            'description' => $cost->description,
            'qty' => $cost->qty,
            'rate' => $cost->rate,
        ]);

        if ($rows->isEmpty()) {
            $rows = \App\Models\Manifest::whereIn('id', $previousManifestIds)->get()
                ->flatMap(fn ($old) => $old->costEstimates()->where('order_id', $order->id)->get())
                ->map(fn ($line) => [
                    'type' => $line->type,
                    'description' => $line->description,
                    'qty' => $line->qty,
                    'rate' => $line->rate,
                ]);
        }

        if ($rows->isNotEmpty()) {
            $this->applyCarrierCostToManifest($order, $rows->values()->all(), $previousManifestIds, $log);
        }
    }

    /**
     * Publishing or raising a price must fit inside the customer's credit limit.
     * Lowering one is always allowed.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function assertWithinCreditLimit(Order $order, mixed $quoteData, string $submissionMode): void
    {
        $credit = app(CustomerCreditService::class);

        // Submitting a draft is taking on new work
        if ($order->status === 'draft' && $submissionMode !== 'quote' && $credit->isOverLimit($order->customer)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'credit' => sprintf('%s has reached its credit limit, so new orders cannot be submitted.', $order->customer->name),
            ]);
        }

        if (! is_array($quoteData) || empty($quoteData['customer_rows'])) {
            return;
        }

        $total = $this->customerQuoteTotal($quoteData['customer_rows']);
        $current = round((float) ($order->quote?->costs()->where('category', 'customer')->sum('cost') ?? 0), 2);

        if ($total <= 0 || ($order->status === 'quoted' && $total <= $current)) {
            return;
        }

        if ($message = $credit->exceededMessage($order, $total)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['credit' => $message]);
        }
    }

    protected function customerQuoteTotal(array $rows): float
    {
        $freight = collect($rows)
            ->filter(fn ($row) => in_array(strtolower($row['type'] ?? ''), ['freight', 'freight (per mile)'], true))
            ->sum(fn ($row) => (float) ($row['qty'] ?? 0) * (float) ($row['rate'] ?? 0));

        return round(collect($rows)->sum(function ($row) use ($freight) {
            $qty = (float) ($row['qty'] ?? 0);

            return strtolower($row['type'] ?? '') === 'fuel (surcharge)'
                ? round($freight * ($qty / 100), 2)
                : round($qty * (float) ($row['rate'] ?? 0), 2);
        }), 2);
    }

    /**
     * Mirrors validateAllDates() in the order form.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function assertDatesInOrder(string $orderType, mixed $stopsData): void
    {
        if (! is_array($stopsData)) {
            return;
        }

        $messages = [];
        $previousDelivery = null;

        foreach (array_values($stopsData) as $index => $stop) {
            $label = 'Stop '.($index + 1).': ';
            $readyStart = $this->parseOrderDateTime($stop['shipper']['ready_start_at'] ?? null);
            $readyEnd = $this->parseOrderDateTime($stop['shipper']['ready_end_at'] ?? null);
            $deliveryStart = $this->parseOrderDateTime($stop['consignee']['requested_start_at'] ?? null);
            $deliveryEnd = $this->parseOrderDateTime($stop['consignee']['requested_end_at'] ?? null);

            if ($readyStart && $readyEnd && $readyEnd < $readyStart) {
                $messages[] = $label.'Pickup end must be on or after the pickup start.';
            }
            if ($deliveryStart && $deliveryEnd && $deliveryEnd < $deliveryStart) {
                $messages[] = $label.'Delivery end must be on or after the delivery start.';
            }
            if ($readyStart && $deliveryStart && $deliveryStart < $readyStart) {
                $messages[] = $label.'Delivery start cannot be before the pickup start date.';
            }
            $deliveryWindowReversed = $deliveryStart && $deliveryEnd && $deliveryEnd < $deliveryStart;
            if (! $deliveryWindowReversed && $readyEnd && $deliveryEnd && $deliveryEnd < $readyEnd) {
                $messages[] = $label.'Delivery end cannot be before the pickup end date.';
            }
            // Shuttle loop legs are chained: the next one cannot start before this one arrives
            if ($orderType === 'sequence' && $previousDelivery && $readyStart && $readyStart < $previousDelivery) {
                $messages[] = $label.'Pickup cannot be before the previous leg is delivered.';
            }

            $previousDelivery = $deliveryStart ?? $deliveryEnd;
        }

        if ($messages !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['stops' => $messages]);
        }
    }

    protected function sanitizeCoordinate(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        return null;
    }

    protected function formatOrderDateTime($value): string
    {
        if (empty($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->format('m/d/y H:i');
        } catch (\Throwable $e) {
            return '';
        }
    }

    protected function parseOrderDateTime($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $formats = [
            'm/d/y H:i',
            'm/d/Y H:i',
            'Y-m-d H:i',
            'Y-m-d\TH:i',
            'Y-m-d H:i:s',
        ];

        foreach ($formats as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->format('Y-m-d H:i:s');
            } catch (\Throwable $e) {
                // Try next format.
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function parseQuoteDate($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $formats = [
            'Y-m-d',
            'Y-m-d\\TH:i',
            'Y-m-d H:i',
            'm/d/y H:i',
            'm/d/Y H:i',
        ];

        foreach ($formats as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->format('Y-m-d');
            } catch (\Throwable $e) {
                // Try next format.
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function quoteHasContent(array $quoteData): bool
    {
        foreach (['customer_rows', 'carrier_rows'] as $key) {
            foreach (($quoteData[$key] ?? []) as $row) {
                if (!empty($row['description']) || (!empty($row['cost']) && (float) $row['cost'] != 0.0)) {
                    return true;
                }
            }
        }

        return !empty($quoteData['service_id']) || !empty($quoteData['delivery_start']) || !empty($quoteData['delivery_end']);
    }

    protected function dispatchOrderNotifications(
        Order $order,
        Company $company,
        bool $portal,
        string $previousStatus,
        bool $saveAsDraft,
        array $previousManifestIds,
    ): void {
        $notifications = app(NotificationService::class);

        if ($portal && !$saveAsDraft && $previousStatus === 'draft') {
            $notifications->customerSubmittedOrder($order, $company);
        }

        if (!$portal && !$saveAsDraft && $order->status === 'quoted' && $previousStatus !== 'quoted') {
            // Customer notification is raised by OrderObserver on the status change
        }

        if ($portal) {
            return;
        }

        $previous = collect($previousManifestIds);
        $newManifestIds = $order->stops->pluck('manifest_id')->filter()->unique();

        foreach ($newManifestIds as $manifestId) {
            if ($previous->contains($manifestId)) {
                continue;
            }

            $manifest = Manifest::find($manifestId);
            if ($manifest) {
                $notifications->orderAssignedToManifest($order, $manifest, $company);
            }
        }
    }
}
