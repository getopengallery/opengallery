{{-- The "Images of you" entry next to Favorites on "My albums". --}}
<x-block name="pinned-tile" :href="route('face-tagging.images-of-you')" :title="__('face-tagging::faces.images_of_you')" :count="$count" :photo="$cover"
    icon="M10 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm-7 7a7 7 0 0 1 14 0H3Z" />
