{{--
    One overlay at a time on a real site page: the phone menu, the account menu, a dialog or the
    lightbox. The script at the end opens it the way a visitor would (a click, or the event the
    page itself sends) and then puts the state the frame name asks for.
--}}
@php
    $photos = $fx->photos(8);
    $preview = \App\Support\PhotoGridItems::from($photos)->first()['lightbox']['src'] ?? null;
@endphp

<x-app-layout>
    <x-slot:title>{{ $frame }}</x-slot:title>

    <x-slot:header>
        <h1 class="text-heading og-display">{{ $fx->album()?->title ?? __('Albums') }}</h1>
    </x-slot:header>

    <div class="og-container">
        @if (str_starts_with($frame, 'lightbox'))
            <x-block name="photo-grid" :photos="$photos" />
        @elseif ($frame === 'modal')
            <div class="max-w-xl">@include('profile.partials.delete-user-form', ['ownedAlbums' => $fx->albums(3), 'uploadedPhotos' => 12])</div>
        @elseif ($frame === 'crop')
            <x-crop-dialog name="inventory" :ratio="1" round :title="__('Position your picture')" />
        @elseif ($frame === 'focus')
            <x-focus-dialog name="inventory" />
        @else
            <x-block name="album-grid" :albums="$fx->albums()" />
        @endif
    </div>

    <script>
        window.addEventListener('load', () => setTimeout(() => {
            const frame = @js($frame);
            const lightbox = () => Alpine.$data(document.querySelector('[x-data^="ogLightbox"]'));

            if (frame === 'menu') document.querySelector('[aria-controls=site-menu]')?.click();
            if (frame === 'account') document.querySelector('header button[aria-expanded]:not([aria-controls])')?.click();
            if (frame === 'modal') window.dispatchEvent(new CustomEvent('open-modal', { detail: 'confirm-user-deletion' }));
            if (frame === 'crop' || frame === 'focus') window.dispatchEvent(new CustomEvent('og-image-dialog', { detail: { name: 'inventory', src: @js($preview), value: null } }));

            if (frame.startsWith('lightbox')) {
                document.querySelector('[x-data^="ogLightbox"] a')?.click();
                setTimeout(() => {
                    const state = lightbox();
                    if (frame === 'lightbox-info') state.infoOpen = true;
                    if (frame === 'lightbox-slideshow') state.togglePlay();
                    if (frame === 'lightbox-loading') state.ready = false;
                    if (frame === 'lightbox-error') state.saveFailed = true;
                    if (frame === 'lightbox-full') state.full = true;
                }, 400);
            }
        }, 100));
    </script>
</x-app-layout>
