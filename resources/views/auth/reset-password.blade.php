{{-- Also used to accept an invitation ($invitation): same fields, its own heading and target. --}}
<x-guest-layout>
    @if ($invitation ?? false)
        <x-slot:title>{{ __('Choose your password') }}</x-slot:title>
        <h1 class="text-heading font-semibold">{{ __('Choose your password') }}</h1>
        <p class="mb-6 mt-2 text-muted">{{ __('Welcome to :site. Choose a password for your account; you are logged in right after.', ['site' => config('app.name')]) }}</p>
    @endif

    <form method="POST" action="{{ ($invitation ?? false) ? route('invitation.store') : route('password.store') }}" class="space-y-4">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <x-field name="email" type="email" :label="__('E-mail')" :value="old('email', $request->email)" required autofocus autocomplete="username" />

        <x-field name="password" type="password" :label="__('Password')" required autocomplete="new-password" />

        <x-field name="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" />

        <div class="flex items-center justify-end">
            <x-primary-button>
                {{ ($invitation ?? false) ? __('Save and log in') : __('Reset password') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
