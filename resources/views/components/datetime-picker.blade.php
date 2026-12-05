{{--
    24-Hour DateTime Picker  –  <x-datetime-picker x-model="someVar" @change="handler()" />
    Value in/out: "YYYY-MM-DDTHH:mm"  (drop-in for datetime-local)
    No AM/PM, no external libraries.
--}}
<div
    x-data="{
        value:   '',
        open:    false,
        dateVal: '',
        selH:    null,
        selM:    null,

        init() {
            this._parse(this.value);
            this.$watch('value', v => this._parse(v));
            this.$watch('open', isOpen => {
                if (!isOpen) return;
                this.$nextTick(() => this._scrollToSelected());
            });
        },

        _parse(v) {
            if (!v) { this.dateVal = ''; this.selH = null; this.selM = null; return; }
            const parts = String(v).split('T');
            this.dateVal = parts[0] || '';
            if (parts[1]) {
                const t = parts[1].split(':');
                const h = parseInt(t[0]), m = parseInt(t[1] ?? 0);
                if (!isNaN(h)) this.selH = h;
                if (!isNaN(m)) this.selM = m;
            }
        },

        _scrollToSelected() {
            const itemH = 36;
            const hEl = this.$el.querySelector('.dtp-hour-scroll');
            const mEl = this.$el.querySelector('.dtp-min-scroll');
            if (hEl && this.selH !== null)
                hEl.scrollTop = Math.max(0, this.selH * itemH - hEl.clientHeight / 2 + itemH / 2);
            if (mEl && this.selM !== null) {
                const mIdx = Math.round(this.selM / 5);
                mEl.scrollTop = Math.max(0, mIdx * itemH - mEl.clientHeight / 2 + itemH / 2);
            }
        },

        onDateChange() { this._save(); },

        // A date picked without a time takes the caller's data-default-time (HH:mm)
        _applyDefaultTime() {
            const parts = String(this.$root.dataset.defaultTime || '').split(':');
            const h = parseInt(parts[0]), m = parseInt(parts[1] ?? 0);
            if (isNaN(h)) return;
            this.selH = h;
            this.selM = isNaN(m) ? 0 : m;
        },

        pickH(h) {
            this.selH = h;
            if (this.selM === null) this.selM = 0;
            this._save();
        },

        pickM(m) {
            this.selM = m;
            if (this.selH === null) this.selH = 0;
            this._save();
            this.open = false;
        },

        // Sent from the component root, never from the date input: $dispatch there
        // re-triggered the input's own change handler and froze the page.
        _emitChange() {
            const root = this.$root;
            this.$nextTick(() => root.dispatchEvent(new CustomEvent('change', { bubbles: true })));
        },

        _save() {
            if (!this.dateVal) {
                if (this.value) {
                    this.value = '';
                    this._emitChange();
                }
                return;
            }
            if (this.selH === null) this._applyDefaultTime();
            const hh = this.selH !== null ? String(this.selH).padStart(2,'0') : '00';
            const mm = this.selM !== null ? String(this.selM).padStart(2,'0') : '00';
            this.value = this.dateVal + 'T' + hh + ':' + mm;
            this._emitChange();
        },

        clear() {
            this.value = ''; this.dateVal = '';
            this.selH = null; this.selM = null;
            this.open = false;
            this._emitChange();
        },

        get timeLabel() {
            return this.selH === null
                ? '--:--'
                : String(this.selH).padStart(2,'0') + ':' + String(this.selM ?? 0).padStart(2,'0');
        }
    }"
    x-modelable="value"
    {{ $attributes->class(['relative block w-full']) }}
>
    {{-- ── Trigger row ──────────────────────────────────────── --}}
    <div class="flex items-center gap-1.5">

        {{-- Date – native input (no AM/PM issue with date) --}}
        <input type="date"
               x-model="dateVal"
               @change.stop="onDateChange()"
               class="flex-1 min-w-0 text-sm px-2.5 py-1.5
                      bg-white dark:bg-gray-800
                      border border-gray-200 dark:border-gray-700
                      dark:text-gray-300 rounded-lg
                      focus:outline-none focus:ring-2 focus:ring-primary-500/30 focus:border-primary-500
                      transition-all cursor-pointer">

        {{-- Time button --}}
        <button type="button" @click="open = !open"
                class="flex items-center gap-1.5 px-2.5 py-1.5 shrink-0
                       bg-white dark:bg-gray-800
                       border border-gray-200 dark:border-gray-700
                       rounded-lg hover:border-primary-400
                       focus:outline-none focus:ring-2 focus:ring-primary-500/30 focus:border-primary-500
                       transition-all cursor-pointer select-none">
            <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span x-text="timeLabel" class="text-sm font-medium tabular-nums whitespace-nowrap"
                  :class="selH === null ? 'text-gray-400' : 'text-gray-800 dark:text-gray-100'"></span>
            <svg class="w-3 h-3 text-gray-400 transition-transform duration-200" :class="open ? 'rotate-180' : ''"
                 fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </button>
    </div>

    <p x-show="selH !== null && !dateVal" x-cloak
       class="mt-1 text-[11px] font-medium text-amber-600 dark:text-amber-400">
        Pick a date to save this time.
    </p>

    {{-- ── Time dropdown ───────────────────────────────────── --}}
    <div x-show="open" x-cloak @click.outside="open = false"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 -translate-y-1"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-1"
         class="absolute z-50 top-full mt-1.5 right-0
                bg-white dark:bg-gray-800
                border border-gray-200 dark:border-gray-700
                rounded-xl shadow-xl overflow-hidden w-44">

        {{-- Column headers --}}
        <div class="flex border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50">
            <div class="flex-1 py-1.5 text-center text-[10px] font-bold text-gray-400 uppercase tracking-widest">Hour</div>
            <div class="w-px bg-gray-100 dark:bg-gray-700"></div>
            <div class="flex-1 py-1.5 text-center text-[10px] font-bold text-gray-400 uppercase tracking-widest">Min</div>
        </div>

        {{-- Scrollable columns --}}
        <div class="flex">
            {{-- Hours 00–23 --}}
            <div class="dtp-hour-scroll flex-1 h-52 overflow-y-auto overscroll-contain py-1">
                @for ($h = 0; $h < 24; $h++)
                <button type="button" @click="pickH({{ $h }})"
                        :class="selH === {{ $h }}
                            ? 'bg-primary-500 text-white font-bold mx-1 rounded-lg'
                            : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/60'"
                        class="w-[calc(100%-8px)] mx-1 h-9 text-sm tabular-nums text-center transition-colors rounded-lg">
                    {{ str_pad($h, 2, '0', STR_PAD_LEFT) }}
                </button>
                @endfor
            </div>

            <div class="w-px bg-gray-100 dark:bg-gray-700 self-stretch"></div>

            {{-- Minutes 00–55 (every 5 min) --}}
            <div class="dtp-min-scroll flex-1 h-52 overflow-y-auto overscroll-contain py-1">
                @for ($m = 0; $m < 60; $m += 5)
                <button type="button" @click="pickM({{ $m }})"
                        :class="selM === {{ $m }}
                            ? 'bg-primary-500 text-white font-bold mx-1 rounded-lg'
                            : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/60'"
                        class="w-[calc(100%-8px)] mx-1 h-9 text-sm tabular-nums text-center transition-colors rounded-lg">
                    {{ str_pad($m, 2, '0', STR_PAD_LEFT) }}
                </button>
                @endfor
            </div>
        </div>

        {{-- Footer --}}
        <div class="border-t border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50">
            <button type="button" @click="clear()"
                    class="w-full py-1.5 text-[10px] text-gray-400
                           hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20
                           transition-colors text-center">
                Clear
            </button>
        </div>
    </div>
</div>
