{{-- "Page expired" page in the site's look. Themes can replace it with views/errors/419.blade.php. --}}
<x-notice :title="__('Page expired')" :heading="__('This page has expired')">
    {{ __('Reload the page and try again.') }}
</x-notice>
