{{-- A person's face in the list of people, the size of the media library's list thumbnails. --}}
@php
    $portrait = $getRecord()->faces->first();
    $portrait?->setRelation('persona', $getRecord());
@endphp

<div class="fi-ta-image">
    <span class="og-face-portrait">
        @if ($portrait)
            @include('face-tagging::face', [
                'face' => $portrait,
                'alt' => __('face-tagging::faces.face_of', ['name' => $getRecord()->label, 'photo' => $portrait->photo->title ?: __('Untitled')]),
            ])
        @endif
    </span>
</div>
