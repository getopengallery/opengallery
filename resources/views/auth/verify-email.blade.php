<x-guest-layout>
    <x-slot:title>{{ __('Verify your e-mail address') }}</x-slot:title>

    <h1 class="text-heading font-semibold">{{ __('Verify your e-mail address') }}</h1>
    <p class="mt-2 text-muted">{{ __('Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.') }}</p>

    <x-auth-session-status class="mt-6" :status="session('status') === 'verification-link-sent' ? __('A new verification link has been sent to the email address you provided during registration.') : null" />

    <form method="POST" action="{{ route('verification.send') }}" class="mt-8">
        @csrf

        <x-primary-button class="w-full py-2.5">{{ __('Resend e-mail') }}</x-primary-button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf

        <button type="submit" class="og-link rounded-og text-caption text-muted hover:text-ink">{{ __('Log out') }}</button>
    </form>
</x-guest-layout>
