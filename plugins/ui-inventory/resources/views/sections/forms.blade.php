{{-- Form parts as the sign-in, sign-up and setup pages use them. The errors come from the "inventory" error bag (InventoryController::prepare). --}}
<div class="inv-grid">
    <x-ui-inventory::spec label="x-field" source="components/field">
        <x-field name="inv-name" :label="__('Name')" value="Maximiliane" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field, empty with placeholder">
        <x-field name="inv-host" :label="__('SMTP server')" placeholder="smtp.example.org" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field, focus">
        <x-field name="inv-focus" :label="__('Name')" value="Maximiliane" data-inv-force="focus-visible" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field, hint">
        <x-field name="inv-password" type="password" :label="__('Password')" :hint="__('At least 12 characters.')" value="geheim" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field, one error">
        <x-field name="email" id="inv-email" type="email" :label="__('E-mail')" value="maximiliane@" bag="inventory" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field, hint and two errors">
        <x-field name="title" id="inv-title" :label="__('Title')" :hint="__('At least 12 characters.')" bag="inventory" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field, disabled">
        <x-field name="inv-disabled" :label="__('Name')" value="Maximiliane" disabled />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field with options (select)">
        <x-field name="inv-locale" :label="__('Default language')">
            @foreach (\App\Support\Locales::available() as $code => $name)
                <option value="{{ $code }}" @selected($code === app()->getLocale())>{{ $name }}</option>
            @endforeach
        </x-field>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-field, long label and value in a narrow box">
        <div class="inv-narrow">
            <x-field name="inv-long" :label="__('Tell people when they get access').' · '.\Plugins\UiInventory\Fixtures::LONG_WORD" :value="\Plugins\UiInventory\Fixtures::LONG_TITLE" />
        </div>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="textarea.og-input">
        <x-input-label for="inv-text" :value="__('Description')" />
        <textarea id="inv-text" rows="3" class="og-input mt-1.5 w-full">{{ \Plugins\UiInventory\Fixtures::LONG_TITLE }}</textarea>
    </x-ui-inventory::spec>
</div>

<h3 class="inv-sub">Checkbox and choice cards</h3>
<div class="inv-grid">
    <x-ui-inventory::spec label=".og-checkbox off / on / focus / disabled" source="auth/login">
        <div class="inv-stack">
            @foreach ([[], ['checked' => true], ['data-inv-force' => 'focus-visible'], ['disabled' => true, 'checked' => true]] as $i => $attributes)
                <label class="flex items-center gap-2 text-caption text-muted">
                    <input type="checkbox" class="og-checkbox" name="inv-check-{{ $i }}" {{ new \Illuminate\View\ComponentAttributeBag($attributes) }}>
                    {{ __('Keep me logged in') }}
                </label>
            @endforeach
        </div>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-choice: chosen, not chosen, focus" source="components/choice" wide>
        <div class="grid max-w-xl gap-2">
            <x-choice name="inv-content" value="empty" :label="__('Start with an empty gallery')" :description="__('For a gallery you are going to use.')" checked />
            <x-choice name="inv-content" value="demo" :label="__('Add demo content')" :description="__('About 30 generated photos in albums that each show a feature, sample pages, groups, people for every role and a year of activity.')" />
            <x-choice name="inv-content-2" value="demo" :label="__('Add demo content')" :description="__('For a gallery you are going to use.')" data-inv-force="focus-visible" />
        </div>
    </x-ui-inventory::spec>
</div>

<h3 class="inv-sub">Messages</h3>
<div class="inv-grid">
    <x-ui-inventory::spec label="x-auth-session-status" source="components/auth-session-status">
        <x-auth-session-status :status="__('Moved to the trash, can be restored')" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-input-error" source="components/input-error">
        <x-input-error :messages="$errors->getBag('inventory')->get('title')" />
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="x-login-options (plugins' sign-in buttons)" source="components/login-options">
        <x-login-options />
        @if (app(\App\Extensions\LoginOptions::class)->all()->isEmpty())
            <p class="inv-value">No sign-in provider is set up here, so nothing shows.</p>
        @endif
    </x-ui-inventory::spec>
</div>
