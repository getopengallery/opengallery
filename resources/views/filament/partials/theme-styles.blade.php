{{--
    Aligns the Filament admin with the site's design system: the active
    theme's tokens (same .dark switch) and, after Filament's own stylesheet,
    the admin's styles built from resources/css/admin.css.
--}}
<style>{!! app(\App\Extensions\ThemeManager::class)->cssVariables() !!}</style>
<link rel="stylesheet" href="{{ Vite::asset('resources/css/admin.css') }}" data-og-built>
