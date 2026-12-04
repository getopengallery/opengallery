{{--
    A face in the grid, in the media library's tile markup (og-pick). Unnamed
    faces: clicking opens the photo, Ignore and Name sit in the top corners.
    A person's faces ($selectable): clicking selects, for the "Actions" menu,
    and the eye opens the photo.
--}}
@php
    $face = $getRecord();
    $key = (string) $face->getKey();
    $photo = $face->photo;
    $title = $photo->title ?: __('Untitled');
    $label = $face->persona
        ? __('face-tagging::faces.face_of', ['name' => $face->persona->label, 'photo' => $title])
        : __('face-tagging::faces.unnamed_face', ['photo' => $title]);
    $url = auth()->user()?->can('view', $photo) ? \App\Filament\Resources\Photos\PhotoResource::detailUrl($photo) : null;
    $tag = $selectable ? 'button' : ($url ? 'a' : 'span');
@endphp

<div class="og-pick is-compact"
     @if ($selectable) x-bind:class="{ 'is-selected': isRecordSelected(@js($key)), 'is-selecting': getSelectedRecordsCount() > 0 }" @endif>
    <{{ $tag }} class="og-pick-photo"
        @if ($selectable)
            type="button"
            x-on:click.prevent.stop="toggleSelectedRecord(@js($key))"
            x-bind:aria-pressed="isRecordSelected(@js($key)) ? 'true' : 'false'"
            aria-label="{{ __('Select :title', ['title' => $label]) }}"
        @elseif ($url)
            href="{{ $url }}"
            aria-label="{{ __('Open details of :title', ['title' => $title]) }}"
        @else
            role="img"
            aria-label="{{ $label }}"
        @endif
    >
        @include('face-tagging::face', ['face' => $face])

        {{-- Only real titles: a line of "Untitled" on every tile would just cover faces. --}}
        @if (filled($photo->title))
            <span class="og-pick-caption" title="{{ $photo->title }}">{{ $photo->title }}</span>
        @endif

        @if ($selectable)
            <span class="og-pick-mark" aria-hidden="true">
                <svg class="fi-icon fi-size-md" aria-hidden="true"><use href="#og-icon-check"/></svg>
            </span>
        @endif
    </{{ $tag }}>

    @if (! $selectable)
        <button type="button"
                class="og-pick-open og-face-ignore"
                wire:click="mountAction('ignoreFace', { face: {{ (int) $key }} })"
                title="{{ __('face-tagging::faces.not_a_face') }}"
                aria-label="{{ __('face-tagging::faces.ignore_face', ['photo' => $title]) }}">
            <x-filament::icon icon="heroicon-o-eye-slash" />
        </button>
        <button type="button"
                class="og-pick-open"
                wire:click="mountAction('nameFace', { face: {{ (int) $key }} })"
                title="{{ __('face-tagging::faces.name_faces') }}"
                aria-label="{{ __('face-tagging::faces.name_face', ['photo' => $title]) }}">
            <x-filament::icon icon="heroicon-o-user-plus" />
        </button>
    @elseif ($url)
        <a href="{{ $url }}"
           class="og-pick-open"
           x-on:click.stop
           title="{{ __('Open details') }}"
           aria-label="{{ __('Open details of :title', ['title' => $title]) }}">
            <svg class="fi-icon fi-size-md" aria-hidden="true"><use href="#og-icon-eye"/></svg>
        </a>
    @endif
</div>
