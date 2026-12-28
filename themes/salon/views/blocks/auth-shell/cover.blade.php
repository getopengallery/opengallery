{{-- Block: auth-shell, layout "On a photograph" (Salon theme): the photograph fills the window, the form sits on a square panel of the wall, and the caption is in the corner as on the featured photograph. --}}
@php
    $image = \App\Support\Theme::image('auth_image');
    $caption = \App\Support\Theme::option('auth_caption');
@endphp

<div class="sl-auth-cover">
    @if ($image)
        <img src="{{ $image }}" alt="" class="sl-hero-img" decoding="async">
    @endif

    <div class="flex flex-1 items-center justify-center px-4 py-10">
        <div class="sl-auth-panel">
            <a href="{{ route('home') }}" class="mb-8 inline-block rounded-og"><x-application-logo /></a>
            {{ $slot }}
        </div>
    </div>

    @if ($image && filled($caption))
        <p class="sl-hero-caption">{{ $caption }}</p>
    @endif
</div>
