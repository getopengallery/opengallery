{{--
    Block: album-header (Salon theme). A quiet strip with the owner's links ("Only you see this bar."),
    then the title and description beside a short list of place, year and number of photographs.
    Props: album, photoCount, can (from albums.show).
--}}
@php
    $ownsBar = $can['manage'] || $can['collaborate'];
    $year = ($album->starts_on ?? $album->created_at)?->format('Y');
@endphp

@if (array_filter($can))
    <div class="sl-owner" role="region" aria-label="{{ __('theme-salon::site.tools') }}">
        @if ($ownsBar)
            <span class="sl-owner-note">{{ __('theme-salon::site.only_you') }}</span>
        @endif
        <span class="sl-owner-links">@include('albums.partials.actions', ['album' => $album, 'can' => $can])</span>
    </div>
@endif

<div class="sl-album-head">
    <div>
        @if ($album->parent)
            <a href="{{ route('albums.show', $album->parent) }}" class="sl-back">{{ $album->parent->title }}</a>
        @endif
        @if ($album->isCollection())
            <p class="sl-kicker">{{ __('Collection') }}</p>
        @endif
        <h1>{{ $album->title }}</h1>
        @if ($album->description)
            <p class="sl-lede">{{ $album->description }}</p>
        @endif
    </div>

    <dl class="sl-facts">
        @if ($album->place)
            <dt>{{ __('theme-salon::site.place') }}</dt><dd>{{ $album->place }}</dd>
        @endif
        @if ($year)
            <dt>{{ __('theme-salon::site.year') }}</dt><dd>{{ $year }}</dd>
        @endif
        <dt>{{ __('theme-salon::site.photographs') }}</dt><dd>{{ \Illuminate\Support\Number::format($photoCount) }}</dd>
        @if ($album->visibility !== \App\Enums\Visibility::Public)
            <dt>{{ __('theme-salon::site.visibility') }}</dt><dd>{{ $album->visibility->getLabel() }}</dd>
        @endif
    </dl>
</div>
