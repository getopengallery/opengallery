{{--
    A face in the grid, built like the media library's tile
    (filament.tables.media-tile): clicking selects it, the eye opens the photo.
--}}
@php
    $face = $getRecord();
    $key = (string) $face->getKey();
    $photo = $face->photo;
    $label = $face->persona
        ? __('face-tagging::faces.face_of', ['name' => $face->persona->label, 'photo' => $photo->title ?: __('Untitled')])
        : __('face-tagging::faces.unnamed_face', ['photo' => $photo->title ?: __('Untitled')]);
@endphp

<div class="og-pick is-compact"
     x-bind:class="{ 'is-selected': isRecordSelected(@js($key)), 'is-selecting': getSelectedRecordsCount() > 0 }">
    <button type="button"
            class="og-pick-photo"
            x-on:click.prevent.stop="toggleSelectedRecord(@js($key))"
            x-bind:aria-pressed="isRecordSelected(@js($key)) ? 'true' : 'false'"
            aria-label="{{ __('Select :title', ['title' => $label]) }}">
        @include('face-tagging::face', ['face' => $face])

        {{-- Only real titles: a line of "Untitled" on every tile would just cover faces. --}}
        @if (filled($photo->title))
            <span class="og-pick-caption" title="{{ $photo->title }}">{{ $photo->title }}</span>
        @endif

        <span class="og-pick-mark" aria-hidden="true">
            <svg class="fi-icon fi-size-md" aria-hidden="true"><use href="#og-icon-check"/></svg>
        </span>
    </button>

    @if (auth()->user()?->can('view', $photo))
        <a href="{{ \App\Filament\Resources\Photos\PhotoResource::detailUrl($photo) }}"
           class="og-pick-open"
           x-on:click.stop
           title="{{ __('Open details') }}"
           aria-label="{{ __('Open details of :title', ['title' => $photo->title ?: __('Untitled')]) }}">
            <svg class="fi-icon fi-size-md" aria-hidden="true"><use href="#og-icon-eye"/></svg>
        </a>
    @endif
</div>
