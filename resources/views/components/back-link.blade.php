{{-- The way back up from a page: a chevron and the name of the page above. --}}
@props(['href'])

<a href="{{ $href }}" {{ $attributes->class('mb-3 inline-flex items-center gap-1 rounded-og text-caption text-muted hover:text-ink max-sm:inline-flex max-sm:min-h-11 max-sm:items-center') }}>
    <svg class="h-4 w-4 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M12 5l-5 5 5 5"/></svg>
    {{ $slot }}
</a>
