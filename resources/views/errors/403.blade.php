{{-- "Forbidden" page in the site's look. Themes can replace it with views/errors/403.blade.php. --}}
<x-notice :title="__('No access')" :heading="__('You don\'t have access to this page')">
    {{ __('Your account does not allow this. If you think it should, ask the people who run this gallery.') }}
</x-notice>
