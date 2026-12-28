{{-- Every button kind in every state. data-inv-force: the screenshot script forces that pseudo-class (CDP), so hover and focus are the real styles. --}}
@php
    $states = ['default' => [], 'hover' => ['data-inv-force' => 'hover'], 'focus' => ['data-inv-force' => 'focus-visible'], 'pressed' => ['data-inv-force' => 'active'], 'disabled' => ['disabled' => true], 'busy' => ['aria-busy' => 'true']];
    $kinds = ['og-btn-primary' => __('Save'), 'og-btn-secondary' => __('Cancel'), 'og-btn-danger' => __('Delete account')];
@endphp

@foreach ($kinds as $class => $text)
    <h3 class="inv-sub">.{{ $class }} <span class="inv-source">resources/css/app.css · x-{{ ['og-btn-primary' => 'primary', 'og-btn-secondary' => 'secondary', 'og-btn-danger' => 'danger'][$class] }}-button</span></h3>
    <div class="inv-row">
        @foreach ($states as $state => $attributes)
            <div>
                <p class="inv-label">{{ $state }}</p>
                <button type="button" class="{{ $class }}" {{ new \Illuminate\View\ComponentAttributeBag($attributes) }}>{{ $text }}</button>
            </div>
        @endforeach
        <div>
            <p class="inv-label">as link</p>
            <a href="#" class="{{ $class }}">{{ $text }}</a>
        </div>
    </div>
@endforeach

<h3 class="inv-sub">Long labels in a narrow box</h3>
<div class="inv-narrow inv-row">
    <x-primary-button>{{ __('Tell people when they get access') }}</x-primary-button>
    <x-secondary-button>{{ \Plugins\UiInventory\Fixtures::LONG_WORD }}</x-secondary-button>
    <x-danger-button>{{ __('Delete every album') }}</x-danger-button>
</div>

<h3 class="inv-sub">.og-icon-btn (header and lightbox tools)</h3>
<div class="inv-row">
    @foreach (['default' => [], 'hover' => ['data-inv-force' => 'hover'], 'focus' => ['data-inv-force' => 'focus-visible']] as $state => $attributes)
        <div>
            <p class="inv-label">{{ $state }}</p>
            <button type="button" class="og-icon-btn text-muted hover:bg-surface hover:text-ink" aria-label="{{ __('Search') }}" {{ new \Illuminate\View\ComponentAttributeBag($attributes) }}>
                <svg viewBox="0 0 20 20" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="M13 13l4 4"/></svg>
            </button>
        </div>
    @endforeach
    <div><p class="inv-label">x-theme-mode-toggle</p><x-theme-mode-toggle /></div>
    <div><p class="inv-label">x-notification-bell (real count)</p><x-notification-bell /></div>
</div>

<h3 class="inv-sub">Links</h3>
<div class="inv-grid">
    <x-ui-inventory::spec label="x-back-link" source="components/back-link">
        <x-back-link href="#">{{ \Plugins\UiInventory\Fixtures::LONG_TITLE }}</x-back-link>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-back-link, hover">
        <x-back-link href="#" data-inv-force="hover">{{ __('Albums') }}</x-back-link>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-back-link, focus">
        <x-back-link href="#" data-inv-force="focus-visible">{{ __('Albums') }}</x-back-link>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-dropdown-link" source="components/dropdown-link">
        <x-dropdown-link href="#">{{ __('Profile') }}</x-dropdown-link>
        <x-dropdown-link href="#" data-inv-force="hover">{{ __('Log out') }}</x-dropdown-link>
    </x-ui-inventory::spec>
</div>
