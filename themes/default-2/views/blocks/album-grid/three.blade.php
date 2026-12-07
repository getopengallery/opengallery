{{-- Block: album-grid, variant "three" (Default 2). Three albums per row with generous gaps. Chosen with the "Album tiles" setting. Props: albums. --}}
<ul role="list" class="grid grid-cols-1 gap-x-7 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
    {{ $slot ?? '' }}
    @foreach ($albums as $album)
        <li><x-block name="album-tile" :album="$album" /></li>
    @endforeach
</ul>
