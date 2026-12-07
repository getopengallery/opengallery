{{--
    Block: auth-shell (Scrapbook 2 theme). The login, registration and password
    forms on a white sheet taped to the page, with a handwritten note underneath.
--}}
@php($caption = \App\Support\Theme::option('auth_caption', __('theme-scrapbook-2::site.auth_caption')))

<div class="sb-auth">
    <div class="og-container flex h-20 items-center">
        <a href="{{ route('home') }}" class="sb-logo-sticker"><x-application-logo /></a>
    </div>

    <div class="sb-auth-stage">
        <div class="sb-auth-card">
            <span class="sb-tape" aria-hidden="true"></span>
            {{ $slot }}
        </div>

        <p class="sb-auth-caption">{{ $caption }}</p>
    </div>
</div>
