<x-guest-layout>
    <x-slot:title>{{ __('Forgot password?') }}</x-slot:title>

    <h1 class="text-heading font-semibold">{{ __('Forgot password?') }}</h1>
    <p class="mt-2 text-muted">{{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}</p>

    <x-auth-session-status class="mt-6" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5">
        @csrf
        <x-honeypot />

        <x-field name="email" type="email" :label="__('E-mail')" :value="old('email')" required autofocus />

        <x-primary-button class="w-full py-2.5">{{ __('Send reset link') }}</x-primary-button>
    </form>
</x-guest-layout>
