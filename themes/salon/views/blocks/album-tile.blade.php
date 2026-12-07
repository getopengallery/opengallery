{{-- Block: album-tile (Salon theme). The cover at its own proportions in a square cell; number, title and the "Line under the title" setting (year, place and year, photo count or nothing) underneath. Props: album. --}}
@php($line = \App\Support\Theme::option('meta_line', 'year'))
<a href="{{ route('albums.show', $album) }}" class="sl-cell">
    <span class="sl-frame">
        <x-cover-image :photo="$album->coverPhoto" sizes="(min-width: 1024px) 25vw, 50vw" class="sl-cover">
            <svg viewBox="0 0 24 18" class="sl-empty" aria-hidden="true"><rect x="5" y="4" width="14" height="10" fill="currentColor"/></svg>
        </x-cover-image>
    </span>

    <span class="sl-meta">
        <span class="sl-no" aria-hidden="true"></span>
        <span class="sl-title">
            {{ $album->title }}
            @if ($album->showsPasswordLock(auth()->user()))
                <svg viewBox="0 0 20 20" class="sl-lock" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="{{ __('Needs a password') }}"><rect x="4" y="9" width="12" height="8" rx="1"/><path d="M7 9V6.5a3 3 0 0 1 6 0V9"/></svg>
            @endif
        </span>
        @if ($line === 'year')
            <span class="sl-year">{{ ($album->starts_on ?? $album->created_at)?->format('Y') }}</span>
        @elseif ($line === 'place')
            <span class="sl-year">{{ collect([$album->place, ($album->starts_on ?? $album->created_at)?->format('Y')])->filter()->implode(', ') }}</span>
        @elseif ($line === 'count')
            <span class="sl-year" aria-hidden="true">{{ $album->photos_count ?? 0 }}</span>
        @endif
    </span>

    @if ($collaboratorRole = $album->collaboratorRole(auth()->user()))
        <span class="sl-role">{{ __('Your role: :role', ['role' => $collaboratorRole->getLabel()]) }}</span>
    @endif
    <span class="sr-only">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $album->photos_count ?? 0) }}</span>
</a>
