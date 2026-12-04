@php
    $portrait = $getRecord()->faces->first();
    $portrait?->setRelation('persona', $getRecord());
@endphp

<div class="fi-ta-text">
    @if ($portrait)
        @include('face-tagging::face', ['face' => $portrait, 'cropWidth' => '3.5rem'])
    @endif
</div>
