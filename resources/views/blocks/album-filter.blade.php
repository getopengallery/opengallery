{{--
    Block: album-filter. Tag chips above the albums on the home page; choosing one reloads it with ?tag=.
    A form of buttons, so it works without JavaScript. Props: tags (the tags a visitor may see), tag (the chosen one or null).
--}}
<form method="get" action="{{ route('home') }}" role="group" aria-label="{{ __('Filter albums') }}" class="flex flex-wrap gap-2">
    <button type="submit" name="tag" value="" aria-pressed="{{ $tag ? 'false' : 'true' }}"
            class="rounded-full border border-line px-3.5 py-1 text-sm text-ink hover:border-ink aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-canvas">{{ __('All') }}</button>
    @foreach ($tags as $chip)
        <button type="submit" name="tag" value="{{ $chip->name }}" aria-pressed="{{ $tag?->is($chip) ? 'true' : 'false' }}"
                class="rounded-full border border-line px-3.5 py-1 text-sm text-ink hover:border-ink aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-canvas">{{ $chip->name }}</button>
    @endforeach
</form>
