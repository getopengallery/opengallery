{{-- Block: landing, layout "Full-screen image" (Salon theme): the photograph fills the window like the featured photograph, under the transparent header (salon.css), with the text at the bottom left. --}}
@php($image = \App\Support\Theme::image('landing_image'))

<section class="sl-hero sl-landing-hero">
    @if ($image)
        <img src="{{ $image }}" alt="" class="sl-hero-img" fetchpriority="high" decoding="async">
    @endif

    <div class="sl-landing-copy">
        <div class="max-w-xl">
            @include('blocks.partials.landing-copy', ['inverse' => true])
        </div>
    </div>
</section>
