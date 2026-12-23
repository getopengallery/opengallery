{{-- "Too many requests" page in the site's look. Themes can replace it with views/errors/429.blade.php. --}}
<x-notice :title="__('Too many requests')" :heading="__('Please slow down')">
    {{ __('You tried too often. Wait a moment, then try again.') }}
</x-notice>
