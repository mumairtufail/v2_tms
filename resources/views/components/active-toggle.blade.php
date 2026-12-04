@props(['type', 'record'])
@php
    $inactive = $record->isInactive();
    $modal = "active-{$type}-{$record->id}";
    $action = route('v2.active.'.$type, ['company' => app('current.company')->slug, 'id' => $record->id]);
@endphp
<div {{ $attributes->class('inline-flex items-center gap-1.5 align-middle') }} x-data @click.stop>
    @if($inactive)
        <span class="px-2 py-0.5 text-[10px] font-medium rounded-full bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400">Inactive</span>
    @endif
    @if(auth()->user()->hasPermission($record->activeModule(), 'delete'))
        @if($inactive)
            <form method="POST" action="{{ $action }}" class="inline-flex">
                @csrf
                <input type="hidden" name="active" value="1">
                <button type="submit" class="text-xs font-medium text-green-600 hover:text-green-700">Activate</button>
            </form>
        @else
            <button type="button" @click="$dispatch('open-modal', '{{ $modal }}')" class="text-xs font-medium text-gray-400 hover:text-amber-600">Deactivate</button>
            <x-confirm-modal name="{{ $modal }}" title="Make inactive">
                <p class="text-sm text-left whitespace-normal text-gray-600 dark:text-gray-400">It will no longer be offered for anything new. You can activate it again later.</p>
                <x-slot name="footer">
                    <button type="button" @click="$dispatch('close-modal', '{{ $modal }}')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-lg">Cancel</button>
                    <form method="POST" action="{{ $action }}">
                        @csrf
                        <input type="hidden" name="active" value="0">
                        <button type="submit" class="px-3 py-1.5 text-sm bg-amber-600 hover:bg-amber-700 text-white rounded-lg">Deactivate</button>
                    </form>
                </x-slot>
            </x-confirm-modal>
        @endif
    @endif
</div>
