{{--
    Block: album-filter. Tag chips above the albums on the home page; choosing one reloads it with ?tag=.
    A form of buttons, so it works without JavaScript. Phones: one row that scrolls sideways, the chosen chip scrolled into view. Props: tags (the tags a visitor may see), tag (the chosen one or null).
--}}
<form method="get" action="{{ route('home') }}" role="group" aria-label="{{ __('Filter albums') }}" x-data x-init="const chip = $el.querySelector('[aria-pressed=true]'); if (chip && $el.scrollWidth > $el.clientWidth) { $el.scrollLeft = chip.offsetLeft - ($el.clientWidth - chip.offsetWidth) / 2 }"
      class="relative -m-1 flex flex-nowrap gap-2 overflow-x-auto p-1 [-ms-overflow-style:none] [scrollbar-width:none] sm:m-0 sm:flex-wrap sm:overflow-visible sm:p-0 [&::-webkit-scrollbar]:hidden">
    <button type="submit" name="tag" value="" aria-pressed="{{ $tag ? 'false' : 'true' }}"
            class="inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-full border border-line px-3.5 py-1 text-caption text-ink transition-colors hover:border-ink aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-canvas sm:min-h-0">{{ __('All') }}</button>
    @foreach ($tags as $chip)
        <button type="submit" name="tag" value="{{ $chip->name }}" aria-pressed="{{ $tag?->is($chip) ? 'true' : 'false' }}"
                class="inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-full border border-line px-3.5 py-1 text-caption text-ink transition-colors hover:border-ink aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-canvas sm:min-h-0">{{ $chip->name }}</button>
    @endforeach
</form>
