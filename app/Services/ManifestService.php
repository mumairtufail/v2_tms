<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Manifest;
use App\Models\ManifestDriver;
use App\Models\ManifestCarrier;
use App\Models\ManifestEquipment;
use App\Models\Order;
use App\Models\OrderStop;
use App\Models\Stop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ManifestService
{
    public function getManifests(int $companyId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Manifest::where('company_id', $companyId)
            ->with(['drivers', 'carriers', 'equipments', 'stops', 'orders' => fn ($q) => $q->where('orders.is_active', true)]);

        if (!empty($filters['search'])) {
            $query->where('code', 'like', '%' . $filters['search'] . '%');
        }
        
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest()->paginate($perPage);
    }

    public function createManifest(int $companyId, array $data): Manifest
    {
        return DB::transaction(function () use ($companyId, $data) {
            $data['company_id'] = $companyId;
            
            // Generate a temporary unique placeholder if code is missing, to satisfy unique constraint
            $isAutoCode = empty($data['code']);
            if ($isAutoCode) {
                 $data['code'] = 'TEMP-' . uniqid();
            }
            
            $manifest = Manifest::create($data);

            // Update with shortcode-based manifest code: {SC}-M-{zero-padded-id}
            // e.g. INVO-M-0013 — always unique because id is unique
            if ($isAutoCode) {
                $company = Company::find($companyId);
                $sc = strtoupper($company?->shortcode ?: Str::upper(Str::substr($company?->name ?? 'MAN', 0, 4)));
                $manifest->update([
                    'code' => $sc . '-M-' . str_pad($manifest->id, 4, '0', STR_PAD_LEFT),
                ]);
            }
            
            return $manifest;
        });
    }

    public function updateManifest(Manifest $manifest, array $data): Manifest
    {
        return DB::transaction(function () use ($manifest, $data) {
            // Update basic manifest fields
            $manifest->update($data);

            // Handle Cost Estimates — same writer the order screen uses, so both agree
            if (isset($data['cost_estimates'])) {
                $this->replaceCostEstimates($manifest, $data['cost_estimates']);
            }

            return $manifest;
        });
    }

    /**
     * Replace a manifest's cost estimates with the rows a screen submitted.
     *
     * A save must delete exactly the lines that screen was showing. Any shown line
     * that is not deleted gets written a second time.
     *
     * With $orderId (order screen): that order's own lines, plus the manifest-wide
     * ones when $includeShared says the screen was showing those too.
     *
     * Without it (manifest screen, which lists every line): everything, with each
     * row keeping the order it belongs to.
     */
    public function replaceCostEstimates(Manifest $manifest, array $rows, ?int $orderId = null, bool $includeShared = false): void
    {
        DB::transaction(function () use ($manifest, $rows, $orderId, $includeShared) {
            if ($orderId === null) {
                // A row may only name an order that already has lines on this manifest
                $known = $manifest->costEstimates()->whereNotNull('order_id')->pluck('order_id')
                    ->map(fn ($id) => (int) $id)->all();

                $groups = collect($rows)->groupBy(function ($row) use ($known) {
                    $id = (int) ($row['order_id'] ?? 0);

                    return in_array($id, $known, true) ? $id : 0;
                });

                $manifest->costEstimates()->delete();

                foreach ($groups as $groupOrderId => $groupRows) {
                    $this->createCostEstimates($manifest, $groupRows->all(), $groupOrderId ?: null);
                }

                return;
            }

            $manifest->costEstimates()
                ->where(function ($query) use ($orderId, $includeShared) {
                    $query->where('order_id', $orderId);

                    if ($includeShared) {
                        $query->orWhereNull('order_id');
                    }
                })
                ->delete();

            $this->createCostEstimates($manifest, $rows, $orderId);
        });

        $manifest->load('costEstimates');
    }

    /** True when no other order has a stop on this manifest. */
    public function carriesOnlyOrder(Manifest $manifest, int $orderId): bool
    {
        return OrderStop::where('manifest_id', $manifest->id)
            ->where('order_id', '!=', $orderId)
            ->doesntExist();
    }

    /** The cost lines the order screen shows, and may edit, on this manifest. */
    public function costEstimatesForOrder(Manifest $manifest, int $orderId): Collection
    {
        $includeShared = $this->carriesOnlyOrder($manifest, $orderId);

        return $manifest->costEstimates()->orderBy('id')->get()
            ->filter(fn ($line) => (int) $line->order_id === $orderId || ($includeShared && $line->order_id === null))
            ->values();
    }

    private function createCostEstimates(Manifest $manifest, array $rows, ?int $orderId): void
    {
        $freightSubtotal = $this->extractFreightSubtotal($rows);

        foreach ($rows as $estimate) {
            if (empty($estimate['type']) && empty($estimate['description'])) {
                continue;
            }

            $type = (string) ($estimate['type'] ?? 'Miscellaneous');
            $description = (string) ($estimate['description'] ?? '');
            $qty = (float) ($estimate['qty'] ?? 0);
            $rate = (float) ($estimate['rate'] ?? 0);

            if (strtolower($type) === 'fuel (surcharge)') {
                $percentage = max(0, min(100, $qty));

                $manifest->costEstimates()->create([
                    'order_id' => $orderId,
                    'type' => $type,
                    'description' => $description ?: "Fuel Surcharge ({$percentage}%)",
                    'qty' => $percentage,
                    'rate' => $freightSubtotal,
                    'est_cost' => round($freightSubtotal * ($percentage / 100), 2),
                ]);

                continue;
            }

            $estCost = round($qty * $rate, 2);
            if ($estCost <= 0 && $description === '') {
                continue;
            }

            $manifest->costEstimates()->create([
                'order_id' => $orderId,
                'type' => $type,
                'description' => $description,
                'qty' => $qty,
                'rate' => $rate,
                'est_cost' => $estCost,
            ]);
        }
    }

    /**
     * The customer quote lines to print on this manifest's rate confirmation.
     *
     * The document is the quote the customer sees, so it shows what the customer is
     * charged, never the carrier cost. An order split across manifests is counted by
     * the share of its stops that sit here, the same way financialSummary counts its
     * revenue.
     */
    public function quotedLines(Manifest $manifest): Collection
    {
        $manifest->loadMissing(['orderStops.order.stops', 'orderStops.order.quote.costs']);

        return $manifest->orderStops->pluck('order')->filter()->unique('id')->values()
            ->flatMap(function (Order $order) use ($manifest) {
                $stopsHere = $manifest->orderStops->where('order_id', $order->id)->count();
                $share = $stopsHere / max(1, $order->stops->count());
                $part = $share < 1 ? " ({$stopsHere} of {$order->stops->count()} legs)" : '';

                return ($order->quote?->costs ?? collect())
                    ->where('category', 'customer')
                    ->filter(fn ($line) => (float) $line->cost > 0)
                    ->map(fn ($line) => [
                        'description' => ($line->description ?: $line->type).$part,
                        'qty' => (float) $line->qty,
                        'rate' => (float) $line->rate,
                        'amount' => round((float) $line->cost * $share, 2),
                    ])
                    ->values();
            })
            ->values();
    }

    /** The currency the quote is in: the customer's, taken from the first order on the manifest. */
    public function quoteCurrency(Manifest $manifest): string
    {
        $manifest->loadMissing('orderStops.order.customer');

        return $manifest->orderStops->pluck('order.customer.currency')->filter()->first() ?: 'USD';
    }

    /**
     * Financial roll-up for a manifest.
     *
     * Revenue is the customer side of the linked orders; costs are this manifest's own
     * line items. Carrier costs entered on an order belong to that order and are not
     * counted here.
     *
     * An order can be split across several manifests, and a manifest can carry stops
     * from several orders, so nothing is counted whole on either side:
     *  - the order's customer revenue is counted by the share of the order's stops that
     *    sit on this manifest (4 of 10 stops => 40%);
     *  - this manifest's own cost estimates are split across its orders by how many of
     *    the manifest's stops belong to each, so two manifests never double count.
     */
    public function financialSummary(Manifest $manifest): array
    {
        $manifest->loadMissing([
            'costEstimates',
            'orderStops.order.customer',
            'orderStops.order.quote.costs',
            'orderStops.order.stops',
        ]);

        $manifestCost   = round((float) $manifest->costEstimates->sum('est_cost'), 2);
        $stopsOnManifest = $manifest->orderStops->count();

        $orders = $manifest->orderStops
            ->pluck('order')
            ->filter()
            ->unique('id')
            ->values()
            ->map(function ($order) use ($manifest, $stopsOnManifest) {
                $stopsHere  = $manifest->orderStops->where('order_id', $order->id)->count();
                $stopsTotal = $order->stops->count();

                // Share of the order that sits on this manifest
                $share = $stopsTotal > 0 ? $stopsHere / $stopsTotal : 0.0;
                // Share of the manifest's own trip that this order's stops make up -
                // what any unattributed, manifest-wide cost is split by.
                $tripShare = $stopsOnManifest > 0 ? $stopsHere / $stopsOnManifest : 0.0;

                // Only the customer side: carrier costs belong to the order, not to this manifest
                $revenueFull = (float) ($order->quote?->costs ?? collect())
                    ->where('category', 'customer')
                    ->sum('cost');

                return [
                    'id'                  => $order->id,
                    'number'              => $order->order_number,
                    'customer'            => $order->customer->name ?? null,
                    'stops_on_manifest'   => $stopsHere,
                    'stops_total'         => $stopsTotal,
                    'is_partial'          => $stopsHere < $stopsTotal,
                    'share'               => round($share, 4),
                    'revenue_full'        => round($revenueFull, 2),
                    'revenue_share'       => round($revenueFull * $share, 2),
                    'manifest_cost_share' => $this->costForOrderOnManifest($manifest, $order->id, $tripShare),
                ];
            });

        $revenue = round($orders->sum('revenue_share'), 2);

        return [
            'orders'        => $orders->all(),
            'revenue'       => $revenue,
            'manifest_cost' => $manifestCost,
            'costs'         => $manifestCost,
            'profit'        => round($revenue - $manifestCost, 2),
            'margin'        => $revenue > 0 ? round((($revenue - $manifestCost) / $revenue) * 100, 1) : null,
        ];
    }

    /**
     * One order's share of a manifest's carrier cost: everything entered specifically for
     * that order (its own order_id-scoped rows - what it actually typed, in full, never
     * diluted or clobbered by another order on the same trip) plus its stop-count share of
     * any manifest-wide cost nobody attributed to an order. Shared by financialSummary and
     * carrierCostForOrder so the manifest's own numbers and an order's own numbers always
     * agree.
     */
    private function costForOrderOnManifest(Manifest $manifest, int $orderId, float $tripShare): float
    {
        $own          = (float) $manifest->costEstimates->where('order_id', $orderId)->sum('est_cost');
        $unattributed = (float) $manifest->costEstimates->whereNull('order_id')->sum('est_cost');

        return round($own + ($unattributed * $tripShare), 2);
    }

    /**
     * What this order is charged for carrier cost, allocated from the manifests its stops
     * sit on. Carrier cost is entered on the manifest (that is what the rate confirmation
     * pays), so the order only ever reads its share back.
     *
     * A manifest's cost is split across the orders on it by stop count, so two orders
     * sharing one manifest never each carry the whole cost.
     */
    public function carrierCostForOrder(Order $order): array
    {
        $order->loadMissing('stops.manifest.costEstimates');

        $manifests = $order->stops->pluck('manifest')->filter()->unique('id')->values();

        // How many order stops each of those manifests carries in total, across all orders
        $stopsPerManifest = OrderStop::whereIn('manifest_id', $manifests->pluck('id'))
            ->selectRaw('manifest_id, COUNT(*) as total')
            ->groupBy('manifest_id')
            ->pluck('total', 'manifest_id');

        $rows = $manifests->map(function (Manifest $manifest) use ($order, $stopsPerManifest) {
            $stopsHere     = $order->stops->where('manifest_id', $manifest->id)->count();
            $stopsOnTrip   = (int) ($stopsPerManifest[$manifest->id] ?? 0);
            $share         = $stopsOnTrip > 0 ? $stopsHere / $stopsOnTrip : 0.0;
            $manifestCost  = (float) $manifest->costEstimates->sum('est_cost');

            return [
                'id'              => $manifest->id,
                'code'            => $manifest->code,
                'stops_here'      => $stopsHere,
                'stops_on_trip'   => $stopsOnTrip,
                'is_shared'       => $stopsHere < $stopsOnTrip,
                'share'           => round($share, 4),
                'manifest_cost'   => round($manifestCost, 2),
                // This order's own entry on the manifest, not a stop-count slice of
                // whatever another order on the same trip happened to type last -
                // see costForOrderOnManifest.
                'amount'          => $this->costForOrderOnManifest($manifest, $order->id, $share),
            ];
        })->sortBy('code')->values();

        return [
            'rows'  => $rows->all(),
            'total' => round($rows->sum('amount'), 2),
        ];
    }

    private function extractFreightSubtotal(array $estimates): float
    {
        return collect($estimates)
            ->filter(function ($estimate) {
                $t = strtolower((string) ($estimate['type'] ?? ''));
                return $t === 'freight' || $t === 'freight (per mile)';
            })
            ->sum(function ($estimate) {
                return (float) ($estimate['qty'] ?? 0) * (float) ($estimate['rate'] ?? 0);
            });
    }

    public function deleteManifest(Manifest $manifest): void
    {
        DB::transaction(function () use ($manifest) {
            $manifest->manifestDrivers()->delete();
            $manifest->manifestEquipment()->delete();
            // manifestCarriers relationship is belongsToMany, so detach
            $manifest->carriers()->detach();
            $manifest->stops()->delete();
            $manifest->delete();
        });
    }

    public function assignDriver(Manifest $manifest, int $driverId): void
    {
        ManifestDriver::firstOrCreate([
            'manifest_id' => $manifest->id,
            'driver_id' => $driverId
        ]);
    }

    public function removeDriver(Manifest $manifest, int $driverId): void
    {
        ManifestDriver::where('manifest_id', $manifest->id)
            ->where('driver_id', $driverId)
            ->delete();
    }

    public function assignCarrier(Manifest $manifest, int $carrierId): void
    {
        ManifestCarrier::firstOrCreate([
            'manifest_id' => $manifest->id,
            'carrier_id' => $carrierId
        ]);
    }

    public function removeCarrier(Manifest $manifest, int $carrierId): void
    {
        // Fetched and deleted one by one rather than a mass delete: a query
        // builder delete fires no model events, so the removal would never
        // reach the audit trail. The set is one manifest's carriers.
        ManifestCarrier::where('manifest_id', $manifest->id)
            ->where('carrier_id', $carrierId)
            ->get()
            ->each->delete();
    }

    public function assignEquipment(Manifest $manifest, int $equipmentId): void
    {
        ManifestEquipment::firstOrCreate([
            'manifest_id' => $manifest->id,
            'equipment_id' => $equipmentId,
        ]);

        \App\Models\Equipment::find($equipmentId)?->update(['status' => 'In Use']);
    }

    public function removeEquipment(Manifest $manifest, int $equipmentId): void
    {
        ManifestEquipment::where('manifest_id', $manifest->id)
            ->where('equipment_id', $equipmentId)
            ->get()
            ->each->delete();

        $stillAssigned = ManifestEquipment::where('equipment_id', $equipmentId)->exists();

        if (! $stillAssigned) {
            \App\Models\Equipment::find($equipmentId)?->update(['status' => 'Available']);
        }
    }

    public function addStop(Manifest $manifest, array $data): Stop
    {
        $data['manifest_id'] = $manifest->id;
        return Stop::create($data);
    }

    public function removeStop(int $stopId): void
    {
        Stop::destroy($stopId);
    }
}
