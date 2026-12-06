{{-- Documentation at the very end of the sidebar, in no group (Filament always puts ungrouped entries first). --}}
@if (\App\Filament\Pages\Documentation::canAccess())
    <ul class="fi-sidebar-nav-groups og-sidebar-end">
        <x-filament-panels::sidebar.group :items="\App\Filament\Pages\Documentation::getNavigationItems()" :collapsible="false" />
    </ul>
@endif
