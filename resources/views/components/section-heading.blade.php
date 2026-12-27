{{-- Heading of a section, with an optional line below it (text, or the slot). Other attributes go to the heading. --}}
@props(['title', 'text' => null])

<header>
    <h2 {{ $attributes->class('text-title font-semibold text-ink') }}>{{ $title }}</h2>
    @if ($text || $slot->isNotEmpty())
        <p class="mt-1 max-w-[60ch] text-caption text-muted">{{ $text ?? $slot }}</p>
    @endif
</header>
