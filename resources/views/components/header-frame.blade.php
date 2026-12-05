{{--
    The behaviour every site-header layout shares: the phone menu's open state
    and the header colour scope (.og-header). Opening the menu moves the focus
    to its first entry; Escape (which hands the focus back to the menu button)
    or a click or tap outside the header closes it. Layouts only arrange logo,
    links and tools, with blocks.partials.menu-button and menu-panel for the menu.
--}}
{{-- The timeout lets x-show reveal the panel first: a hidden link cannot take the focus. --}}
<header x-data="{ open: false }"
    x-init="$watch('open', (value) => value && setTimeout(() => $el.querySelector('#site-menu :is(a, button)')?.focus(), 50))"
    @click.outside="open = false"
    @keydown.escape.window="if (open && $el.querySelector('#site-menu')?.contains(document.activeElement)) $el.querySelector('[aria-controls=site-menu]')?.focus(); open = false"
    {{ $attributes->class('og-header') }}>
    {{ $slot }}
</header>
