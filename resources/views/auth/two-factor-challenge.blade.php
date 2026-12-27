<x-guest-layout>
    <x-slot:title>{{ __('Two-factor sign-in') }}</x-slot:title>

    <h1 class="text-heading font-semibold">{{ __('Enter your code') }}</h1>
    <p class="mt-2 text-muted">{{ __('Enter the code your authenticator app shows. Without your phone, use one of your recovery codes.') }}</p>

    <form method="POST" action="{{ route('two-factor.challenge') }}" class="mt-8 space-y-5">
        @csrf

        <x-field name="code" :label="__('Code or recovery code')" required autofocus
            autocomplete="one-time-code" autocapitalize="off" autocorrect="off" spellcheck="false" />

        <x-primary-button class="w-full py-2.5">{{ __('Log in') }}</x-primary-button>
    </form>

    <p class="mt-6 text-caption">
        <a class="text-muted underline hover:text-ink" href="{{ route('login', ['local' => 1]) }}">{{ __('Back to log in') }}</a>
    </p>
</x-guest-layout>
