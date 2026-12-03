<x-notice :title="__('Link expired')" :heading="__('This link has expired')">
    {{ __('":album" was shared until :date. Ask the person who sent you the link for access.', ['album' => $album->title, 'date' => \App\Support\DateFormat::dateTime($album->access_expires_at)]) }}
</x-notice>
