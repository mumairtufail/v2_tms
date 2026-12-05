{{--
    Active / inactive switch. Switching off asks first; switching on is immediate.
    `fields` are posted with the request. Without `editable` only the state shows.
--}}
@props(['action', 'on', 'name', 'fields' => [], 'editable' => true, 'message' => 'You can switch it on again later.'])
<div {{ $attributes->class('inline-flex items-center align-middle') }} x-data @click.stop>
    @if(! $editable)
        <span class="px-2 py-0.5 text-xs rounded-full {{ $on ? 'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400' : 'bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400' }}">{{ $on ? 'Active' : 'Inactive' }}</span>
    @else
        <form method="POST" action="{{ $action }}" class="inline-flex">
            @csrf
            @foreach($fields as $field => $value)
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endforeach
            <button type="{{ $on ? 'button' : 'submit' }}" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}"
                @if($on) @click="$dispatch('open-modal', '{{ $name }}')" @endif
                title="{{ $on ? 'Deactivate' : 'Activate' }}"
                class="group inline-flex items-center gap-2 rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/50">
                <span class="relative inline-block h-5 w-9 shrink-0 rounded-full transition-colors {{ $on ? 'bg-primary-600 group-hover:bg-primary-700' : 'bg-gray-300 dark:bg-gray-700 group-hover:bg-gray-400' }}">
                    <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition-transform {{ $on ? 'translate-x-4' : 'translate-x-0' }}"></span>
                </span>
                <span class="w-12 text-left text-xs font-medium {{ $on ? 'text-gray-700 dark:text-gray-300' : 'text-gray-400' }}">{{ $on ? 'Active' : 'Inactive' }}</span>
            </button>
        </form>

        @if($on)
        <x-confirm-modal name="{{ $name }}" title="Make inactive">
            <p class="text-sm text-left whitespace-normal font-normal text-gray-600 dark:text-gray-400">{{ $message }}</p>
            <x-slot name="footer">
                <button type="button" @click="$dispatch('close-modal', '{{ $name }}')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-lg">Cancel</button>
                <form method="POST" action="{{ $action }}">
                    @csrf
                    @foreach($fields as $field => $value)
                        <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="px-3 py-1.5 text-sm bg-amber-600 hover:bg-amber-700 text-white rounded-lg">Deactivate</button>
                </form>
            </x-slot>
        </x-confirm-modal>
        @endif
    @endif
</div>
