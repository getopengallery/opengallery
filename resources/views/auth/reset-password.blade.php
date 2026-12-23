{{-- Also used to accept an invitation ($invitation): same fields, its own heading and target. --}}
<x-guest-layout>
    @php
        $heading = ($invitation ?? false) ? __('Choose your password') : __('Choose a new password');
    @endphp

    <x-slot:title>{{ $heading }}</x-slot:title>

    <h1 class="text-heading font-semibold">{{ $heading }}</h1>
    <p class="mt-2 text-muted">{{ ($invitation ?? false)
        ? __('Welcome to :site. Choose a password for your account; you are logged in right after.', ['site' => config('app.name')])
        : __('Set a new password for your account, then log in with it.') }}</p>

    <form method="POST" action="{{ ($invitation ?? false) ? route('invitation.store') : route('password.store') }}" class="mt-8 space-y-5">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <x-field name="email" type="email" :label="__('E-mail')" :value="old('email', $request->email)" required autofocus autocomplete="username" />

        <x-field name="password" type="password" :label="__('Password')" :hint="__('At least 12 characters.')" required autocomplete="new-password" />

        <x-field name="password_confirmation" type="password" :label="__('Repeat password')" required autocomplete="new-password" />

        <x-primary-button class="w-full py-2.5">{{ ($invitation ?? false) ? __('Save and log in') : __('Reset password') }}</x-primary-button>
    </form>
</x-guest-layout>
