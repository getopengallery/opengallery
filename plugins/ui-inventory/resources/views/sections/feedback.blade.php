{{-- Empty states, warnings and people. --}}
<div class="inv-grid">
    <x-ui-inventory::spec label="empty-state, visitor" :source="$inv->source(app(\App\Extensions\ThemeManager::class)->blockView('empty-state'))">
        <x-block name="empty-state" :message="__('There are no public albums yet. Log in to see albums shared with you.')">
            <a href="#" class="og-btn-primary">{{ __('Log in') }}</a>
        </x-block>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="empty-state, no action">
        <x-block name="empty-state" :message="__('No albums have been shared with you yet.')" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-callout (before something risky)" source="components/callout">
        <x-callout>{{ __('Move the selected :items to the trash?', ['items' => \Plugins\UiInventory\Fixtures::LONG_WORD]) }}</x-callout>
    </x-ui-inventory::spec>
</div>

<h3 class="inv-sub">x-avatar: picture or initials, sm / md / lg <span class="inv-source">components/avatar</span></h3>
<div class="inv-stack">
    @foreach ($fx->people()->filter() as $person)
        <div class="inv-row">
            @foreach (['sm', 'md', 'lg'] as $size)
                <div><p class="inv-label">{{ $size }}</p><x-avatar :user="$person" :size="$size" /></div>
            @endforeach
            <div><p class="inv-label">name</p><p class="text-caption font-medium">{{ $person->name }}</p></div>
        </div>
    @endforeach
</div>
