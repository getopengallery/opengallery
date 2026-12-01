{{--
    A built script of the admin ($entry: resources/js/admin/*.js). A classic
    script, not a module: Alpine components must be registered before Alpine
    starts. It stays loaded across page changes (data-navigate-once); page.js
    reloads the page when an update changed one of them (data-og-built).
--}}
<script src="{{ Vite::asset($entry) }}" data-navigate-once data-og-built></script>
