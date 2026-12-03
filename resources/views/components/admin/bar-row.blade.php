{{-- A list row: a label over a bar showing its share (0 to 1) of the largest, and a figure (the slot). --}}
@props(['label', 'share', 'url' => null])

<li class="og-bar-row">
    <span class="og-bar-label">
        @if ($url)
            <a href="{{ $url }}" class="og-link">{{ $label }}</a>
        @else
            <span>{{ $label }}</span>
        @endif
        <span class="og-bar" style="--share: {{ round($share * 100) }}%" aria-hidden="true"></span>
    </span>
    <span class="og-num">{{ $slot }}</span>
</li>
