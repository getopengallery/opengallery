{{-- Block: album-grid (Salon theme). A quiet index of square cells, numbered. The column count is the "Columns" setting. Props: albums. Numbers carry on across pages. --}}
<ul role="list" class="sl-index" style="counter-reset: sl {{ max(($albums instanceof \Illuminate\Contracts\Pagination\Paginator ? $albums->firstItem() : 1) - 1, 0) }}">
    {{ $slot ?? '' }}
    @foreach ($albums as $album)
        <li><x-block name="album-tile" :album="$album" /></li>
    @endforeach
</ul>
