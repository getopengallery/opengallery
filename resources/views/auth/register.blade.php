<x-guest-layout>
    <x-slot:title>{{ __('Create account') }}</x-slot:title>

    <h1 class="text-heading font-semibold">{{ __('Create account') }}</h1>
    <p class="mt-2 text-muted">
        {{ __('Already have one?') }}
        <a href="{{ route('login') }}" class="og-link rounded-og text-ink">{{ __('Log in') }}</a>
    </p>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5">
        @csrf
        <x-honeypot />

        <x-field name="name" type="text" :label="__('Name')" :value="old('name')" required autofocus autocomplete="name" />

        <x-field name="email" type="email" :label="__('E-mail')" :value="old('email')" required autocomplete="username" />

        <x-field name="password" type="password" :label="__('Password')" :hint="__('At least 12 characters.')" required autocomplete="new-password" />

        <x-field name="password_confirmation" type="password" :label="__('Repeat password')" required autocomplete="new-password" />

        <x-primary-button class="w-full py-2.5">{{ __('Create account') }}</x-primary-button>
    </form>

    <x-login-options />
</x-guest-layout>
