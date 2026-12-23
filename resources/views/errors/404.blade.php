{{-- "Not found" page in the site's look. Themes can replace it with views/errors/404.blade.php. --}}
<x-notice :title="__('Page not found')" :heading="__('This page does not exist')">
    {{ __('It may have moved, or the link is wrong.') }}
</x-notice>
