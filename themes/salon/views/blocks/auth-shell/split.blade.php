{{-- Block: auth-shell, layout "Beside a photograph" (Salon theme): the form on the wall, the photograph whole beside it with the caption below as a wall label (wide screens only). --}}
@php
    $image = \App\Support\Theme::image('auth_image');
    $caption = \App\Support\Theme::option('auth_caption');
@endphp

<div class="sl-auth-split">
    <div class="flex flex-col">
        <div class="flex h-16 items-center px-4 sm:px-8">
            <a href="{{ route('home') }}" class="rounded-og"><x-application-logo /></a>
        </div>
        <div class="flex flex-1 items-start justify-center px-4 pt-[6vh] sm:items-center sm:pt-0">
            <div class="w-full max-w-sm pb-24">
                {{ $slot }}
            </div>
        </div>
    </div>

    @if ($image)
        <figure class="sl-auth-figure">
            <img src="{{ $image }}" alt="" class="sl-print" decoding="async">
            @if (filled($caption))
                <figcaption>{{ $caption }}</figcaption>
            @endif
        </figure>
    @endif
</div>
