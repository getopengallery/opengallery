<section>
    <x-section-heading :title="__('Change password')"
        :text="__('Ensure your account is using a long, random password to stay secure.')" />

    <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('put')

        <x-field name="current_password" id="update_password_current_password" bag="updatePassword" type="password" :label="__('Current password')"
            autocomplete="current-password" />

        <x-field name="password" id="update_password_password" bag="updatePassword" type="password" :label="__('New password')" :hint="__('At least 12 characters.')" autocomplete="new-password" />

        <x-field name="password_confirmation" id="update_password_password_confirmation" bag="updatePassword" type="password" :label="__('Repeat password')"
            autocomplete="new-password" />

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            <x-saved-note for="password-updated" />
        </div>
    </form>
</section>
