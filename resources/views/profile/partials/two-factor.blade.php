{{-- Two-factor sign-in with an authenticator app (App\Support\TwoFactor). --}}
@php
    $enabled = $user->hasEnabledTwoFactorAuthentication();
    $settingUp = \App\Support\TwoFactor::isSettingUp($user);
@endphp

<section id="two-factor">
    <x-section-heading :title="__('Two-factor sign-in')"
        :text="__('After your password, a code from an app on your phone is asked for. A stolen password is then not enough to sign in.')" />

    @if (session('status') === 'two-factor-off')
        <p class="mt-4 text-caption text-muted" role="status">{{ __('Two-factor sign-in is off.') }}</p>
    @endif

    @if ($enabled)
        <p class="mt-4 font-medium text-ink">{{ __('Two-factor sign-in is on.') }}</p>

        @if (session('showRecoveryCodes'))
            <div class="mt-4 rounded-og border border-line bg-surface p-4 text-caption" role="status">
                <p class="font-semibold text-ink">{{ __('Save your recovery codes') }}</p>
                <p class="mt-1 text-muted">{{ __('Each code signs you in once if you lose your phone. Keep them somewhere safe: they are only shown now.') }}</p>
                <ul class="mt-3 grid gap-1 font-mono text-ink sm:grid-cols-2">
                    @foreach ($user->recoveryCodes() as $code)
                        <li>{{ $code }}</li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="mt-1 text-caption text-muted">{{ trans_choice('You have :count recovery code left.|You have :count recovery codes left.', count($user->recoveryCodes())) }}</p>
        @endif

        <div class="mt-4 flex flex-wrap gap-3">
            <x-secondary-button x-data="" x-on:click.prevent="$dispatch('open-modal', 'two-factor-codes')">{{ __('New recovery codes') }}</x-secondary-button>
            <x-danger-button x-data="" x-on:click.prevent="$dispatch('open-modal', 'two-factor-off')">{{ __('Turn off two-factor sign-in') }}</x-danger-button>
        </div>

        @include('profile.partials.two-factor-password', [
            'name' => 'two-factor-codes',
            'bag' => 'twoFactorCodes',
            'action' => route('profile.two-factor.recovery-codes'),
            'method' => 'post',
            'title' => __('Create new recovery codes?'),
            'text' => __('Your old recovery codes stop working. Enter your password to confirm.'),
            'button' => __('New recovery codes'),
        ])

        @include('profile.partials.two-factor-password', [
            'name' => 'two-factor-off',
            'bag' => 'twoFactorOff',
            'action' => route('profile.two-factor.destroy'),
            'method' => 'delete',
            'title' => __('Turn off two-factor sign-in?'),
            'text' => __('Your password alone will then sign you in. Enter your password to confirm.'),
            'button' => __('Turn off two-factor sign-in'),
        ])
    @elseif ($settingUp)
        <p class="mt-4 text-caption text-ink">{{ __('Scan this QR code with an authenticator app, then enter the code the app shows.') }}</p>

        {{-- White in every theme: scanners need a light border around a QR code. --}}
        <div class="mt-4 inline-block rounded-og bg-white p-4" role="img" aria-label="{{ __('QR code for your authenticator app') }}">
            {!! $user->twoFactorQrCodeSvg() !!}
        </div>

        <p class="mt-3 text-caption text-muted">
            {{ __('Cannot scan it? Enter this key in the app:') }}
            <code class="break-all font-mono text-ink">{{ \App\Support\TwoFactor::setUpKey($user) }}</code>
        </p>

        <form method="post" action="{{ route('profile.two-factor.confirm') }}" class="mt-6 space-y-4">
            @csrf
            <x-field name="code" id="two_factor_code" bag="twoFactorConfirm" :label="__('Code from the app')" inputmode="numeric" autocomplete="one-time-code" required />

            <div class="flex gap-3">
                <x-primary-button>{{ __('Turn on two-factor sign-in') }}</x-primary-button>
                <x-secondary-button type="submit" form="two-factor-cancel">{{ __('Cancel') }}</x-secondary-button>
            </div>
        </form>

        <form id="two-factor-cancel" method="post" action="{{ route('profile.two-factor.destroy') }}">
            @csrf
            @method('delete')
        </form>
    @else
        <x-secondary-button class="mt-4" x-data="" x-on:click.prevent="$dispatch('open-modal', 'two-factor-set-up')">{{ __('Set up two-factor sign-in') }}</x-secondary-button>

        @include('profile.partials.two-factor-password', [
            'name' => 'two-factor-set-up',
            'bag' => 'twoFactorSetUp',
            'action' => route('profile.two-factor.store'),
            'method' => 'post',
            'title' => __('Set up two-factor sign-in?'),
            'text' => __('You need an authenticator app on your phone. Enter your password to continue.'),
            'button' => __('Continue'),
        ])
    @endif
</section>
