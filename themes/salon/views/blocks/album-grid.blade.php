{{-- Block: album-grid (Salon theme). A quiet index of square cells, numbered. The column count is the "Columns" setting. Props: albums. --}}
<ul role="list" class="sl-index">
    {{ $slot ?? '' }}
    @foreach ($albums as $album)
        <li><x-block name="album-tile" :album="$album" /></li>
    @endforeach
</ul>
