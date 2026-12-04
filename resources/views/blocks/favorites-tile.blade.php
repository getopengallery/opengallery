{{-- Block: favorites-tile. The "Favorites" entry among the albums on "My albums", drawn by pinned-tile. Props: favorites (paginator of the person's favourite photos). --}}
<x-block name="pinned-tile" :href="route('favorites.index')" :title="__('Favorites')" :count="$favorites->total()" :photo="$favorites->first()"
    icon="M10 17.5s-6.5-3.9-6.5-8.6A3.6 3.6 0 0 1 10 6.6a3.6 3.6 0 0 1 6.5 2.3c0 4.7-6.5 8.6-6.5 8.6Z" />
