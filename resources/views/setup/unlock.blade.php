<x-setup.layout :step="$step" :reached="$reached" :title="__('Continue the setup')">
    <p class="mt-3 text-muted">
        {{ __('An administrator account already exists. To continue the setup, log in with it.') }}
    </p>

    <form method="POST" action="{{ route('setup.unlock') }}" class="mt-8 space-y-5">
        @csrf

        <x-field name="email" type="email" :label="__('E-mail')" :value="old('email')" required autofocus autocomplete="username" />
        <x-field name="password" type="password" :label="__('Password')" required autocomplete="current-password" />

        <x-primary-button>{{ __('Continue') }}</x-primary-button>
    </form>
</x-setup.layout>
