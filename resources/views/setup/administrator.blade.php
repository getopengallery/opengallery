<x-setup.layout :step="$step" :reached="$reached" :title="__('Administrator')">
    @if ($existing)
        <p class="mt-3 text-muted">{{ __('Your administrator account is ready:') }}</p>
        <p class="mt-4 rounded-og bg-surface px-4 py-3">
            <span class="font-medium">{{ $existing->name }}</span>
            <span class="block text-caption text-muted">{{ $existing->email }}</span>
        </p>
        <p class="mt-4 text-caption text-muted">{{ __('More people can be added later in the admin area under Users.') }}</p>
        <a href="{{ route('setup.site') }}" class="og-btn-primary mt-8">{{ __('Continue') }}</a>
    @else
        <p class="mt-3 text-muted">
            {{ __('Create the first account. It becomes the super administrator, who can do everything in the gallery. Its e-mail address counts as confirmed.') }}
        </p>

        <form method="POST" action="{{ route('setup.administrator') }}" class="mt-8 space-y-5">
            @csrf

            <x-field name="name" :label="__('Name')" :value="old('name')" required autofocus autocomplete="name" />
            <x-field name="email" type="email" :label="__('E-mail')" :value="old('email')" required autocomplete="username" />
            <x-field name="password" type="password" :label="__('Password')" :hint="__('At least 12 characters.')" required autocomplete="new-password" />
            <x-field name="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" />

            <x-primary-button>{{ __('Create administrator') }}</x-primary-button>
        </form>
    @endif
</x-setup.layout>
