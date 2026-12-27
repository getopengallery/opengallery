{{-- One specimen: a label (and the file that drew it), then the real component. --}}
@props(['label', 'source' => null, 'wide' => false])

<div {{ $attributes->class(['inv-spec', 'inv-wide' => $wide]) }}>
    <p class="inv-label">{{ $label }}@if ($source)<span class="inv-source">{{ $source }}</span>@endif</p>
    {{ $slot }}
</div>
