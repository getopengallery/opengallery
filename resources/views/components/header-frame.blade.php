{{--
    The behaviour every site-header layout shares: the phone menu's open state
    (closed by Escape) and the header colour scope (.og-header). Layouts only
    arrange logo, links and tools, with blocks.partials.menu-button and
    menu-panel for the menu.
--}}
<header x-data="{ open: false }" @keydown.escape.window="open = false" {{ $attributes->class('og-header') }}>
    {{ $slot }}
</header>
