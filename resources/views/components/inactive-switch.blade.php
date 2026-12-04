@php $showing = request()->boolean('inactive'); @endphp
<div class="flex justify-end">
    <a href="{{ request()->fullUrlWithQuery(['inactive' => $showing ? null : 1, 'page' => null]) }}"
       class="text-xs font-medium text-gray-500 hover:text-gray-900 dark:hover:text-white">
        {{ $showing ? 'Back to active records' : 'Show inactive' }}
    </a>
</div>
