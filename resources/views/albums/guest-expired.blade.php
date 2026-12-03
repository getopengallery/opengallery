<x-notice :title="__('Link expired')" :heading="__('This link no longer works')">
    {{ __('Your access to ":album" has ended. Ask the person who shared it with you for access.', ['album' => $album->title]) }}
</x-notice>
