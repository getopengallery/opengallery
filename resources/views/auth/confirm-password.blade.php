<x-guest-layout>
    <x-slot:title>{{ __('Confirm password') }}</x-slot:title>

    <h1 class="text-heading font-semibold">{{ __('Confirm password') }}</h1>
    <p class="mt-2 text-muted">{{ __('This is a secure area of the application. Please confirm your password before continuing.') }}</p>

    <form method="POST" action="{{ route('password.confirm') }}" class="mt-8 space-y-5">
        @csrf

        <x-field name="password" type="password" :label="__('Password')" required autocomplete="current-password" />

        <x-primary-button class="w-full py-2.5">{{ __('Confirm') }}</x-primary-button>
    </form>
</x-guest-layout>
