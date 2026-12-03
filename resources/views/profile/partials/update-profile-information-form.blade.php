{{-- In a variable: the text has double quotes, which an attribute cannot hold. --}}
@php
    $currentPasswordHint = __('Needed to change your e-mail address. If you only sign in through a provider, first set a password with "Forgot your password?" on the login page.');
@endphp

<section>
    <header>
        <h2 class="text-title font-semibold text-ink">
            {{ __('Profile information') }}
        </h2>

        <p class="mt-1 text-sm text-muted">
            {{ __("Update your account's profile information, email address and language.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <x-field name="name" type="text" :label="__('Name')" :value="old('name', $user->name)" required autofocus autocomplete="name" />

        <div x-data="{ email: @js(old('email', $user->email)), saved: @js($user->email) }">
            <x-field name="email" type="email" :label="__('E-mail')" :value="old('email', $user->email)" x-model="email" required autocomplete="username" />

            <div class="mt-4" x-show="email !== saved" x-cloak>
                <x-field name="current_password" id="profile_current_password" type="password" :label="__('Current password')"
                    :hint="$currentPasswordHint"
                    x-bind:required="email !== saved" x-bind:disabled="email === saved" autocomplete="current-password" />
            </div>

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-ink">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="og-link rounded-og text-sm text-muted hover:text-ink">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-muted">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <x-field name="locale" :label="__('Language')">
            <option value="">{{ __('Site default (:language)', ['language' => \App\Support\Locales::name(\App\Support\Locales::default())]) }}</option>
            @foreach (\App\Support\Locales::available() as $code => $name)
                <option value="{{ $code }}" lang="{{ str_replace('_', '-', $code) }}" @selected(old('locale', $user->locale) === $code)>{{ $name }}</option>
            @endforeach
        </x-field>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            <x-saved-note for="profile-updated" />
        </div>
    </form>
</section>
