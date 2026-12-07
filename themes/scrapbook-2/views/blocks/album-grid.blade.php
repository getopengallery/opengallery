{{-- Block: album-grid (Scrapbook 2 theme). Polaroid tiles on a pinboard, tilted as far as the "Tilt" setting says. Props: albums. --}}
<ul role="list" class="sb-board sb-wobble">
    {{ $slot ?? '' }}
    @foreach ($albums as $album)
        <li><x-block name="album-tile" :album="$album" /></li>
    @endforeach
</ul>
