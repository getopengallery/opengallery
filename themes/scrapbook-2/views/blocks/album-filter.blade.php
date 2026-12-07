{{-- Block: album-filter (Scrapbook 2 theme). Round chips with a thick line; the chosen one is inked in. Props: tags, tag. --}}
<form method="get" action="{{ route('home') }}" role="group" aria-label="{{ __('Filter albums') }}" class="sb-chips">
    <button type="submit" name="tag" value="" class="sb-chip" aria-pressed="{{ $tag ? 'false' : 'true' }}">{{ __('All') }}</button>
    @foreach ($tags as $chip)
        <button type="submit" name="tag" value="{{ $chip->name }}" class="sb-chip" aria-pressed="{{ $tag?->is($chip) ? 'true' : 'false' }}">{{ $chip->name }}</button>
    @endforeach
</form>
