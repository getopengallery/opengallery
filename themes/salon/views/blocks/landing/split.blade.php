{{-- Block: landing, layout "Text and image" (Salon theme): the text on the left, the photograph whole on the wall beside it (below it on phones), never cropped. --}}
@php($image = \App\Support\Theme::image('landing_image'))

<section class="sl-landing-split">
    <div class="max-w-xl">
        @include('blocks.partials.landing-copy')
    </div>

    @if ($image)
        <img src="{{ $image }}" alt="" class="sl-print" fetchpriority="high" decoding="async">
    @endif
</section>
