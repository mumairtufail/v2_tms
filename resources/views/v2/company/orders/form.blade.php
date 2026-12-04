@extends(($isPortal ?? false) ? 'portal.layouts.app' : 'v2.layouts.app')

@section('title', $order->exists ? "Edit Order #{$order->order_number}" : "New Order")

@section('content')
@php
    $isPortal = $isPortal ?? false;
    $ordersIndexRoute = $isPortal
        ? route('portal.orders.index', ['company' => $company->slug])
        : route('v2.orders.index', $company);
    // A portal order that has not been saved yet posts to store(), which
    // creates it on the first Save as Draft / Submit Order.
    $isUnsaved = ! $order->exists;
    $orderUpdateRoute = match (true) {
        $isPortal && $isUnsaved => route('portal.orders.store', ['company' => $company->slug]),
        $isPortal => route('portal.orders.update', ['company' => $company->slug, 'order' => $order->id]),
        default => route('v2.orders.update', ['company' => $company->slug, 'order' => $order->id]),
    };
@endphp
<script>
    window.googleMapsApiKey = @json(config('services.google.maps_api_key'));
</script>
<div class="space-y-5" x-data="orderForm()">
    {{-- 1. Breadcrumb --}}
    @if(!$isPortal)
    <x-v2-breadcrumb :items="[
        ['label' => 'Orders', 'url' => $ordersIndexRoute],
        ['label' => $order->exists ? 'Edit Order' : 'New Order']
    ]" />
    @endif

    {{-- 2. Page Header with Actions --}}
    @php
        $statusClasses = [
            'draft' => 'bg-gray-100 text-gray-700 border-gray-300',
            'new' => 'bg-blue-100 text-blue-700 border-blue-300',
            'no_quote' => 'bg-amber-100 text-amber-700 border-amber-300',
            'quoted' => 'bg-indigo-100 text-indigo-700 border-indigo-300',
            'booked' => 'bg-green-100 text-green-700 border-green-300',
            'warehousing' => 'bg-purple-100 text-purple-700 border-purple-300',
            'picked_up' => 'bg-teal-100 text-teal-700 border-teal-300',
            'in_transit' => 'bg-cyan-100 text-cyan-700 border-cyan-300',
            'delivered' => 'bg-emerald-100 text-emerald-700 border-emerald-300',
            'cancelled' => 'bg-red-100 text-red-700 border-red-300',
        ];
        $statusClass = $statusClasses[$order->status] ?? 'bg-gray-100 text-gray-700 border-gray-300';
        $statusLabel = \App\Enums\OrderStatus::tryFrom((string) $order->status)?->label() ?? ucfirst(str_replace('_', ' ', $order->status));
        $canChangeBooking = !$isPortal && auth()->user()->hasPermission('orders', 'update');
        $quoteLocked = !$isPortal && \App\Enums\OrderStatus::isPastBooking($order->status);
    @endphp
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ $ordersIndexRoute }}" title="Back to orders" class="p-1.5 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </a>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-bold text-gray-900 dark:text-white">
                        {{ $order->exists ? 'Order #' . $order->order_number : 'New Order' }}
                    </h1>
                    @if($isUnsaved)
                        <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full border bg-gray-50 text-gray-500 border-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:border-gray-700">Not saved yet</span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full border {{ $statusClass }}">{{ $statusLabel }}</span>
                    @endif
                </div>
                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400 truncate">
                    @if($isPortal)
                        Origin-to-destination shipment for {{ $customer->name ?? $order->customer->name ?? 'your account' }}
                    @elseif($order->customer)
                        <a href="{{ route('v2.customers.edit', ['company' => $company->slug, 'customer' => $order->customer->id]) }}" class="font-medium text-gray-700 dark:text-gray-300 hover:text-primary-600 hover:underline">{{ $order->customer->name }}</a>
                    @else
                        No customer assigned
                    @endif
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            {{-- Outside the order form: the control posts its own form --}}
            @if(! $isPortal && $order->exists)
                <x-active-toggle type="orders" :record="$order" />
            @endif
            @unless($isPortal)
                <x-secondary-button type="button" title="View activity log"
                    @click="$dispatch('open-order-logs', { id: {{ $order->id }}, number: {{ json_encode($order->order_number) }} })">
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Activity
                </x-secondary-button>
            @endunless
            @if($canChangeBooking && $order->status === 'quoted')
                <form method="POST" action="{{ route('v2.orders.book', ['company' => $company->slug, 'order' => $order->id]) }}"
                    @submit="if (unsaved && !confirm('This order has unsaved changes. Booking now will discard them. Continue?')) $event.preventDefault()">
                    @csrf
                    <x-secondary-button type="submit">Mark as Booked</x-secondary-button>
                </form>
            @elseif($canChangeBooking && $order->status === 'booked')
                <form method="POST" action="{{ route('v2.orders.unbook', ['company' => $company->slug, 'order' => $order->id]) }}">
                    @csrf
                    <x-secondary-button type="submit">Revert to Quoted</x-secondary-button>
                </form>
            @endif
            <x-secondary-button x-show="isDraftOrder()" @click="saveDraft()" type="button">
                <span x-show="saving" class="mr-2">
                    <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                </span>
                Save as Draft
            </x-secondary-button>
            @unless($isPortal)
                <x-secondary-button x-show="!isDraftOrder()" @click="saveChanges()" type="button">Save changes</x-secondary-button>
            @endunless
            <x-primary-button @click="primaryAction()" type="button">
                <span x-text="isPortal ? 'Submit Order' : (isDraftOrder() ? 'Save & Submit' : (orderStatus === 'new' ? 'Submit to Quote' : '{{ $quoteLocked ? 'Update Manifest' : 'Update Quote / Manifest' }}'))"></span>
            </x-primary-button>
        </div>
    </div>

    @unless($isPortal)
        @include('v2.company.orders.partials.activity-log-panel')
    @endunless

    {{-- 4. Main Form --}}
    <form id="orderForm" action="{{ $orderUpdateRoute }}" method="POST" @submit.prevent @input="unsaved = true" @change="unsaved = true">
        @csrf
        @unless($isUnsaved)
            @method('PATCH')
        @endunless
        <input type="hidden" name="order_type" value="{{ $isPortal ? 'point_to_point' : $order->order_type }}">
        <input type="hidden" name="save_as_draft" x-bind:value="saving ? '1' : '0'">
        <input type="hidden" name="submission_mode" x-bind:value="submissionMode">
        <input type="hidden" name="stops" x-bind:value="JSON.stringify(stops)">
        <input type="hidden" name="quote_data" x-bind:value="JSON.stringify(quote)">
        <input type="hidden" name="contact_book_entries" value="[]">
        
        {{-- Validation error banner --}}
        <div id="form-error-banner"
             x-show="formErrors.length > 0"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 -translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             class="mb-4 rounded-lg border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-900/20 p-4"
             style="display:none">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-red-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
                <div class="flex-1">
                    <p class="text-sm font-semibold text-red-700 dark:text-red-400">Please fix the following errors before submitting:</p>
                    <ul class="mt-1 space-y-0.5 list-disc list-inside">
                        <template x-for="err in formErrors" :key="err">
                            <li class="text-xs text-red-600 dark:text-red-400" x-text="err"></li>
                        </template>
                    </ul>
                </div>
                <button type="button" @click="formErrors = []" class="text-red-400 hover:text-red-600 dark:hover:text-red-300">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-5">
            {{-- Move Type & Order References --}}
            @php
                $refLabel = 'block text-[10px] font-medium text-gray-500 dark:text-gray-400 uppercase';
                $refInput = 'mt-1 block w-full py-1.5 text-sm border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 rounded-md placeholder:text-gray-400 focus:border-primary-500 focus:ring-primary-500';
                $orderTypes = [
                    'point_to_point'   => ['label' => 'Origin-to-Destination', 'desc' => '1 pickup / 1 drop'],
                    'single_shipper'   => ['label' => 'Multi-Destination',     'desc' => '1 origin / multi-drop'],
                    'single_consignee' => ['label' => 'Milk Run',              'desc' => 'Multi-pickup / 1 drop'],
                    'sequence'         => ['label' => 'Shuttle Loop',          'desc' => 'Sequential chained legs'],
                ];
            @endphp
            <div class="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 shadow-sm">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 border-b border-gray-100 dark:border-gray-800">
                    <span class="inline-flex items-center gap-2 text-xs font-semibold text-gray-700 dark:text-gray-300">
                        <span class="flex h-6 w-6 items-center justify-center rounded-md bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0"/></svg>
                        </span>
                        Order type
                    </span>

                    @if($isPortal)
                        <span class="inline-flex items-center h-8 px-3 rounded-md bg-primary-600 text-sm font-medium text-white">Origin-to-Destination</span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">Customer portal supports origin-to-destination orders only</span>
                    @elseif($order->isPortalCreated())
                        {{-- The customer started this order from the portal, where the type is
                             always origin-to-destination. Switching it here would silently change
                             what they asked for, so staff see the same locked badge the portal
                             shows rather than the radiogroup - enforced again server-side in
                             OrderUpdateService so this can't be bypassed by posting directly. --}}
                        <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-md bg-primary-600 text-sm font-medium text-white">
                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
                            Origin-to-Destination
                        </span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">Customer created this order; its type can't be changed</span>
                    @else
                        <div class="flex max-w-full overflow-x-auto gap-0.5 p-0.5 rounded-lg bg-gray-100 dark:bg-gray-800" role="radiogroup" aria-label="Order type">
                            @foreach($orderTypes as $typeKey => $typeData)
                                @php
                                    $isSelected = $order->order_type === $typeKey;
                                    $isLocked = !in_array($typeKey, ['sequence', 'point_to_point']);
                                @endphp
                                <label
                                    @if($isLocked)
                                        @click.prevent="window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'This strategy is currently under development.', type: 'info' }}))"
                                    @endif
                                    title="{{ $isLocked ? 'Coming soon' : $typeData['desc'] }}"
                                    class="inline-flex items-center gap-1.5 h-8 px-3 rounded-md text-sm whitespace-nowrap transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/40
                                    {{ $isSelected
                                        ? 'bg-primary-600 font-medium text-white shadow-sm'
                                        : ($isLocked ? 'text-gray-400 dark:text-gray-500 cursor-not-allowed' : 'text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white cursor-pointer') }}">
                                    {{-- form="order-type-switch" detaches this radio from #orderForm so it is never submitted; changing type reloads the page. --}}
                                    <input type="radio" form="order-type-switch" name="order_type_selector" value="{{ $typeKey }}" class="sr-only"
                                        {{ $isSelected ? 'checked' : '' }}
                                        {{ $isLocked ? 'disabled' : '' }}
                                        @if(!$isLocked)
                                            onchange="window.location.href='{{ route('v2.orders.edit', ['company' => $company->slug, 'order' => $order->id]) }}?type={{ $typeKey }}'"
                                        @endif>
                                    @if($isSelected)
                                        <span class="w-1.5 h-1.5 rounded-full bg-white"></span>
                                    @elseif($isLocked)
                                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
                                    @endif
                                    {{ $typeData['label'] }}
                                    @if($isLocked)
                                        <span class="text-[10px] font-medium uppercase text-gray-400 dark:text-gray-500">Soon</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $orderTypes[$order->order_type]['desc'] ?? '' }}</span>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-4">
                    <div>
                        <label class="{{ $refLabel }}">Reference Number</label>
                        <input type="text" name="ref_number" value="{{ old('ref_number', $order->ref_number) }}" class="{{ $refInput }}" placeholder="Internal / customer ref">
                    </div>
                    <div>
                        <label class="{{ $refLabel }}">Customer PO</label>
                        <input type="text" name="customer_po_number" value="{{ old('customer_po_number', $order->customer_po_number) }}" class="{{ $refInput }}" placeholder="PO number">
                    </div>
                    <div>
                        <label class="{{ $refLabel }}">Container Number</label>
                        <input type="text" name="container_number" x-model="topContainerNumber" @input="onTopContainerInput()" class="{{ $refInput }}" placeholder="e.g. MSCU1234567">
                    </div>
                    <div>
                        <label class="{{ $refLabel }}">Special Instructions</label>
                        <input type="text" name="special_instructions" value="{{ old('special_instructions', $order->special_instructions) }}" class="{{ $refInput }}" placeholder="Instructions for this order">
                    </div>
                </div>
            </div>

            {{-- Voyage Legs (Stops) Section --}}
            <div class="space-y-3">
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Legs</h3>
                    <span class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-[11px] font-medium text-gray-500 dark:text-gray-400" x-text="stops.length + (stops.length === 1 ? ' leg' : ' legs')"></span>
                </div>
                {{-- Stops Summary Table (Rose Rocket style) --}}
                <div class="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 shadow-sm overflow-hidden">
                    <table class="w-full text-xs">
                        <thead class="bg-gray-50 dark:bg-gray-800/60 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase">Stop #</th>
                                <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase"
                                    x-text="orderType === 'single_consignee' ? 'Pickup (Shipper)' : 'Shipper'"></th>
                                <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase"
                                    x-text="orderType === 'single_shipper' ? 'Delivery (Consignee)' : 'Consignee'"></th>
                                @if(!$isPortal)
                                <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase">Manifest</th>
                                @endif
                                <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase">Items</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <template x-for="(stop, stopIndex) in stops" :key="stop.uid">
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 cursor-pointer" @click="stop.expanded = !stop.expanded">
                                    <td class="px-3 py-2">
                                        <a :href="'#leg-' + stop.uid" @click.stop="stop.expanded = true" class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-primary-100 dark:bg-primary-900/30 text-primary-600 text-[10px] font-bold hover:bg-primary-200 dark:hover:bg-primary-900/50" x-text="stopIndex + 1"></a>
                                    </td>
                                    <td class="px-3 py-2">
                                        <div class="text-sm font-medium text-gray-900 dark:text-white" x-text="stop.shipper.company_name || '-'"></div>
                                        <div class="text-[10px] text-gray-400" x-show="stop.shipper.city" x-text="stop.shipper.city + ', ' + stop.shipper.state"></div>
                                    </td>
                                    <td class="px-3 py-2">
                                        <div class="text-sm font-medium text-gray-900 dark:text-white" x-text="stop.consignee.company_name || '-'"></div>
                                        <div class="text-[10px] text-gray-400" x-show="stop.consignee.city" x-text="stop.consignee.city + ', ' + stop.consignee.state"></div>
                                    </td>
                                    @if(!$isPortal)
                                    <td class="px-3 py-2">
                                        <template x-if="stop.manifest_id && manifestsMap[stop.manifest_id]">
                                            <a :href="manifestEditUrl(stop.manifest_id)" @click.stop class="text-primary-600 hover:text-primary-700 hover:underline" x-text="manifestsMap[stop.manifest_id]"></a>
                                        </template>
                                        <template x-if="!(stop.manifest_id && manifestsMap[stop.manifest_id])">
                                            <span>-</span>
                                        </template>
                                    </td>
                                    @endif
                                    <td class="px-3 py-2" x-text="stop.commodities.length"></td>

                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Dynamic Stops List (Expanded Details) --}}
                <div class="space-y-6">
                    <template x-for="(stop, stopIndex) in stops" :key="stop.uid">
                        <div class="relative" :id="'leg-' + stop.uid">                            {{-- Connection Line --}}
                            <div x-show="stopIndex < stops.length - 1" class="absolute left-6 top-12 bottom-0 w-0.5 bg-gray-200 dark:bg-gray-800 z-0"></div>
                            
                            {{-- Stop Card --}}
                            <div class="relative z-10 bg-white dark:bg-gray-900 rounded-xl border transition-shadow overflow-clip" :class="stop.expanded ? 'border-gray-300 dark:border-gray-700 shadow-sm' : 'group border-gray-200 dark:border-gray-800 shadow-sm hover:border-gray-300 dark:hover:border-gray-700'">
                                {{-- Stop Header --}}
                                <div @click="stop.expanded = !stop.expanded" class="cursor-pointer p-4 flex items-center justify-between hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                                    <div class="flex items-center gap-4">
                                        <div class="flex items-center justify-center w-8 h-8 rounded-full bg-primary-600 text-white text-sm font-bold" x-text="stopIndex + 1"></div>
                                        <div class="flex flex-col">
                                            <div class="flex items-center gap-2">
                                                <span class="text-sm font-semibold" :class="stop.shipper.company_name ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-gray-500'" x-text="stop.shipper.company_name || 'Shipper not set'"></span>
                                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                                <span class="text-sm font-semibold" :class="stop.consignee.company_name ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-gray-500'" x-text="stop.consignee.company_name || 'Consignee not set'"></span>
                                            </div>
                                            <div class="flex items-center gap-2 text-[10px] text-gray-500 mt-0.5">
                                                <span x-text="stop.commodities.length + (stop.commodities.length === 1 ? ' item' : ' items')"></span>
                                                <span>•</span>
                                                <span x-text="[stop.shipper.city, stop.shipper.state].filter(Boolean).join(', ') || '—'"></span>
                                                <span>→</span>
                                                <span x-text="[stop.consignee.city, stop.consignee.state].filter(Boolean).join(', ') || '—'"></span>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="flex items-center gap-3">
                                        <button type="button" @click.stop="removeStop(stopIndex)" class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 rounded-lg opacity-0 group-hover:opacity-100 transition-opacity">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                        <svg class="w-5 h-5 text-gray-400 transition-transform duration-200" :class="stop.expanded ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </div>
                                </div>

                                {{-- Stop Body (Expanded) --}}
                                <div x-show="stop.expanded" x-collapse>
                                    <div class="p-5 border-t border-gray-200 dark:border-gray-800 space-y-5 bg-gray-50 dark:bg-gray-950/40">
                                        
                                        {{-- Shipper · Consignee · Additional & Billing (3 cards) --}}
                                        @php
                                            $cardClass = 'bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-800 shadow-sm';
                                            $cardHeadClass = 'flex items-center gap-2 px-4 h-11 border-b border-gray-100 dark:border-gray-800';
                                            $cardChip = 'flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400';
                                            $cardPill = 'text-xs text-gray-400 dark:text-gray-500';
                                            $billLabel = 'block text-[10px] font-medium text-gray-500 dark:text-gray-400 uppercase';
                                            $billInput = 'mt-1 block w-full py-1.5 text-sm border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 rounded-md placeholder:text-gray-400 focus:border-primary-500 focus:ring-primary-500';
                                        @endphp
                                        <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-4">
                                            {{-- Shipper Card --}}
                                            <div class="{{ $cardClass }}">
                                                <div class="{{ $cardHeadClass }}">
                                                    <span class="{{ $cardChip }}">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
                                                    </span>
                                                    <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Shipper</h4>
                                                    <span class="{{ $cardPill }}">Pickup</span>
                                                    {{-- Locked badge for single_shipper stops after first --}}
                                                    <template x-if="orderType === 'single_shipper' && stopIndex > 0">
                                                        <span class="ml-auto inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                                            Shared
                                                        </span>
                                                    </template>
                                                </div>
                                                <div class="relative">
                                                    <div x-show="orderType === 'single_shipper' && stopIndex > 0"
                                                         class="absolute inset-0 z-10 rounded-b-lg cursor-not-allowed"
                                                         title="Shared shipper — edit on Stop 1"></div>
                                                    <div :class="(orderType === 'single_shipper' && stopIndex > 0) ? 'opacity-50 pointer-events-none select-none' : ''">
                                                        @include('v2.company.orders.partials.location-fields', ['prefix' => 'shipper'])
                                                    </div>
                                                </div>
                                            </div>

                                            {{-- Consignee Card --}}
                                            <div class="{{ $cardClass }}">
                                                <div class="{{ $cardHeadClass }}">
                                                    <span class="{{ $cardChip }}">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg>
                                                    </span>
                                                    <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Consignee</h4>
                                                    <span class="{{ $cardPill }}">Delivery</span>
                                                    {{-- Locked badge for single_consignee stops after first --}}
                                                    <template x-if="orderType === 'single_consignee' && stopIndex > 0">
                                                        <span class="ml-auto inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                                            Shared
                                                        </span>
                                                    </template>
                                                </div>
                                                <div class="relative">
                                                    <div x-show="orderType === 'single_consignee' && stopIndex > 0"
                                                         class="absolute inset-0 z-10 rounded-b-lg cursor-not-allowed"
                                                         title="Shared consignee — edit on Stop 1"></div>
                                                    <div :class="(orderType === 'single_consignee' && stopIndex > 0) ? 'opacity-50 pointer-events-none select-none' : ''">
                                                        @include('v2.company.orders.partials.location-fields', ['prefix' => 'consignee'])
                                                    </div>
                                                </div>
                                            </div>

                                            {{-- Additional & Billing Card (full width on lg, third column on xl) --}}
                                            <div class="{{ $cardClass }} lg:col-span-2 xl:col-span-1 flex flex-col">
                                                <div class="{{ $cardHeadClass }}">
                                                    <span class="{{ $cardChip }}">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
                                                    </span>
                                                    <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Additional &amp; Billing</h4>
                                                </div>
                                                <div class="flex-1 flex flex-col gap-4 p-4">
                                                    <div class="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-2 gap-x-3 gap-y-4">
                                                        <div class="col-span-2">
                                                            <label class="{{ $billLabel }}">Container Number</label>
                                                            <input type="text" x-model="stop.billing.container_number" placeholder="e.g. MSCU1234567"
                                                                   :readonly="Boolean(topContainerNumber && topContainerNumber.trim())"
                                                                   :class="[stop._containerError ? 'border-red-500 focus:border-red-500 focus:ring-red-500' : 'border-gray-200 dark:border-gray-700 focus:border-primary-500 focus:ring-primary-500', (topContainerNumber && topContainerNumber.trim()) ? 'bg-gray-50 dark:bg-gray-800/60 text-gray-500' : 'dark:bg-gray-800']"
                                                                   class="mt-1 block w-full py-1.5 text-sm dark:text-gray-200 rounded-md placeholder:text-gray-400">
                                                            <p x-show="topContainerNumber && topContainerNumber.trim()" class="text-[11px] text-gray-500 mt-1">Using top-level container number.</p>
                                                            <p x-show="stop._containerError" class="text-red-500 text-[11px] mt-1">Container number is required for each leg.</p>
                                                        </div>
                                                        <div class="col-span-2">
                                                            <label class="{{ $billLabel }}">Declared Value</label>
                                                            <div class="mt-1 flex">
                                                                <div class="relative flex-1 min-w-0">
                                                                    <span class="pointer-events-none absolute z-20 left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">$</span>
                                                                    <input type="number" step="0.01" x-model="stop.billing.declared_value" class="pl-7 block w-full py-1.5 text-sm border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 rounded-l-md rounded-r-none focus:border-primary-500 focus:ring-primary-500 focus:z-10 relative" placeholder="0.00">
                                                                </div>
                                                                <select x-model="stop.billing.currency" aria-label="Currency" class="-ml-px w-24 shrink-0 pl-3 pr-8 py-1.5 text-sm border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 rounded-r-md rounded-l-none focus:border-primary-500 focus:ring-primary-500 focus:z-10">
                                                                    <option value="USD">USD</option>
                                                                    <option value="CAD">CAD</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div>
                                                            <label class="{{ $billLabel }}">REF Number</label>
                                                            <input type="text" x-model="stop.billing.ref_number" placeholder="REF #" class="{{ $billInput }}">
                                                        </div>
                                                        <div>
                                                            <label class="{{ $billLabel }}">Customer PO</label>
                                                            <input type="text" x-model="stop.billing.customer_po_number" placeholder="PO #" class="{{ $billInput }}">
                                                        </div>
                                                        <div>
                                                            <label class="{{ $billLabel }}">Customs Broker</label>
                                                            <input type="text" x-model="stop.billing.customs_broker" placeholder="Broker" class="{{ $billInput }}">
                                                        </div>
                                                        <div>
                                                            <label class="{{ $billLabel }}">Port of Entry</label>
                                                            <input type="text" x-model="stop.billing.port_of_entry" placeholder="Port" class="{{ $billInput }}">
                                                        </div>
                                                    </div>

                                                    {{-- ── Special Instructions (optional) ── --}}
                                                    <div class="pt-4 border-t border-gray-100 dark:border-gray-800">
                                                        <label class="block text-[10px] font-semibold text-gray-700 dark:text-gray-300 uppercase">
                                                            Special Instructions
                                                        </label>
                                                        <textarea
                                                            x-model="stop.special_instructions"
                                                            rows="3"
                                                            placeholder="Special handling, pickup, or delivery instructions for this leg…"
                                                            class="mt-2 h-28 block w-full text-sm rounded-md border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 placeholder:text-gray-400 focus:ring-primary-500 focus:border-primary-500 transition-colors resize-none"
                                                        ></textarea>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Commodities Section - Rose Rocket Style --}}

                                        <div>
                                            <div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-800 shadow-sm overflow-hidden">
                                                {{-- Commodities Header with Count --}}
                                                <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-800">
                                                    <div class="flex flex-wrap items-center justify-between gap-4">
                                                        <h4 class="inline-flex items-center gap-2 text-sm font-bold text-gray-900 dark:text-white">
                                                            <span class="{{ $cardChip }}">
                                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                                            </span>
                                                            Commodities (<span x-text="stop.commodities.length"></span>)
                                                        </h4>
                                                        <button type="button" @click="addCommodity(stopIndex)" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-primary-900/20 transition-colors">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                                            Add commodity
                                                        </button>
                                                    </div>
                                                    
                                                    {{-- Service Type & Measurements Row --}}
                                                    <div class="flex flex-wrap items-center gap-4 mt-3">
                                                        <div class="flex items-center gap-2">
                                                            <label class="text-[10px] font-medium text-gray-500 uppercase">Service type *</label>
                                                            <select x-model="stop.service_type" class="text-xs border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 rounded-md pl-2.5 pr-8 py-1.5 focus:ring-primary-500 focus:border-primary-500">
                                                                <option value="truckload">Truckload</option>
                                                                <option value="ltl">LTL</option>
                                                                <option value="cube">Cube</option>
                                                            </select>
                                                        </div>
                                                        <div class="flex items-center gap-2">
                                                            <label class="text-[10px] font-medium text-gray-500 uppercase">Measurements *</label>
                                                            <select x-model="stop.measurements" class="text-xs border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 rounded-md pl-2.5 pr-8 py-1.5 focus:ring-primary-500 focus:border-primary-500">
                                                                <option value="in_lbs">in/lbs</option>
                                                                <option value="cm_kg">cm/kg</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- Commodity Table --}}
                                                <div class="overflow-x-auto">
                                                    <table class="w-full text-xs min-w-[800px]">
                                                        <thead class="bg-gray-100/50 dark:bg-gray-800/30 border-b border-gray-200 dark:border-gray-700">
                                                            <tr>
                                                                <th class="px-2 py-2 text-left text-[10px] font-bold text-gray-500 uppercase">Description *</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-14">QTY *</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-24">Type *</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-orange-500 uppercase w-16" x-show="stop.service_type !== 'cube'">LG</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-orange-500 uppercase w-16" x-show="stop.service_type !== 'cube'">WD</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-orange-500 uppercase w-16" x-show="stop.service_type !== 'cube'">HT</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-14" x-show="stop.service_type !== 'cube'">PCS</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-14" x-show="stop.service_type !== 'cube'">LF</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-orange-500 uppercase w-20" x-show="stop.service_type === 'cube'">Cube</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-20">Total WT *</th>
                                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-20">Class</th>
                                                                <th class="px-2 py-2 w-8"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                                            <template x-for="(commodity, cIndex) in stop.commodities" :key="cIndex">
                                                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/30">
                                                                    {{-- Description: searches the customer's saved commodities as you type.
                                                                         The list is teleported to <body> and positioned from the input's screen
                                                                         rect, because the table's overflow-x-auto wrapper would clip it. --}}
                                                                    <td class="px-2 py-1.5"
                                                                        x-data="{
                                                                            open: false,
                                                                            hi: 0,
                                                                            box: { top: 0, left: 0, width: 0 },
                                                                            position() {
                                                                                const r = $refs.cInput.getBoundingClientRect();
                                                                                this.box = { top: r.bottom + 4, left: r.left, width: Math.max(r.width, 240) };
                                                                            },
                                                                            show() {
                                                                                this.position();
                                                                                this.hi = 0;
                                                                                this.open = commodityMatches(commodity.description).length > 0;
                                                                            }
                                                                        }"
                                                                        @click.outside="open = false">
                                                                        <input type="text"
                                                                               x-ref="cInput"
                                                                               x-model="commodity.description"
                                                                               autocomplete="off"
                                                                               @focus="show()"
                                                                               @input="show()"
                                                                               @keydown.escape.stop="open = false"
                                                                               @keydown.arrow-down.prevent="open ? hi = Math.min(hi + 1, commodityMatches(commodity.description).length - 1) : show()"
                                                                               @keydown.arrow-up.prevent="hi = Math.max(hi - 1, 0)"
                                                                               @keydown.enter="const m = commodityMatches(commodity.description); if (open && m[hi]) { $event.preventDefault(); applyCommodityPreset(commodity, m[hi]); open = false; }"
                                                                               @blur="applyCommodityPreset(commodity)"
                                                                               class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs dark:text-white"
                                                                               placeholder="Description">

                                                                        <template x-teleport="body">
                                                                            <div x-show="open && commodityMatches(commodity.description).length > 0"
                                                                                 x-cloak
                                                                                 @scroll.window="open && position()"
                                                                                 @resize.window="open && position()"
                                                                                 :style="`top:${box.top}px; left:${box.left}px; width:${box.width}px`"
                                                                                 class="fixed z-[80] max-h-56 overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-lg">
                                                                                <template x-for="(preset, pIdx) in commodityMatches(commodity.description)" :key="preset.id ?? pIdx">
                                                                                    <button type="button"
                                                                                            @mousedown.prevent
                                                                                            @click="applyCommodityPreset(commodity, preset); open = false"
                                                                                            @mouseenter="hi = pIdx"
                                                                                            :class="hi === pIdx ? 'bg-primary-50 dark:bg-primary-900/20' : ''"
                                                                                            class="w-full px-2.5 py-1.5 text-left hover:bg-primary-50 dark:hover:bg-primary-900/20 transition-colors">
                                                                                        <span class="block text-xs font-medium text-gray-900 dark:text-white truncate" x-text="preset.description"></span>
                                                                                        <span class="block text-[10px] text-gray-500 dark:text-gray-400 truncate" x-text="commodityMeta(preset)"></span>
                                                                                    </button>
                                                                                </template>
                                                                            </div>
                                                                        </template>
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center">
                                                                        <input type="number" x-model="commodity.qty" 
                                                                            @focus="$event.target.select()"
                                                                            class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center dark:text-white" placeholder="1" min="1">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center">
                                                                        <select x-model="commodity.type" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs dark:text-white dark:bg-gray-900">
                                                                            <option value="skid">Skid</option>
                                                                            <option value="container">Container</option>
                                                                            <option value="pallet">Pallet</option>
                                                                            <option value="crate">Crate</option>
                                                                            <option value="drum">Drum</option>
                                                                            <option value="box">Box</option>
                                                                            <option value="bag">Bag</option>
                                                                            <option value="bundle">Bundle</option>
                                                                            <option value="roll">Roll</option>
                                                                            <option value="loose">Loose</option>
                                                                        </select>
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center" x-show="stop.service_type !== 'cube'">
                                                                        <input type="number" step="0.01" x-model="commodity.length" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center text-orange-600 dark:text-orange-400" :placeholder="stop.measurements === 'in_lbs' ? '0 in' : '0 cm'">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center" x-show="stop.service_type !== 'cube'">
                                                                        <input type="number" step="0.01" x-model="commodity.width" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center text-orange-600 dark:text-orange-400" :placeholder="stop.measurements === 'in_lbs' ? '0 in' : '0 cm'">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center" x-show="stop.service_type !== 'cube'">
                                                                        <input type="number" step="0.01" x-model="commodity.height" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center text-orange-600 dark:text-orange-400" :placeholder="stop.measurements === 'in_lbs' ? '0 in' : '0 cm'">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center" x-show="stop.service_type !== 'cube'">
                                                                        <input type="number" x-model="commodity.pcs" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center dark:text-white" placeholder="PCS">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center" x-show="stop.service_type !== 'cube'">
                                                                        <input type="number" step="0.01" x-model="commodity.lf" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center dark:text-white" placeholder="lf">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center" x-show="stop.service_type === 'cube'">
                                                                        <input type="number" step="0.01" x-model="commodity.cube" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center text-orange-600 dark:text-orange-400" placeholder="0">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center">
                                                                        <input type="number" step="0.01" x-model="commodity.weight" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs text-center dark:text-white" :placeholder="stop.measurements === 'in_lbs' ? '0 lbs' : '0 kg'">
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center">
                                                                        <select x-model="commodity.freight_class" class="w-full border-0 bg-transparent focus:ring-1 focus:ring-primary-500 rounded p-1 text-xs dark:text-white dark:bg-gray-900">
                                                                            <option value="">None</option>
                                                                            <option value="50">50</option>
                                                                            <option value="55">55</option>
                                                                            <option value="60">60</option>
                                                                            <option value="65">65</option>
                                                                            <option value="70">70</option>
                                                                            <option value="77.5">77.5</option>
                                                                            <option value="85">85</option>
                                                                            <option value="92.5">92.5</option>
                                                                            <option value="100">100</option>
                                                                            <option value="110">110</option>
                                                                            <option value="125">125</option>
                                                                            <option value="150">150</option>
                                                                            <option value="175">175</option>
                                                                            <option value="200">200</option>
                                                                            <option value="250">250</option>
                                                                            <option value="300">300</option>
                                                                            <option value="400">400</option>
                                                                            <option value="500">500</option>
                                                                        </select>
                                                                    </td>
                                                                    <td class="px-2 py-1.5 text-center">
                                                                        <button type="button" @click="removeCommodity(stopIndex, cIndex)" class="p-1 text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 rounded transition-colors">
                                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            </template>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Accessorial Services - Multi-select Dropdown Style --}}
                                        <div class="pt-4 border-t border-gray-100 dark:border-gray-800" x-data="{ accessorialDropdownOpen: false }">
                                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-2">Accessorial Services</label>
                                            
                                            {{-- Selected Accessorials as Badges --}}
                                            <div class="flex flex-wrap gap-2 mb-2" x-show="stop.accessorials.length > 0">
                                                <template x-for="accId in stop.accessorials" :key="accId">
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-full bg-primary-100 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800">
                                                        <span x-text="getAccessorialName(accId)"></span>
                                                        <button type="button" @click="stop.accessorials = stop.accessorials.filter(id => id !== accId)" class="ml-1 text-primary-500 hover:text-primary-700 dark:hover:text-primary-200">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </span>
                                                </template>
                                            </div>

                                            {{-- Dropdown Trigger --}}
                                            <div class="relative max-w-sm">
                                                <button type="button" @click="accessorialDropdownOpen = !accessorialDropdownOpen" class="w-full flex items-center justify-between px-3 py-2 text-xs text-left bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg hover:border-gray-300 dark:hover:border-gray-600 focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-colors">
                                                    <span class="text-gray-500 dark:text-gray-400">+ Add accessorial</span>
                                                    <svg class="w-4 h-4 text-gray-400 transition-transform" :class="accessorialDropdownOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                                </button>

                                                {{-- Dropdown Panel - Opens upward to avoid overlap with Add Leg button --}}
                                                <div x-show="accessorialDropdownOpen" 
                                                     x-transition:enter="transition ease-out duration-100"
                                                     x-transition:enter-start="transform opacity-0 scale-95"
                                                     x-transition:enter-end="transform opacity-100 scale-100"
                                                     x-transition:leave="transition ease-in duration-75"
                                                     x-transition:leave-start="transform opacity-100 scale-100"
                                                     x-transition:leave-end="transform opacity-0 scale-95"
                                                     @click.outside="accessorialDropdownOpen = false"
                                                     class="absolute z-50 bottom-full mb-1.5 left-0 w-full bg-white dark:bg-gray-900 border border-gray-300 dark:border-gray-600 ring-1 ring-black/5 rounded-lg shadow-lg max-h-60 overflow-y-auto">
                                                    @forelse($allAccessorials->groupBy('category') as $category => $categoryAccessorials)
                                                    @if($loop->first)<div class="p-2">@endif
                                                        <p class="px-2 pt-1.5 pb-0.5 text-[10px] font-semibold uppercase text-gray-400">{{ \App\Support\AccessorialCategories::label($category) }}</p>
                                                        @foreach($categoryAccessorials as $acc)
                                                        <label class="flex items-center gap-2 px-2 py-1.5 rounded-md hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer transition-colors">
                                                            <input type="checkbox" value="{{ $acc->id }}" x-model="stop.accessorials" class="rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500 w-4 h-4">
                                                            <span class="text-xs text-gray-700 dark:text-gray-300">{{ $acc->name }}</span>
                                                        </label>
                                                        @endforeach
                                                    @if($loop->last)</div>@endif
                                                    @empty
                                                    {{-- Empty state: a plain sentence on white read as a stray box, so give it a surface of its own --}}
                                                    <div class="flex items-start gap-2.5 p-3 bg-gray-50 dark:bg-gray-800/60 rounded-lg">
                                                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                        </svg>
                                                        <div class="min-w-0">
                                                            <p class="text-xs font-medium text-gray-700 dark:text-gray-200">No accessorials for this customer</p>
                                                            <p class="mt-0.5 text-[11px] leading-5 text-gray-500 dark:text-gray-400">
                                                                Turn them on under
                                                                @if(!$isPortal && $order->customer)
                                                                    <a href="{{ route('v2.customers.show', ['company' => $company->slug, 'customer' => $order->customer_id]) }}?tab=accessorials"
                                                                       target="_blank" rel="noopener"
                                                                       class="font-medium text-primary-600 dark:text-primary-400 hover:underline">{{ $order->customer->name }} → Accessorials</a>.
                                                                @else
                                                                    the customer's Accessorials tab.
                                                                @endif
                                                            </p>
                                                        </div>
                                                    </div>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </div>

                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Add Leg Button (hidden for point_to_point) --}}
                <button type="button" @click="addStop()"
                        x-show="orderType !== 'point_to_point'"
                        class="w-full py-5 border-2 border-dashed border-gray-200 dark:border-gray-700 rounded-xl flex flex-col items-center justify-center text-gray-400 hover:text-primary-600 hover:border-primary-500 hover:bg-primary-50 dark:hover:bg-primary-900/10 transition-all group">
                    <svg class="w-8 h-8 mb-1 text-gray-300 group-hover:text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3m0 0v3m0-3h3m-3 0H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span class="text-sm font-bold"
                          x-text="orderType === 'single_shipper' ? 'Add Delivery Stop' : orderType === 'single_consignee' ? 'Add Pickup Stop' : 'Add Next Leg'"></span>
                    <span class="text-[10px] text-gray-400"
                          x-text="orderType === 'single_shipper' ? 'Shared shipper auto-filled' : orderType === 'single_consignee' ? 'Shared consignee auto-filled' : 'Autofills from previous consignee'"></span>
                </button>
            </div>
        </div>
    </form>

    {{-- Processing Modal --}}
    @if(!$isPortal)
            @include('v2.company.orders.partials.quote-modal')

    {{-- Save to Contact Book Modal --}}
            @include('v2.company.orders.partials.contact-book-modal')
    @endif


</div>

@push('scripts')
<script>
@if(!$isPortal)
window.__contactBookUrl = '{{ route('v2.contact-book.index', array_filter(['company' => $company->slug, 'customer_id' => $order->customer_id])) }}';
@endif

function orderForm() {
    return {
        isPortal: @json($isPortal),
        stops: @json($stopsData),
        quote: @json($quoteData),
        manifests: @json($manifests),
        manifestsMap: @json($manifestsMap ?? []),
        accessorialsList: @json($allAccessorials->pluck('name', 'id')),
        // Carrier cost allocated from the manifests this order's stops sit on (read-only)
        carrierAllocation: @json($carrierAllocation['rows'] ?? []),
        carrierCostTotal: @json($carrierAllocation['total'] ?? 0),
        // Editable here only when the whole order sits on one manifest; it saves to that manifest
        carrierEditable: @json($carrierEditable ?? false),
        customerCommodities: @json($customerCommodities ?? []),
        requireDimensions: @json($requireDimensions ?? false),

        creatingManifest: false,

        saving: false,
        submitting: false,
        showProcessModal: false,
        unsaved: false,
        _quoteSnapshot: null,
        showContactBookModal: false,
        contactBookCandidates: [],
        contactBookPayload: '[]',
        _pendingSubmit: null,
        _submitLocked: false,
        // False on the portal's New Order screen, where nothing is saved yet
        orderExists: @json($order->exists),
        _initialSnapshot: null,
        massManifestId: '',
        showNewManifestConfirm: false,
        submissionMode: 'new',
        // Seeded with anything the server rejected, so it shows in the same banner
        formErrors: @json($errors->all()),
        orderStatus: @json($order->status),
        orderType: @json($order->order_type),
        topContainerNumber: @json(old('container_number', $order->container_number ?? '')),

        init() {
            window.addEventListener('pageshow', (event) => {
                if (event.persisted) {
                    this._submitLocked = false;
                    this.saving = false;
                    this.submitting = false;
                }
            });

            if (this.stops.length === 0) {
                this.addStop();
            }

            // Leaving a new order that was never saved loses what was typed, and
            // there is no draft to come back to any more, so ask first.
            if (!this.orderExists) {
                this.$nextTick(() => { this._initialSnapshot = JSON.stringify(this.stops); });
                window.addEventListener('beforeunload', (event) => {
                    if (this._submitLocked || this._initialSnapshot === null) return;
                    if (JSON.stringify(this.stops) === this._initialSnapshot) return;
                    event.preventDefault();
                    event.returnValue = '';
                });
            }

            this.manifests = (this.manifests || []).map(manifest => ({
                ...manifest,
                id: String(manifest.id),
            }));

            this.stops = this.stops.map((stop, index) => ({
                ...stop,
                uid: stop.uid || stop.id || (Date.now() + Math.random().toString(36).substr(2, 9)),
                expanded: index === 0,
                manifest_id: stop.manifest_id ? String(stop.manifest_id) : '',
                special_instructions: stop.special_instructions ?? '',
            }));

            this.stops.forEach(stop => {
                const blankZero = (target, field) => {
                    if (target && target[field] !== '' && Number(target[field]) === 0) target[field] = '';
                };
                blankZero(stop.billing, 'declared_value');
                (stop.commodities || []).forEach(c => ['pcs', 'weight', 'lf', 'cube'].forEach(f => blankZero(c, f)));
            });

            // point_to_point allows only one leg: collapse origin (first shipper)
            // and destination (last consignee) into a single stop, dropping any
            // intermediate legs left over from switching from a multi-stop type.
            if (this.orderType === 'point_to_point' && this.stops.length > 1) {
                const first = this.stops[0];
                const last = this.stops[this.stops.length - 1];
                this.stops = [{ ...first, consignee: { ...last.consignee } }];
            }

            // ── Initialize Quote Rows ─────────────────────────────────────────
            // Always guarantee (at minimum) a Freight row [0] and a Fuel row [1].
            // This repairs orders that were saved before the 2-row default existed.
            const ensureDefaultRows = (rows, freightDesc, fuelDesc) => {
                // Stamp is_default on saved rows first
                let r = rows.map((row, i) => ({ ...row, is_default: i < 2 }));

                // Row 0: must be a Freight-type row
                if (r.length === 0 || (r[0].type !== 'Freight' && r[0].type !== 'Freight (per mile)')) {
                    r.unshift({ type: 'Freight', description: freightDesc, qty: 1, rate: 0, cost: 0, is_default: true });
                } else if (!r[0].qty) {
                    r[0].qty = 1;
                }

                // Row 1: must be a Fuel-type row
                const fuelTypes = ['fuel (surcharge)', 'fuel (per mile)', 'fuel (flat)'];
                const row1Type = String(r[1]?.type || '').toLowerCase();
                if (r.length < 2 || !fuelTypes.includes(row1Type)) {
                    r.splice(1, 0, { type: 'Fuel (surcharge)', description: fuelDesc, qty: 0, rate: 0, cost: 0, is_default: true });
                }

                // Re-stamp is_default after possible inserts
                return r.map((row, i) => ({ ...row, is_default: i < 2 }));
            };

            this.quote.customer_rows = ensureDefaultRows(
                this.quote.customer_rows,
                'Freight Charge',
                'Fuel Surcharge (0%)'
            );

            // Carrier cost lives on the manifest. When one manifest covers the whole order it can
            // be typed here and saves back to that manifest; otherwise the panel is read-only.
            if (this.carrierEditable) {
                this.quote.carrier_rows = ensureDefaultRows(
                    this.quote.carrier_rows,
                    'Partner Freight',
                    'Fuel Surcharge (0%)'
                );
                this.normalizeQuoteRows(this.quote.carrier_rows);
                this.blankZeroQuoteRows(this.quote.carrier_rows);
            } else {
                this.quote.carrier_rows = [];
            }

            // Run normalizeQuoteRows so fuel surcharge rate/description are synced on load
            this.normalizeQuoteRows(this.quote.customer_rows);

            // Empty boxes with a 0.00 hint beat a literal 0 you have to delete before typing
            this.blankZeroQuoteRows(this.quote.customer_rows);

            this.quote.delivery_start = this.toDateTimeLocal(this.quote.delivery_start);
            this.quote.delivery_end = this.toDateTimeLocal(this.quote.delivery_end);

            // Ensure stops have service_type, measurements, and error flags
            this.stops.forEach(stop => {
                if (!stop.service_type) stop.service_type = 'truckload';
                if (!stop.measurements) stop.measurements = 'in_lbs';
                if (stop._containerError === undefined) stop._containerError = false;
                if (stop._siError === undefined) stop._siError = false;
                if (stop._readyStartError === undefined) stop._readyStartError = '';
                if (stop._readyEndError === undefined) stop._readyEndError = '';
                if (stop._requestedStartError === undefined) stop._requestedStartError = '';
                if (stop._requestedEndError === undefined) stop._requestedEndError = '';

                ['shipper', 'consignee'].forEach(role => {
                    if (!stop[role].ready_at && (stop[role].ready_date || stop[role].ready_time)) {
                        const legacyDate = stop[role].ready_date || '';
                        const legacyTime = stop[role].ready_time || '00:00';
                        if (legacyDate) {
                            const parts = legacyDate.split('-');
                            if (parts.length === 3) {
                                const yy = parts[0].slice(-2);
                                stop[role].ready_at = `${parts[1]}/${parts[2]}/${yy} ${legacyTime.slice(0, 5)}`;
                            }
                        }
                    }

                    if (role === 'shipper') {
                        if (!stop[role].ready_start_at && stop[role].ready_at) stop[role].ready_start_at = stop[role].ready_at;
                        if (!stop[role].ready_end_at && stop[role].ready_at) stop[role].ready_end_at = stop[role].ready_at;

                        stop[role].ready_start_at_picker = this.toDateTimeLocal(stop[role].ready_start_at);
                        stop[role].ready_end_at_picker = this.toDateTimeLocal(stop[role].ready_end_at);
                    } else {
                        if (!stop[role].requested_start_at && stop[role].ready_at) stop[role].requested_start_at = stop[role].ready_at;
                        if (!stop[role].requested_end_at && stop[role].ready_at) stop[role].requested_end_at = stop[role].ready_at;

                        stop[role].requested_start_at_picker = this.toDateTimeLocal(stop[role].requested_start_at);
                        stop[role].requested_end_at_picker = this.toDateTimeLocal(stop[role].requested_end_at);
                    }
                });
            });

            const assignedManifestIds = [...new Set(this.stops.map(stop => stop.manifest_id).filter(Boolean))];
            if (assignedManifestIds.length === 1) {
                this.massManifestId = assignedManifestIds[0];
            }

            if (this.topContainerNumber && this.topContainerNumber.trim()) {
                this.applyTopContainerNumberToAllStops();
            }

            // Live-sync shared side when stop 1 is edited
            if (this.orderType === 'single_shipper') {
                this.$watch('stops[0].shipper', (val) => {
                    this.stops.forEach((stop, i) => { if (i > 0) stop.shipper = { ...val }; });
                }, { deep: true });
            } else if (this.orderType === 'single_consignee') {
                this.$watch('stops[0].consignee', (val) => {
                    this.stops.forEach((stop, i) => { if (i > 0) stop.consignee = { ...val }; });
                }, { deep: true });
            }
        },

        getAccessorialName(id) {
            return this.accessorialsList[id] || 'Unknown';
        },

        // The customer's saved commodities matching what has been typed (description, SKU or NMFC).
        commodityMatches(query) {
            const list = this.customerCommodities || [];
            const q = String(query || '').trim().toLowerCase();

            if (!q) return list.slice(0, 8);

            return list.filter(p =>
                String(p.description || '').toLowerCase().includes(q)
                || String(p.sku || '').toLowerCase().includes(q)
                || String(p.nmfc || '').toLowerCase().includes(q)
            ).slice(0, 8);
        },

        // One-line summary under each suggestion
        commodityMeta(preset) {
            const units = preset.unit === 'cm_kg' ? { d: 'cm', w: 'kg' } : { d: 'in', w: 'lbs' };
            const dims = [preset.length, preset.width, preset.height].filter(v => v !== null && v !== undefined && v !== '');

            return [
                preset.type ? String(preset.type).charAt(0).toUpperCase() + String(preset.type).slice(1) : null,
                preset.weight ? `${Number(preset.weight).toLocaleString()} ${units.w}` : null,
                dims.length === 3 ? `${dims.join(' × ')} ${units.d}` : null,
                preset.freight_class ? `Class ${preset.freight_class}` : null,
                preset.sku ? `SKU ${preset.sku}` : null,
            ].filter(Boolean).join(' · ');
        },

        // Fill a commodity row from a chosen preset, or from an exact description match on blur.
        applyCommodityPreset(commodity, preset = null) {
            if (!preset) {
                const key = String(commodity.description || '').trim().toLowerCase();
                preset = key && this.customerCommodities.find(p => String(p.description || '').toLowerCase() === key);
            }
            if (!preset) return;

            commodity.description = preset.description || commodity.description;

            ['type', 'weight', 'length', 'width', 'height', 'lf', 'cube', 'freight_class'].forEach(field => {
                if (preset[field] !== null && preset[field] !== undefined && preset[field] !== '') {
                    commodity[field] = preset[field];
                }
            });
        },

        toDateTimeLocal(value) {
            if (!value) return '';

            const direct = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/;
            if (direct.test(value)) return value;

            const display = /^(\d{2})\/(\d{2})\/(\d{2})\s(\d{2}):(\d{2})$/;
            const displayMatch = String(value).match(display);
            if (displayMatch) {
                const [, mm, dd, yy, hh, min] = displayMatch;
                return `20${yy}-${mm}-${dd}T${hh}:${min}`;
            }

            const spaced = /^(\d{4}-\d{2}-\d{2})\s(\d{2}:\d{2})(:\d{2})?$/;
            const spacedMatch = String(value).match(spaced);
            if (spacedMatch) {
                return `${spacedMatch[1]}T${spacedMatch[2]}`;
            }

            const dateObj = new Date(value);
            if (!Number.isNaN(dateObj.getTime())) {
                const y = dateObj.getFullYear();
                const m = String(dateObj.getMonth() + 1).padStart(2, '0');
                const d = String(dateObj.getDate()).padStart(2, '0');
                const h = String(dateObj.getHours()).padStart(2, '0');
                const i = String(dateObj.getMinutes()).padStart(2, '0');
                return `${y}-${m}-${d}T${h}:${i}`;
            }

            return '';
        },

        fromDateTimeLocal(value) {
            if (!value) return '';

            const [datePart, timePart = '00:00'] = String(value).split('T');
            const parts = datePart.split('-');
            if (parts.length !== 3) return '';

            const yy = parts[0].slice(-2);
            const mm = parts[1];
            const dd = parts[2];
            return `${mm}/${dd}/${yy} ${timePart.slice(0, 5)}`;
        },

        syncStopDateTime(stop, role, bound) {
            const isStart = bound === 'start';

            if (role === 'shipper') {
                const pickerField = isStart ? 'ready_start_at_picker' : 'ready_end_at_picker';
                const valueField = isStart ? 'ready_start_at' : 'ready_end_at';
                stop[role][valueField] = this.fromDateTimeLocal(stop[role][pickerField]);
                if (isStart) {
                    stop[role].ready_at = stop[role][valueField];
                }
            } else {
                const pickerField = isStart ? 'requested_start_at_picker' : 'requested_end_at_picker';
                const valueField = isStart ? 'requested_start_at' : 'requested_end_at';
                stop[role][valueField] = this.fromDateTimeLocal(stop[role][pickerField]);
                if (!isStart) {
                    stop[role].ready_at = stop[role][valueField];
                }
            }

            // Validate dates in real-time and refresh banner. All stops, because
            // one leg's delivery limits the next leg's pickup.
            this.stops.forEach(s => this.validateStopDates(s));
            // Rebuild banner errors from all stops so banner stays accurate
            const errs = [];
            this.stops.forEach((s, i) => {
                if (s._readyStartError) errs.push(`Stop ${i + 1}: ${s._readyStartError}`);
                if (s._readyEndError) errs.push(`Stop ${i + 1}: ${s._readyEndError}`);
                if (s._requestedStartError) errs.push(`Stop ${i + 1}: ${s._requestedStartError}`);
                if (s._requestedEndError) errs.push(`Stop ${i + 1}: ${s._requestedEndError}`);
            });
            if (this.formErrors.length > 0) this.formErrors = errs;
        },

        parseDateValue(val) {
            if (!val) return null;
            // Handle both picker format (YYYY-MM-DDTHH:mm) and stored format (MM/DD/YY HH:mm)
            const iso = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(val);
            if (iso) return new Date(val);
            const stored = /^(\d{2})\/(\d{2})\/(\d{2})\s(\d{2}):(\d{2})$/.exec(val);
            if (stored) return new Date(`20${stored[3]}-${stored[1]}-${stored[2]}T${stored[4]}:${stored[5]}`);
            const d = new Date(val);
            return isNaN(d.getTime()) ? null : d;
        },

        validateStopDates(stop) {
            // Clear previous errors
            stop._readyStartError = '';
            stop._readyEndError = '';
            stop._requestedStartError = '';
            stop._requestedEndError = '';

            const readyStart = this.parseDateValue(stop.shipper.ready_start_at_picker || stop.shipper.ready_start_at);
            const readyEnd   = this.parseDateValue(stop.shipper.ready_end_at_picker   || stop.shipper.ready_end_at);
            const reqStart   = this.parseDateValue(stop.consignee.requested_start_at_picker || stop.consignee.requested_start_at);
            const reqEnd     = this.parseDateValue(stop.consignee.requested_end_at_picker   || stop.consignee.requested_end_at);

            // Ready End must be >= Ready Start
            if (readyStart && readyEnd && readyEnd < readyStart) {
                stop._readyEndError = 'Pickup end must be on or after the pickup start.';
            }

            // Requested Start must be >= Ready Start (can't request delivery before pickup is ready)
            if (readyStart && reqStart && reqStart < readyStart) {
                stop._requestedStartError = 'Delivery start cannot be before the pickup start date.';
            }

            // Requested End must be >= Requested Start
            if (reqStart && reqEnd && reqEnd < reqStart) {
                stop._requestedEndError = 'Delivery end must be on or after the delivery start.';
            }

            // Requested End must be >= Ready End
            if (readyEnd && reqEnd && reqEnd < readyEnd) {
                stop._requestedEndError = stop._requestedEndError || 'Delivery end cannot be before the pickup end date.';
            }

            // Shuttle loop: a leg cannot be picked up before the previous one is delivered
            const index = this.stops.findIndex(s => s.uid === stop.uid);
            if (this.orderType === 'sequence' && index > 0 && readyStart) {
                const previous = this.stops[index - 1].consignee;
                const delivered = this.parseDateValue(previous.requested_start_at_picker || previous.requested_start_at)
                    || this.parseDateValue(previous.requested_end_at_picker || previous.requested_end_at);
                if (delivered && readyStart < delivered) {
                    stop._readyStartError = 'Pickup cannot be before the previous leg is delivered.';
                }
            }
        },

        validateAllDates() {
            let valid = true;
            const errors = [];
            this.stops.forEach((stop, idx) => {
                this.validateStopDates(stop);
                if (stop._readyStartError) {
                    stop.expanded = true;
                    errors.push(`Stop ${idx + 1}: ${stop._readyStartError}`);
                    valid = false;
                }
                if (stop._readyEndError) {
                    stop.expanded = true;
                    errors.push(`Stop ${idx + 1}: ${stop._readyEndError}`);
                    valid = false;
                }
                if (stop._requestedStartError) {
                    stop.expanded = true;
                    errors.push(`Stop ${idx + 1}: ${stop._requestedStartError}`);
                    valid = false;
                }
                if (stop._requestedEndError) {
                    stop.expanded = true;
                    errors.push(`Stop ${idx + 1}: ${stop._requestedEndError}`);
                    valid = false;
                }
            });
            this.formErrors = errors;
            return valid;
        },

        blankConsignee() {
            return { company_name: '', address_1: '', address_2: '', city: '', state: '', zip: '', country: 'US', lat: null, lng: null, contact_name: '', phone: '', email: '', opening_time: '08:00', closing_time: '17:00', ready_at: '', requested_start_at: '', requested_end_at: '', requested_start_at_picker: '', requested_end_at_picker: '', appointment: false, notes: '' };
        },

        blankShipper() {
            return { company_name: '', address_1: '', address_2: '', city: '', state: '', zip: '', country: 'US', lat: null, lng: null, contact_name: '', phone: '', email: '', opening_time: '08:00', closing_time: '17:00', ready_at: '', ready_start_at: '', ready_end_at: '', ready_start_at_picker: '', ready_end_at_picker: '', appointment: false, notes: '' };
        },

        addStop() {
            let shipperData = this.blankShipper();
            let consigneeData = this.blankConsignee();

            if (this.stops.length > 0) {
                const lastStop = this.stops[this.stops.length - 1];
                lastStop.expanded = false;

                if (this.orderType === 'sequence') {
                    // Sequence: new shipper autofills from previous consignee
                    shipperData = { ...lastStop.consignee };
                } else if (this.orderType === 'single_shipper') {
                    // Shared shipper: always copy stop 1's shipper
                    shipperData = { ...this.stops[0].shipper };
                } else if (this.orderType === 'single_consignee') {
                    // Shared consignee: always copy stop 1's consignee
                    consigneeData = { ...this.stops[0].consignee };
                } else {
                    // point_to_point: only 1 stop allowed, should not reach here
                    shipperData = { ...lastStop.consignee };
                }
            }

            this.stops.push({
                uid: Date.now(),
                expanded: true,
                manifest_id: '',
                service_type: 'truckload',
                measurements: 'in_lbs',
                special_instructions: '',
                shipper: shipperData,
                consignee: consigneeData,
                _containerError: false,
                _readyStartError: '',
                _readyEndError: '',
                _requestedStartError: '',
                _requestedEndError: '',
                billing: { customs_broker: '', port_of_entry: '', container_number: this.topContainerNumber || '', declared_value: '', currency: 'USD', ref_number: '', customer_po_number: '' },
                commodities: [this.newCommodity()],
                accessorials: []
            });

            if (this.topContainerNumber && this.topContainerNumber.trim()) {
                this.applyTopContainerNumberToAllStops();
            }
        },

        onTopContainerInput() {
            if (!this.topContainerNumber || this.topContainerNumber.trim() === '') {
                return;
            }

            this.applyTopContainerNumberToAllStops();
        },

        applyTopContainerNumberToAllStops() {
            const sharedValue = (this.topContainerNumber || '').trim();
            if (!sharedValue) return;

            this.stops = this.stops.map(stop => ({
                ...stop,
                _containerError: false,
                billing: {
                    ...stop.billing,
                    container_number: sharedValue,
                }
            }));
        },

        newCommodity() {
            return {
                description: '',
                qty: 1,
                type: 'skid',
                length: '',
                width: '',
                height: '',
                pcs: '',
                lf: '',
                cube: '',
                weight: '',
                freight_class: ''
            };
        },

        removeStop(idx) {
            if (this.stops.length > 1) {
                this.stops.splice(idx, 1);
            }
        },

        addCommodity(stopIdx) {
            this.stops[stopIdx].commodities.push(this.newCommodity());
        },

        removeCommodity(stopIdx, cIdx) {
            if (this.stops[stopIdx].commodities.length > 1) {
                this.stops[stopIdx].commodities.splice(cIdx, 1);
            }
        },

        addQuoteRow(type) {
            this.quote[type + '_rows'].push({ 
                type: 'Miscellaneous', 
                description: '', 
                qty: 1,
                rate: '',
                cost: 0,
                is_default: false 
            });
        },

        applyMassManifest() {
            if (!this.massManifestId) {
                // If checking for "Apply to all..." which is empty
                return;
            }
            
            console.log('Applying manifest ID:', this.massManifestId);
            
            // Normalize target ID to ensure it matches the types in the options
            const targetId = String(this.massManifestId);
            
            // Use map to create a new array, forcing Alpine to react
            this.stops = this.stops.map(stop => {
                // Return a new object to ensure deep reactivity
                return { ...stop, manifest_id: targetId };
            });
        },

      
calculateRowAmount(row, rows) {
    const rowType = String(row.type || '').toLowerCase();
    
    // Logic: Fuel (surcharge) is linked to Freight subtotal
    if (rowType === 'fuel (surcharge)') {
        const percentage = parseFloat(row.qty) || 0;
        const freightBase = this.freightSubtotal(rows);
        return freightBase * (percentage / 100);
    }

    const qty = parseFloat(row.qty) || 0;
    const rate = parseFloat(row.rate) || 0;
    return qty * rate;
},

        calculateTotal(rows) {
            return rows.reduce((acc, row) => acc + this.calculateRowAmount(row, rows), 0).toFixed(2);
        },

        formatMoney(value) {
            return (parseFloat(value) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

     normalizeQuoteRows(rows) {
    const freightBase = this.freightSubtotal(rows);
    rows.forEach(row => {
        const rowType = String(row.type || '').toLowerCase();
        
        if (rowType === 'fuel (surcharge)') {
            // Mirror Freight Cost to the Rate field (for display); stay blank while there is no freight to base it on
            row.rate = freightBase ? freightBase.toFixed(2) : '';
            // Dynamic description showing %
            row.description = `Fuel Surcharge (${row.qty || 0}%)`;
            row.cost = (freightBase * ((parseFloat(row.qty) || 0) / 100)).toFixed(2);
        } else {
            row.cost = ((parseFloat(row.qty) || 0) * (parseFloat(row.rate) || 0)).toFixed(2);
        }
    });
},

        // Show an empty box (with its placeholder) instead of a 0 the user has to clear first.
        // Every total already reads these with parseFloat(x) || 0, so blank still means zero.
        blankZeroQuoteRows(rows) {
            (rows || []).forEach(row => {
                ['qty', 'rate'].forEach(field => {
                    if (row[field] === 0 || row[field] === '0' || parseFloat(row[field]) === 0) {
                        row[field] = '';
                    }
                });
            });
        },

        canDeleteQuoteRow(row) {
            return !row.is_default;
        },
calculateProfit() {
    const revenue = parseFloat(this.calculateTotal(this.quote.customer_rows)) || 0;
    const expenses = this.carrierEditable
        ? (parseFloat(this.calculateTotal(this.quote.carrier_rows)) || 0)
        : (parseFloat(this.carrierCostTotal) || 0);
    return (revenue - expenses).toFixed(2);
},

calculateMargin() {
    const revenue = parseFloat(this.calculateTotal(this.quote.customer_rows)) || 0;
    const profit = parseFloat(this.calculateProfit()) || 0;
    if (revenue === 0) return 0;
    return ((profit / revenue) * 100).toFixed(1);
},
     duplicateQuoteRow(tableType, index) {
    const rows = tableType === 'customer' ? this.quote.customer_rows : this.quote.carrier_rows;
    const rowToCopy = rows[index];
    const newRow = JSON.parse(JSON.stringify(rowToCopy));
    newRow.is_default = false; // Duplicates are never protected
    rows.splice(index + 1, 0, newRow);
    this.normalizeQuoteRows(rows);
},

        handleQtyInput(rows) {
            this.normalizeQuoteRows(rows);
        },

        addQuoteRow(type) {
            this.quote[type + '_rows'].push({ 
                type: 'Miscellaneous', 
                description: '', 
                qty: 1,
                rate: '',
                cost: 0,
                is_default: false 
            });
        },

     
freightSubtotal(rows) {
    return rows.reduce((acc, row) => {
        const type = String(row.type || '').toLowerCase();
        // sum up all freight-related row costs
        if (type === 'freight' || type === 'freight (per mile)') {
            return acc + (parseFloat(row.qty || 0) * parseFloat(row.rate || 0));
        }
        return acc;
    }, 0);
},

        // ── Contact book: offer to save new addresses right before submit ──────
        async requestSubmit(rawSubmitFn) {
            // One submission per page load. A double click on Save as Draft for an
            // order that does not exist yet would otherwise create it twice.
            const submitFn = () => {
                if (this._submitLocked) return;
                this._submitLocked = true;
                rawSubmitFn();
            };

            if (this.isPortal) {
                this.contactBookPayload = '[]';
                submitFn();
                return;
            }

            let book = [];
            try { book = await window.__getContactBook(); } catch (e) {}

            const seen = new Set(book.map(e => e._key));
            const candidates = [];

            this.stops.forEach((stop, i) => {
                ['shipper', 'consignee'].forEach(role => {
                    const a = stop[role] || {};
                    if (!(a.company_name || '').trim() || !(a.address_1 || '').trim() || !(a.city || '').trim()) return;

                    const key = window.__contactBookKey(a.company_name, a.address_1, a.city, a.state);
                    if (seen.has(key)) return;
                    seen.add(key); // also dedupes repeats within the form itself

                    candidates.push({
                        checked: true,
                        role,
                        stopIndex: i,
                        name: a.company_name,
                        address_1: a.address_1,
                        address_2: a.address_2 || '',
                        city: a.city,
                        state: a.state,
                        zip: a.zip,
                        country: a.country,
                        lat: a.lat,
                        lng: a.lng,
                        contact_name: a.contact_name,
                        phone: a.phone,
                        email: a.email,
                    });
                });
            });

            if (candidates.length === 0) {
                this.contactBookPayload = '[]';
                submitFn();
                return;
            }

            this.contactBookCandidates = candidates;
            this._pendingSubmit = submitFn;
            this.showContactBookModal = true;
        },

        confirmContactBookSave() {
            this.contactBookPayload = JSON.stringify(
                this.contactBookCandidates
                    .filter(c => c.checked)
                    .map(({ checked, role, stopIndex, ...rest }) => rest)
            );
            this.showContactBookModal = false;
            if (this._pendingSubmit) this._pendingSubmit();
        },

        skipContactBookSave() {
            this.contactBookPayload = '[]';
            this.showContactBookModal = false;
            if (this._pendingSubmit) this._pendingSubmit();
        },

        saveDraft() {
            // Validate date logic even for drafts
            this.stops.forEach(stop => {
                if (stop.shipper.ready_start_at_picker) this.syncStopDateTime(stop, 'shipper', 'start');
                if (stop.shipper.ready_end_at_picker) this.syncStopDateTime(stop, 'shipper', 'end');
                if (stop.consignee.requested_start_at_picker) this.syncStopDateTime(stop, 'consignee', 'start');
                if (stop.consignee.requested_end_at_picker) this.syncStopDateTime(stop, 'consignee', 'end');
            });
            if (!this.validateAllDates()) {
                setTimeout(() => {
                    const errBanner = document.getElementById('form-error-banner');
                    if (errBanner) { errBanner.scrollIntoView({ behavior: 'smooth', block: 'center' }); return; }
                    const candidates = [...document.querySelectorAll('[data-date-error]')];
                    const visible = candidates.find(el => el.offsetParent !== null && el.textContent.trim());
                    if (visible) visible.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 150);
                return;
            }
            this.saving = true;
            this.submissionMode = 'draft';
            this.requestSubmit(() => {
                this.flushFormInputs();
                document.getElementById('orderForm').submit();
            });
        },

        isDraftOrder() {
            return this.orderStatus === 'draft';
        },

        primaryAction() {
            if (this.isPortal || this.isDraftOrder()) {
                this.submitAsNew();
                return;
            }

            this.openConfirmModal();
        },

        submitAsNew() {
            if (!this.checkOrderBeforeSubmit()) {
                this.revealFormErrors();
                return;
            }
            this.submissionMode = 'new';
            this.requestSubmit(() => {
                this.flushFormInputs();
                document.getElementById('orderForm').submit();
            });
        },

        // ── Manually write Alpine state into hidden form inputs ─────────────────
        // Alpine's x-bind:value updates are async (batched). If we call
        // form.submit() synchronously after mutating data (e.g. setting
        // manifest_id on stops), the hidden inputs may still hold the old
        // values. This helper forces them in sync before submission.
        flushFormInputs() {
            const form = document.getElementById('orderForm');
            if (!form) return;
            const set = (name, value) => {
                const el = form.querySelector(`[name="${name}"]`);
                if (el) el.value = value;
            };
            set('stops',           JSON.stringify(this.stops));
            set('quote_data',      JSON.stringify(this.quote));
            set('submission_mode', this.submissionMode);
            set('save_as_draft',   this.saving ? '1' : '0');
            set('contact_book_entries', this.contactBookPayload);
        },

        openConfirmModal() {
            // Nothing inside the quote modal can fix a missing dimension or a bad
            // date, so check first and only open it for an order that can be quoted.
            if (!this.checkOrderBeforeSubmit()) {
                this.revealFormErrors();
                return;
            }
            // Kept until the popup is cancelled, so a failed publish can be retried as typed
            if (!this._quoteSnapshot) {
                this._quoteSnapshot = JSON.stringify({
                    quote: this.quote,
                    manifests: this.stops.map(s => s.manifest_id),
                    mass: this.massManifestId,
                });
            }
            this.showProcessModal = true;
        },

        closeQuoteModal() {
            if (this._quoteSnapshot) {
                const saved = JSON.parse(this._quoteSnapshot);
                this.quote = saved.quote;
                this.stops.forEach((stop, i) => { stop.manifest_id = saved.manifests[i] ?? ''; });
                this.massManifestId = saved.mass;
                this._quoteSnapshot = null;
            }
            this.showProcessModal = false;
        },

        // With Num Lock off the number pad sends arrow and page keys. Stop them
        // scrolling the page behind the popup or stepping a number box.
        guardQuoteKeys(event) {
            if (!this.showProcessModal) return;
            if (!['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'PageUp', 'PageDown', 'Home', 'End'].includes(event.key)) return;

            const el = event.target;
            if (el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') return;
            if (el.tagName === 'INPUT') {
                if (el.type === 'number' && !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) event.preventDefault();
                return;
            }
            event.preventDefault();
        },

        saveChanges() {
            if (!this.checkOrderBeforeSubmit()) {
                this.revealFormErrors();
                return;
            }
            this.submissionMode = 'update';
            this.requestSubmit(() => {
                this.flushFormInputs();
                document.getElementById('orderForm').submit();
            });
        },

        async submitQuote() {
            const isValid = this.prepareQuoteSubmission();
            if (!isValid) {
                return;
            }

            this.requestSubmit(() => {
                this.flushFormInputs();
                document.getElementById('orderForm').submit();
            });
        },

        prepareQuoteSubmission() {
            this.submitting = true;
            this.submissionMode = 'quote';

            this.normalizeQuoteRows(this.quote.customer_rows);
            if (this.carrierEditable) {
                this.normalizeQuoteRows(this.quote.carrier_rows);
            }

            this.stops.forEach(stop => {
                if (stop.shipper.ready_start_at_picker) this.syncStopDateTime(stop, 'shipper', 'start');
                if (stop.shipper.ready_end_at_picker) this.syncStopDateTime(stop, 'shipper', 'end');
                if (stop.consignee.requested_start_at_picker) this.syncStopDateTime(stop, 'consignee', 'start');
                if (stop.consignee.requested_end_at_picker) this.syncStopDateTime(stop, 'consignee', 'end');
            });

            if (this.topContainerNumber && this.topContainerNumber.trim()) {
                this.applyTopContainerNumberToAllStops();
            }

            if (!this.checkOrderBeforeSubmit()) {
                this.submitting = false;
                // The banner lives on the page, behind this modal. Leaving the modal
                // open meant the message was there but nobody could see it, and
                // Publish Quote looked like it did nothing. Close it and point at
                // the problem; the quote figures stay as typed for the next open.
                this.showProcessModal = false;
                this.revealFormErrors();
                return false;
            }

            return true;
        },

        // ── Submit-time checks shared by every way an order leaves this page ─────
        // Special instructions used to be force-required on every leg here, which
        // blocked "Submit to Quote" with no obvious cause for any order that never
        // had one filled in - including every order a customer submits from the
        // portal, where this field is never shown. It is optional free text, so it
        // no longer gates submission; only genuine per-customer requirements do.
        // OrderUpdateService repeats the dimension rule on the server.
        checkOrderBeforeSubmit() {
            const errors = [];

            this.stops.forEach((stop, idx) => {
                stop._containerError = false;

                // Customer setting: every commodity needs dimensions (cube pricing doesn't use them).
                if (this.requireDimensions && stop.service_type !== 'cube') {
                    const blank = v => v === '' || v === null || v === undefined || Number(v) <= 0;
                    if ((stop.commodities || []).some(c => blank(c.length) || blank(c.width) || blank(c.height))) {
                        stop.expanded = true;
                        errors.push(`Stop ${idx + 1}: This customer requires length, width and height on every commodity.`);
                    }
                }
            });

            const datesValid = this.validateAllDates();
            this.formErrors = [...errors, ...this.formErrors];

            return errors.length === 0 && datesValid;
        },

        revealFormErrors() {
            // Wait for Alpine to render the banner (and close any modal), then bring it into view
            setTimeout(() => {
                const errBanner = document.getElementById('form-error-banner');
                if (errBanner && errBanner.offsetParent !== null) {
                    errBanner.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }
                // Fallback: find first visible date-error or red-border element
                const candidates = [...document.querySelectorAll('[data-date-error], .border-red-400')];
                const visible = candidates.find(el => el.offsetParent !== null && el.textContent.trim());
                if (visible) visible.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 200);
        },

        createPendingManifest() {
            if (this.creatingManifest) return;
            this.creatingManifest = true;
            fetch('{{ route("v2.manifests.quick-create", $company->slug) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(response => response.json())
            .then(data => {
                if(data.success) {
                    this.manifests.push(data.manifest);
                    // Ensure manifestsMap is reactive
                    this.manifestsMap = { ...this.manifestsMap, [data.manifest.id]: data.manifest.code };
                    
                    this.massManifestId = String(data.manifest.id);
                    
                    // Auto-assign to all stops
                    this.applyMassManifest();
                } else {
                    alert('Error creating manifest: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while creating the manifest.');
            })
            .finally(() => {
                this.creatingManifest = false;
            });
        },

        manifestEditUrl(manifestId) {
            if (!manifestId) return '#';
            return '{{ route('v2.manifests.edit', ['company' => $company->slug, 'manifest' => '__MANIFEST__']) }}'.replace('__MANIFEST__', manifestId);
        }
    }
}

</script>
@endpush
@endsection



