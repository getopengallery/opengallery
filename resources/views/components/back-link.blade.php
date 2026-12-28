{{-- The way back up from a page: a chevron and the name of the page above. --}}
@props(['href'])

<a href="{{ $href }}" {{ $attributes->class('mb-3 inline-flex items-start gap-1 rounded-og py-0.5 text-caption text-muted hover:text-ink max-sm:py-3') }}>
    <svg class="h-5 w-5 shrink-0 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M12 5l-5 5 5 5"/></svg>
    {{ $slot }}
</a>
