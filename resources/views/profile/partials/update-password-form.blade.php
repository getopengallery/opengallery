<section>
    <header>
        <h2 class="text-title font-semibold text-ink">
            {{ __('Change password') }}
        </h2>

        <p class="mt-1 text-sm text-muted">
            {{ __('Ensure your account is using a long, random password to stay secure.') }}
        </p>
    </header>

    <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('put')

        <x-field name="current_password" id="update_password_current_password" bag="updatePassword" type="password" :label="__('Current password')"
            autocomplete="current-password" />

        <x-field name="password" id="update_password_password" bag="updatePassword" type="password" :label="__('New password')" autocomplete="new-password" />

        <x-field name="password_confirmation" id="update_password_password_confirmation" bag="updatePassword" type="password" :label="__('Confirm password')"
            autocomplete="new-password" />

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            <x-saved-note for="password-updated" />
        </div>
    </form>
</section>
