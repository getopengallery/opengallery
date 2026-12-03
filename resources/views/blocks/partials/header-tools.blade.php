{{-- Notification bell and, if the theme offers it, the light / dark switch of a site header. --}}
<x-notification-bell />
@if (\App\Support\Theme::enabled('header_mode_toggle'))
    <x-theme-mode-toggle />
@endif
