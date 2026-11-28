{{-- resources/views/v2/company/orders/partials/quote-modal.blade.php --}}
{{--
    Row Logic (handled by Alpine.js in form.blade.php):
      Row 0 (idx=0) → Freight|Freight(per mile)  — cost = qty × rate
      Row 1 (idx=1) → Fuel(surcharge)|Fuel(per mile)|Fuel(flat)
                       Fuel(surcharge): rate = freightSubtotal (auto, disabled)
                                        qty  = surcharge percentage
                                        cost = freightSubtotal × qty% / 100
                                        normalizeQuoteRows() drives all this
      Row 2+ (idx≥2) → Miscellaneous — has copy + delete buttons
--}}

<div x-cloak x-show="showProcessModal" class="fixed inset-0 z-50 flex items-center justify-center p-4"
     x-effect="document.body.classList.toggle('overflow-hidden', showProcessModal)"
     @keydown.window="guardQuoteKeys($event)"
     @wheel="if ($event.target.type === 'number') $event.target.blur()">

    {{-- Backdrop --}}
    <div x-show="showProcessModal"
         x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/70 backdrop-blur-sm dark:bg-black/80"
         @click="closeQuoteModal()"></div>

    {{-- Modal Panel --}}
    <div x-show="showProcessModal"
         x-transition:enter="ease-out duration-250" x-transition:enter-start="opacity-0 scale-95 translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
         class="relative w-full max-w-[1440px] max-h-[92vh] flex flex-col
                bg-white dark:bg-[#0f172a]
                rounded-2xl shadow-2xl shadow-slate-400/30 dark:shadow-black/60
                border border-slate-200 dark:border-slate-700/50 overflow-hidden">

        {{-- ════════════════════ HEADER ════════════════════ --}}
        <div class="flex items-center justify-between px-5 py-3 shrink-0
                    bg-white dark:bg-[#0f172a] border-b border-slate-200 dark:border-slate-700/60">
            <div class="flex items-center gap-3">
                <h3 class="text-[13px] font-extrabold uppercase tracking-widest text-slate-800 dark:text-slate-100">
                    Order Processing &amp; Quoting
                </h3>
                <span class="hidden sm:block text-[11px] text-slate-400 dark:text-slate-500">Assign manifests and define financial quotes</span>
            </div>
            <div class="flex items-center gap-2.5">
                <div class="flex items-center gap-px rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700/50 shadow-sm">
                    <div class="flex flex-col items-end px-3 py-1.5 bg-slate-50 dark:bg-slate-800/80">
                        <span class="text-[8px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 leading-none">Net Profit</span>
                        <span class="text-[13px] font-black leading-tight mt-0.5"
                              :class="calculateProfit() >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500 dark:text-red-400'"
                              x-text="'$' + formatMoney(calculateProfit())"></span>
                    </div>
                    <div class="w-px self-stretch bg-slate-200 dark:bg-slate-700"></div>
                    <div class="flex flex-col items-end px-3 py-1.5 bg-slate-50 dark:bg-slate-800/80">
                        <span class="text-[8px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 leading-none">Margin</span>
                        <span class="text-[13px] font-black leading-tight mt-0.5"
                              :class="calculateMargin() >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500 dark:text-red-400'"
                              x-text="calculateMargin() + '%'"></span>
                    </div>
                </div>
                <button @click="closeQuoteModal()"
                        class="w-7 h-7 flex items-center justify-center rounded-lg transition-colors
                               text-slate-400 hover:text-slate-700 hover:bg-slate-100
                               dark:text-slate-500 dark:hover:text-slate-200 dark:hover:bg-slate-700/60">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- ════════════════════ SUB-HEADER ════════════════════ --}}
        <div class="px-5 py-3 shrink-0 flex items-center gap-4 flex-wrap
                    bg-slate-50 dark:bg-slate-800/30 border-b border-slate-200 dark:border-slate-700/60">
            <fieldset @disabled($quoteLocked) class="contents">
            <div class="flex items-center gap-2">
                <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 whitespace-nowrap">Service</label>
                <select x-model="quote.service_id"
                        class="h-8 text-[11px] py-1 pl-2.5 pr-8 rounded-lg border border-slate-300 dark:border-slate-600/60
                               bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200
                               focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400 min-w-[140px] shadow-sm">
                    <option value="">Select Service...</option>
                    @foreach($services as $service)
                        <option value="{{ $service->id }}">{{ $service->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2">
                <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 whitespace-nowrap">Est. Start</label>
                <input type="datetime-local" x-model="quote.delivery_start"
                       class="h-8 text-[11px] py-1 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600/60
                              bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200
                              focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400 shadow-sm">
            </div>
            <div class="flex items-center gap-2">
                <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 whitespace-nowrap">Est. End</label>
                <input type="datetime-local" x-model="quote.delivery_end"
                       class="h-8 text-[11px] py-1 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600/60
                              bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200
                              focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400 shadow-sm">
            </div>
            </fieldset>
            <div class="flex items-center gap-2 ml-auto">
                <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 whitespace-nowrap">Mass Manifest</label>
                <select x-model="massManifestId"
                        class="h-8 text-[11px] py-1 pl-2.5 pr-8 rounded-lg border border-slate-300 dark:border-slate-600/60
                               bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200
                               focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400 min-w-[140px] shadow-sm">
                    <option value="">Apply to all...</option>
                    <template x-for="manifest in manifests" :key="manifest.id">
                        <option :value="String(manifest.id)" x-text="manifest.code"></option>
                    </template>
                </select>
                <button type="button" @click="applyMassManifest()"
                        class="h-8 px-3 text-[11px] font-semibold rounded-lg shadow-sm transition-colors bg-indigo-600 text-white hover:bg-indigo-700">Apply</button>
                <button type="button" @click="showNewManifestConfirm = true" :disabled="creatingManifest"
                        class="inline-flex items-center gap-1.5 h-8 px-3 text-[11px] font-semibold rounded-lg shadow-sm transition-colors bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-60 disabled:cursor-not-allowed">
                    <span x-show="creatingManifest" class="animate-spin" style="display:none;">
                        <svg class="w-3 h-3 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </span>
                    <svg x-show="!creatingManifest" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span x-text="creatingManifest ? 'Creating...' : 'New'"></span>
                </button>
            </div>
        </div>

        {{-- ════════════════════ MAIN BODY ════════════════════ --}}
        <div class="flex-1 overflow-y-auto overscroll-contain bg-slate-50 dark:bg-slate-900/30">
            @if($quoteLocked)
                <p class="px-5 py-2 text-[11px] font-semibold text-amber-700 bg-amber-50 border-b border-amber-200 dark:bg-amber-900/20 dark:text-amber-300 dark:border-amber-900/40">
                    This order is booked, so its prices are locked. {{ $order->status === 'booked' ? 'Use Revert to Quoted to change them.' : '' }} Manifests can still be assigned.
                </p>
            @endif
            <fieldset @disabled($quoteLocked) class="contents">
            <div class="grid grid-cols-2 min-h-full divide-x divide-slate-200 dark:divide-slate-700/50">

                {{-- ═══════════════════════════════════════════════
                     CARRIER COST — Orange
                     Editable when one manifest covers the whole order (saves to that
                     manifest); otherwise read-only, showing the allocation from manifests.
                     ═══════════════════════════════════════════════ --}}
                @if($carrierEditable ?? false)
                <div class="flex flex-col">
                    <div class="flex items-center justify-between px-4 py-2.5 shrink-0
                                bg-orange-50/80 dark:bg-orange-950/30
                                border-b border-orange-200/60 dark:border-orange-900/30">
                        <div class="flex items-center gap-2">
                            <h4 class="text-[11px] font-black uppercase tracking-widest text-orange-600 dark:text-orange-400">Carrier Cost</h4>
                            <span class="text-[9px] font-medium px-1.5 py-0.5 rounded-full bg-orange-100 text-orange-500 dark:bg-orange-900/40 dark:text-orange-400">
                                {{ $carrierTargetManifest ? 'Saves to ' . $carrierTargetManifest->code : 'Saved on this order' }}
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] font-black px-2.5 py-0.5 rounded-full
                                         bg-orange-100 text-orange-600 border border-orange-200
                                         dark:bg-orange-950/60 dark:text-orange-400 dark:border-orange-800/40"
                                  x-text="'$' + formatMoney(calculateTotal(quote.carrier_rows))"></span>
                            <button type="button" @click="addQuoteRow('carrier')"
                                    class="flex items-center gap-1 text-[10px] font-bold px-2.5 py-1 rounded-lg transition-all shadow-sm
                                           bg-white text-slate-600 border border-slate-300 hover:bg-orange-50 hover:border-orange-300 hover:text-orange-700
                                           dark:bg-slate-700/60 dark:border-slate-600/50 dark:text-slate-300 dark:hover:bg-slate-600/60 dark:hover:text-white">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                Add Line Item
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 bg-white dark:bg-transparent overflow-x-auto">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 z-10">
                                <tr class="bg-slate-100 dark:bg-slate-800/90 border-b border-slate-200 dark:border-slate-700/50">
                                    <th class="px-3 py-2 text-left   text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[130px]">Type</th>
                                    <th class="px-3 py-2 text-left   text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Description</th>
                                    <th class="px-3 py-2 text-center text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[70px]">Qty / %</th>
                                    <th class="px-3 py-2 text-right  text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[96px]">Rate</th>
                                    <th class="px-3 py-2 text-right  text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[100px]">Cost (CAD)</th>
                                    <th class="px-2 py-2 w-[52px]"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/30">
                                <template x-for="(row, idx) in quote.carrier_rows" :key="'c-' + idx">
                                    <tr class="group transition-colors hover:bg-orange-50/50 dark:hover:bg-slate-800/40">
                                        {{-- TYPE --}}
                                        <td class="px-2 py-1.5">
                                            <template x-if="idx === 0">
                                                <select x-model="row.type"
                                                        @change="row.description = row.type; normalizeQuoteRows(quote.carrier_rows)"
                                                        class="w-full text-[10px] py-1 px-1.5 rounded-md border border-slate-200 dark:border-slate-600/40
                                                               bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                               focus:ring-2 focus:ring-orange-400 focus:border-orange-400">
                                                    <option value="Freight">Freight</option>
                                                    <option value="Freight (per mile)">Freight (per mile)</option>
                                                </select>
                                            </template>
                                            <template x-if="idx === 1">
                                                <select x-model="row.type"
                                                        @change="row.description = row.type; normalizeQuoteRows(quote.carrier_rows)"
                                                        class="w-full text-[10px] py-1 px-1.5 rounded-md border border-slate-200 dark:border-slate-600/40
                                                               bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                               focus:ring-2 focus:ring-orange-400 focus:border-orange-400">
                                                    <option value="Fuel (surcharge)">Fuel (surcharge)</option>
                                                    <option value="Fuel (per mile)">Fuel (per mile)</option>
                                                    <option value="Fuel (flat)">Fuel (flat)</option>
                                                </select>
                                            </template>
                                            <template x-if="idx >= 2">
                                                <div class="flex items-center gap-1.5 px-1">
                                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 font-medium">Miscellaneous</span>
                                                </div>
                                            </template>
                                        </td>

                                        {{-- DESCRIPTION --}}
                                        <td class="px-2 py-1.5">
                                            <input type="text" x-model="row.description"
                                                   :readonly="row.type === 'Fuel (surcharge)' && idx === 1"
                                                   class="w-full text-[10px] py-1 px-1.5 rounded-md border border-slate-200 dark:border-slate-600/40
                                                          bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                          placeholder-slate-300 dark:placeholder-slate-600
                                                          focus:ring-2 focus:ring-orange-400 focus:border-orange-400"
                                                   :class="(row.type === 'Fuel (surcharge)' && idx === 1)
                                                            ? 'italic text-slate-400 dark:text-slate-500 bg-slate-50 dark:bg-transparent border-transparent cursor-not-allowed'
                                                            : ''"
                                                   placeholder="Description...">
                                        </td>

                                        {{-- QTY / % --}}
                                        <td class="px-2 py-1.5">
                                            <div class="relative">
                                                <input type="number" step="0.01" x-model="row.qty"
                                                       @focus="$event.target.select()"
                                                       @input="normalizeQuoteRows(quote.carrier_rows)"
                                                       class="w-full text-[10px] py-1 px-1.5 rounded-md text-center border border-slate-200 dark:border-slate-600/40
                                                              bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                              focus:ring-2 focus:ring-orange-400 focus:border-orange-400"
                                                       :placeholder="(row.type === 'Fuel (surcharge)' && idx === 1) ? '%' : '0'">
                                                <template x-if="row.type === 'Fuel (surcharge)' && idx === 1">
                                                    <span class="absolute right-1.5 top-1/2 -translate-y-1/2 text-[9px] font-bold text-orange-400 pointer-events-none select-none">%</span>
                                                </template>
                                            </div>
                                        </td>

                                        {{-- RATE --}}
                                        <td class="px-2 py-1.5">
                                            <div class="flex items-center gap-0.5 justify-end">
                                                <span class="text-[10px] text-slate-300 dark:text-slate-600 select-none">$</span>
                                                <template x-if="row.type === 'Fuel (surcharge)' && idx === 1">
                                                    <input type="number" step="0.01" x-model="row.rate" readonly placeholder="0.00"
                                                           class="w-20 text-[10px] py-1 px-1 rounded-md text-right
                                                                  border border-dashed border-orange-200 dark:border-orange-900/40
                                                                  bg-orange-50/50 dark:bg-slate-800/20
                                                                  text-orange-500/70 dark:text-orange-600/60 cursor-not-allowed italic">
                                                </template>
                                                <template x-if="!(row.type === 'Fuel (surcharge)' && idx === 1)">
                                                    <input type="number" step="0.01" x-model="row.rate" placeholder="0.00"
                                                           @input="normalizeQuoteRows(quote.carrier_rows)"
                                                           class="w-20 text-[10px] py-1 px-1 rounded-md text-right border border-slate-200 dark:border-slate-600/40
                                                                  bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                                  focus:ring-2 focus:ring-orange-400 focus:border-orange-400">
                                                </template>
                                            </div>
                                        </td>

                                        {{-- COST --}}
                                        <td class="px-2 py-1.5 text-right font-bold text-orange-600 dark:text-orange-300"
                                            x-text="'$' + formatMoney(calculateRowAmount(row, quote.carrier_rows))"></td>

                                        {{-- ACTIONS --}}
                                        <td class="px-1.5 py-1.5">
                                            <template x-if="idx >= 2">
                                                <div class="flex items-center gap-0.5 justify-center">
                                                    <button type="button" @click="duplicateQuoteRow('carrier', idx)" title="Duplicate"
                                                            class="w-5 h-5 flex items-center justify-center rounded-md transition-all
                                                                   text-slate-300 hover:text-indigo-500 hover:bg-indigo-50
                                                                   dark:text-slate-600 dark:hover:text-indigo-400 dark:hover:bg-indigo-950/40">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                                        </svg>
                                                    </button>
                                                    <button type="button"
                                                            @click="quote.carrier_rows.splice(idx, 1); normalizeQuoteRows(quote.carrier_rows)"
                                                            class="w-5 h-5 flex items-center justify-center rounded-md opacity-0 group-hover:opacity-100 transition-all
                                                                   text-slate-300 hover:text-red-500 hover:bg-red-50
                                                                   dark:text-slate-600 dark:hover:text-red-400 dark:hover:bg-red-950/40">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                                                        </svg>
                                                    </button>
                                                </div>
                                            </template>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-orange-200 dark:border-orange-900/30 bg-orange-50 dark:bg-orange-950/20">
                                    <td colspan="4" class="px-3 py-2 text-right text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Cost Total</td>
                                    <td class="px-3 py-2 text-right font-black text-[13px] text-orange-600 dark:text-orange-400"
                                        x-text="'$' + formatMoney(calculateTotal(quote.carrier_rows))"></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>

                        <p class="px-4 py-2.5 text-[10px] leading-4 text-slate-400 dark:text-slate-500 border-t border-slate-100 dark:border-slate-700/40">
                            @if($carrierTargetManifest)
                                Saved on manifest {{ $carrierTargetManifest->code }} — the same figures the rate confirmation pays. Edit them here or on the manifest.
                            @else
                                No manifest yet, so this is kept on the order. Assign the stops below to a manifest and it moves across, ready for the rate confirmation.
                            @endif
                        </p>
                    </div>
                </div>
                @else
                <div class="flex flex-col">
                    <div class="flex items-center justify-between px-4 py-2.5 shrink-0
                                bg-orange-50/80 dark:bg-orange-950/30
                                border-b border-orange-200/60 dark:border-orange-900/30">
                        <div class="flex items-center gap-2">
                            <h4 class="text-[11px] font-black uppercase tracking-widest text-orange-600 dark:text-orange-400">Carrier Cost</h4>
                            <span class="text-[9px] font-medium px-1.5 py-0.5 rounded-full bg-orange-100 text-orange-500 dark:bg-orange-900/40 dark:text-orange-400">From manifests</span>
                        </div>
                        <span class="text-[11px] font-black px-2.5 py-0.5 rounded-full
                                     bg-orange-100 text-orange-600 border border-orange-200
                                     dark:bg-orange-950/60 dark:text-orange-400 dark:border-orange-800/40"
                              x-text="'$' + formatMoney(carrierCostTotal)"></span>
                    </div>

                    <div class="flex-1 bg-white dark:bg-transparent overflow-x-auto">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 z-10">
                                <tr class="bg-slate-100 dark:bg-slate-800/90 border-b border-slate-200 dark:border-slate-700/50">
                                    <th class="px-3 py-2 text-left   text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Manifest</th>
                                    <th class="px-3 py-2 text-center text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[90px]">Stops</th>
                                    <th class="px-3 py-2 text-right  text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[80px]">Share</th>
                                    <th class="px-3 py-2 text-right  text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[110px]">Cost (CAD)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/30">
                                <template x-for="row in carrierAllocation" :key="row.id">
                                    <tr class="transition-colors hover:bg-orange-50/50 dark:hover:bg-slate-800/40">
                                        <td class="px-3 py-2">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-semibold text-slate-700 dark:text-slate-200" x-text="row.code"></span>
                                                <span x-show="row.is_shared"
                                                      class="text-[9px] font-medium px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400"
                                                      title="This manifest carries other orders too, so its cost is split by stops">Shared</span>
                                            </div>
                                            <span class="block text-[9px] text-slate-400 dark:text-slate-500"
                                                  x-text="'$' + formatMoney(row.manifest_cost) + ' on this manifest'"></span>
                                        </td>
                                        <td class="px-3 py-2 text-center text-slate-500 dark:text-slate-400"
                                            x-text="row.stops_here + ' of ' + row.stops_on_trip"></td>
                                        <td class="px-3 py-2 text-right text-slate-500 dark:text-slate-400"
                                            x-text="Math.round(row.share * 100) + '%'"></td>
                                        <td class="px-3 py-2 text-right font-bold text-orange-600 dark:text-orange-300"
                                            x-text="'$' + formatMoney(row.amount)"></td>
                                    </tr>
                                </template>

                                <template x-if="carrierAllocation.length === 0">
                                    <tr>
                                        <td colspan="4" class="px-4 py-10 text-center">
                                            <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-300">No manifest assigned yet</p>
                                            <p class="mt-1 text-[10px] text-slate-400 dark:text-slate-500">
                                                Assign the stops below to a manifest, then enter the carrier cost on that manifest.
                                            </p>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-orange-200 dark:border-orange-900/30 bg-orange-50 dark:bg-orange-950/20">
                                    <td colspan="3" class="px-3 py-2 text-right text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Cost Total</td>
                                    <td class="px-3 py-2 text-right font-black text-[13px] text-orange-600 dark:text-orange-400"
                                        x-text="'$' + formatMoney(carrierCostTotal)"></td>
                                </tr>
                            </tfoot>
                        </table>

                        <p class="px-4 py-2.5 text-[10px] leading-4 text-slate-400 dark:text-slate-500 border-t border-slate-100 dark:border-slate-700/40">
                            Carrier cost is entered on the manifest — that is what the rate confirmation pays. Change a manifest assignment and this updates after the order is saved.
                        </p>
                    </div>
                </div>

                @endif

                {{-- ═══════════════════════════════════════════════
                     CUSTOMER QUOTE — Indigo
                     (Identical structure, bound to customer_rows)
                     ═══════════════════════════════════════════════ --}}
                <div class="flex flex-col">
                    <div class="flex items-center justify-between px-4 py-2.5 shrink-0
                                bg-indigo-50/80 dark:bg-indigo-950/30
                                border-b border-indigo-200/60 dark:border-indigo-900/30">
                        <div class="flex items-center gap-2">
                            <h4 class="text-[11px] font-black uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Customer Quote</h4>
                            <span class="text-[9px] font-medium px-1.5 py-0.5 rounded-full bg-indigo-100 text-indigo-500 dark:bg-indigo-900/40 dark:text-indigo-400">Revenue</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] font-black px-2.5 py-0.5 rounded-full
                                         bg-indigo-100 text-indigo-600 border border-indigo-200
                                         dark:bg-indigo-950/60 dark:text-indigo-400 dark:border-indigo-800/40"
                                  x-text="'$' + formatMoney(calculateTotal(quote.customer_rows))"></span>
                            <button type="button" @click="addQuoteRow('customer')"
                                    class="flex items-center gap-1 text-[10px] font-bold px-2.5 py-1 rounded-lg transition-all shadow-sm
                                           bg-white text-slate-600 border border-slate-300 hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700
                                           dark:bg-slate-700/60 dark:border-slate-600/50 dark:text-slate-300 dark:hover:bg-slate-600/60 dark:hover:text-white">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                Add Line Item
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 bg-white dark:bg-transparent overflow-x-auto">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 z-10">
                                <tr class="bg-slate-100 dark:bg-slate-800/90 border-b border-slate-200 dark:border-slate-700/50">
                                    <th class="px-3 py-2 text-left   text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[130px]">Type</th>
                                    <th class="px-3 py-2 text-left   text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Description</th>
                                    <th class="px-3 py-2 text-center text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[70px]">Qty / %</th>
                                    <th class="px-3 py-2 text-right  text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[96px]">Rate</th>
                                    <th class="px-3 py-2 text-right  text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 w-[100px]">Cost (CAD)</th>
                                    <th class="px-2 py-2 w-[52px]"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/30">
                                <template x-for="(row, idx) in quote.customer_rows" :key="'q-' + idx">
                                    <tr class="group transition-colors hover:bg-indigo-50/50 dark:hover:bg-slate-800/40">

                                        {{-- TYPE --}}
                                        <td class="px-2 py-1.5">
                                            <template x-if="idx === 0">
                                                <select x-model="row.type"
                                                        @change="row.description = row.type; normalizeQuoteRows(quote.customer_rows)"
                                                        class="w-full text-[10px] py-1 px-1.5 rounded-md
                                                               border border-slate-200 dark:border-slate-600/40
                                                               bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                               focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400">
                                                    <option value="Freight">Freight</option>
                                                    <option value="Freight (per mile)">Freight (per mile)</option>
                                                </select>
                                            </template>
                                            <template x-if="idx === 1">
                                                <select x-model="row.type"
                                                        @change="row.description = row.type; normalizeQuoteRows(quote.customer_rows)"
                                                        class="w-full text-[10px] py-1 px-1.5 rounded-md
                                                               border border-slate-200 dark:border-slate-600/40
                                                               bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                               focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400">
                                                    <option value="Fuel (surcharge)">Fuel (surcharge)</option>
                                                    <option value="Fuel (per mile)">Fuel (per mile)</option>
                                                    <option value="Fuel (flat)">Fuel (flat)</option>
                                                </select>
                                            </template>
                                            <template x-if="idx >= 2">
                                                <div class="flex items-center gap-1.5 px-1">
                                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 font-medium">Miscellaneous</span>
                                                </div>
                                            </template>
                                        </td>

                                        {{-- DESCRIPTION --}}
                                        <td class="px-2 py-1.5">
                                            <input type="text" x-model="row.description"
                                                   :readonly="row.type === 'Fuel (surcharge)' && idx === 1"
                                                   class="w-full text-[10px] py-1 px-1.5 rounded-md
                                                          border border-slate-200 dark:border-slate-600/40
                                                          bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                          placeholder-slate-300 dark:placeholder-slate-600
                                                          focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400"
                                                   :class="(row.type === 'Fuel (surcharge)' && idx === 1)
                                                            ? 'italic text-slate-400 dark:text-slate-500 bg-slate-50 dark:bg-transparent border-transparent cursor-not-allowed'
                                                            : ''"
                                                   placeholder="Description...">
                                        </td>

                                        {{-- QTY / % --}}
                                        <td class="px-2 py-1.5">
                                            <div class="relative">
                                                <input type="number" step="0.01" x-model="row.qty"
                                                       @focus="$event.target.select()"
                                                       @input="normalizeQuoteRows(quote.customer_rows)"
                                                       class="w-full text-[10px] py-1 px-1.5 rounded-md text-center
                                                              border border-slate-200 dark:border-slate-600/40
                                                              bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                              focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400"
                                                       :placeholder="(row.type === 'Fuel (surcharge)' && idx === 1) ? '%' : '0'">
                                                <template x-if="row.type === 'Fuel (surcharge)' && idx === 1">
                                                    <span class="absolute right-1.5 top-1/2 -translate-y-1/2 text-[9px] font-bold text-indigo-400 pointer-events-none select-none">%</span>
                                                </template>
                                            </div>
                                        </td>

                                        {{-- RATE --}}
                                        <td class="px-2 py-1.5">
                                            <div class="flex items-center gap-0.5 justify-end">
                                                <span class="text-[10px] text-slate-300 dark:text-slate-600 select-none">$</span>
                                                <template x-if="row.type === 'Fuel (surcharge)' && idx === 1">
                                                    <input type="number" step="0.01" x-model="row.rate" readonly placeholder="0.00"
                                                           class="w-20 text-[10px] py-1 px-1 rounded-md text-right
                                                                  border border-dashed border-indigo-200 dark:border-indigo-900/40
                                                                  bg-indigo-50/50 dark:bg-slate-800/20
                                                                  text-indigo-500/70 dark:text-indigo-600/60
                                                                  cursor-not-allowed italic">
                                                </template>
                                                <template x-if="!(row.type === 'Fuel (surcharge)' && idx === 1)">
                                                    <input type="number" step="0.01" x-model="row.rate" placeholder="0.00"
                                                           @input="normalizeQuoteRows(quote.customer_rows)"
                                                           class="w-20 text-[10px] py-1 px-1 rounded-md text-right
                                                                  border border-slate-200 dark:border-slate-600/40
                                                                  bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-200
                                                                  focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400">
                                                </template>
                                            </div>
                                        </td>

                                        {{-- COST (CAD) --}}
                                        <td class="px-2 py-1.5 text-right font-bold text-indigo-600 dark:text-indigo-300"
                                            x-text="'$' + formatMoney(calculateRowAmount(row, quote.customer_rows))">
                                        </td>

                                        {{-- ACTION BUTTONS --}}
                                        <td class="px-1.5 py-1.5">
                                            <template x-if="idx >= 2">
                                                <div class="flex items-center gap-0.5 justify-center">
                                                    <button type="button"
                                                            @click="duplicateQuoteRow('customer', idx)"
                                                            title="Duplicate"
                                                            class="w-5 h-5 flex items-center justify-center rounded-md transition-all
                                                                   text-slate-300 hover:text-indigo-500 hover:bg-indigo-50
                                                                   dark:text-slate-600 dark:hover:text-indigo-400 dark:hover:bg-indigo-950/40">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                                        </svg>
                                                    </button>
                                                    <button type="button"
                                                            @click="quote.customer_rows.splice(idx, 1); normalizeQuoteRows(quote.customer_rows)"
                                                            class="w-5 h-5 flex items-center justify-center rounded-md opacity-0 group-hover:opacity-100 transition-all
                                                                   text-slate-300 hover:text-red-500 hover:bg-red-50
                                                                   dark:text-slate-600 dark:hover:text-red-400 dark:hover:bg-red-950/40">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                                                        </svg>
                                                    </button>
                                                </div>
                                            </template>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-indigo-200 dark:border-indigo-900/30 bg-indigo-50 dark:bg-indigo-950/20">
                                    <td colspan="4" class="px-3 py-2 text-right text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Quote Total</td>
                                    <td class="px-3 py-2 text-right font-black text-[13px] text-indigo-600 dark:text-indigo-400"
                                        x-text="'$' + formatMoney(calculateTotal(quote.customer_rows))"></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

            </div>{{-- END grid --}}
            </fieldset>

            {{-- ════════════════════ MANIFEST STRIP ════════════════════ --}}
            <div class="border-t border-slate-200 dark:border-slate-700/50 bg-white dark:bg-slate-800/20 px-4 py-2.5">
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="flex items-center gap-1.5 text-[9px] font-bold uppercase tracking-widest whitespace-nowrap text-slate-400 dark:text-slate-500">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                        </svg>
                        Manifest Assignments
                    </span>
                    <template x-for="(stop, sIdx) in stops" :key="'ms-' + sIdx">
                        <div class="flex items-center gap-1.5 px-2 py-1 rounded-lg
                                    bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/40">
                            <span class="text-[9px] font-bold text-slate-500 dark:text-slate-400 whitespace-nowrap" x-text="'Stop ' + (sIdx + 1)"></span>
                            <span class="text-[9px] text-slate-300 dark:text-slate-600"
                                  x-text="(stop.shipper?.city || '\u2013') + ' \u2192 ' + (stop.consignee?.city || '\u2013')"></span>
                            {{-- Use :value + @change instead of x-model to avoid integer vs string mismatch --}}
                            <select
                                :value="String(stop.manifest_id || '')"
                                @change="stop.manifest_id = $event.target.value"
                                class="text-[10px] py-0.5 px-1.5 rounded-md
                                       border border-slate-200 dark:border-slate-600/40
                                       bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-200
                                       focus:ring-1 focus:ring-indigo-400 min-w-[110px]">
                                <option value="">No Manifest</option>
                                <template x-for="manifest in manifests" :key="String(manifest.id)">
                                    <option
                                        :value="String(manifest.id)"
                                        :selected="String(stop.manifest_id || '') === String(manifest.id)"
                                        x-text="manifest.code">
                                    </option>
                                </template>
                            </select>
                        </div>
                    </template>
                </div>
            </div>
        </div>{{-- END flex-1 --}}

        {{-- ════════════════════ FOOTER ════════════════════ --}}
        <div class="flex items-center justify-between px-5 py-3 shrink-0
                    border-t border-slate-200 dark:border-slate-700/60
                    bg-slate-50 dark:bg-slate-900/80">
            <p class="text-[10px] italic text-slate-400 dark:text-slate-600 max-w-md">
                <!-- Rows 1 &amp; 2 are fixed (Freight + Fuel). "Add Line Item" appends a Miscellaneous row with copy &amp; delete. -->
            </p>
            <div class="flex items-center gap-2">
                <button type="button" @click="closeQuoteModal()"
                        class="px-4 py-1.5 text-[11px] font-bold rounded-lg transition-all shadow-sm
                               text-slate-500 bg-white border border-slate-300 hover:bg-slate-50 hover:text-slate-700
                               dark:text-slate-400 dark:bg-transparent dark:border-slate-600/60 dark:hover:bg-slate-700/40 dark:hover:text-slate-200">
                    Cancel
                </button>
                <button type="button" @click="submitQuote()" :disabled="submitting"
                        class="flex items-center gap-2 px-5 py-1.5 text-[11px] font-bold rounded-lg transition-all
                               bg-gradient-to-r from-indigo-600 to-indigo-500 text-white
                               hover:from-indigo-700 hover:to-indigo-600
                               shadow-md shadow-indigo-400/30 dark:shadow-indigo-900/50
                               disabled:opacity-60 disabled:cursor-not-allowed">
                    <span x-show="submitting" class="animate-spin">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </span>
                    <svg x-show="!submitting" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                    </svg>
                    {{ $quoteLocked ? 'Save Manifest' : 'Publish Quote' }}
                </button>
            </div>
        </div>

        {{-- New-manifest confirmation: "New" creates a real manifest and assigns it to every stop, so ask first.
             Inline background/z-index: those values aren't in the prebuilt CSS. --}}
        <div x-show="showNewManifestConfirm" x-cloak
             @keydown.escape.window="showNewManifestConfirm = false"
             @click.self="showNewManifestConfirm = false"
             class="absolute inset-0 flex items-center justify-center p-4"
             style="background-color: rgba(15, 23, 42, 0.45); z-index: 20;">
            <div class="w-full max-w-sm overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-xl">
                <div class="px-5 py-4">
                    <h4 class="text-sm font-bold text-slate-800 dark:text-slate-100">Create a new manifest?</h4>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                        A new pending manifest will be created and assigned to every stop on this order.
                    </p>
                </div>
                <div class="flex items-center justify-end gap-2 px-5 py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/80">
                    <button type="button" @click="showNewManifestConfirm = false"
                            class="px-4 py-1.5 text-[11px] font-bold rounded-lg transition-all shadow-sm
                                   text-slate-500 bg-white border border-slate-300 hover:bg-slate-50 hover:text-slate-700
                                   dark:text-slate-400 dark:bg-transparent dark:border-slate-600/60 dark:hover:bg-slate-700/40 dark:hover:text-slate-200">
                        Cancel
                    </button>
                    <button type="button" @click="showNewManifestConfirm = false; createPendingManifest()"
                            class="px-4 py-1.5 text-[11px] font-bold rounded-lg shadow-sm transition-colors bg-emerald-600 text-white hover:bg-emerald-700">
                        Create manifest
                    </button>
                </div>
            </div>
        </div>

    </div>
</div>
