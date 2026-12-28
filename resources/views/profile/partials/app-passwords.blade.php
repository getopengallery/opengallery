{{-- Passwords for apps such as WebDAV (App\Support\AppPasswords); the account password never works there. --}}
<section>
    <x-section-heading :title="__('App passwords')"
        :text="__('Apps such as WebDAV sign in with an app password, never with your account password. Make one per app, so you can revoke it on its own.')" />

    @if (session('status') === 'app-password-created' && session('app_password'))
        <div class="mt-4" role="status">
            <x-field name="new_app_password" :label="__('Your new app password')" :hint="__('Copy it now: it is not shown again. Sign in with your e-mail address and this password.')"
                :value="session('app_password')" readonly x-data="" x-on:focus="$el.select()" class="font-mono" />
        </div>
    @elseif (session('status') === 'app-password-deleted')
        <p class="mt-4 text-caption text-muted" role="status">{{ __('App password revoked.') }}</p>
    @endif

    @if ($user->appPasswords->isNotEmpty())
        <ul class="mt-6 divide-y divide-line">
            @foreach ($user->appPasswords as $appPassword)
                <li class="flex items-center justify-between gap-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-ink">{{ $appPassword->name }}</p>
                        <p class="text-caption text-muted">
                            {{ $appPassword->last_used_at
                                ? __('Last used :time', ['time' => $appPassword->last_used_at->diffForHumans()])
                                : __('Never used') }}
                        </p>
                    </div>

                    <form method="POST" action="{{ route('profile.app-passwords.destroy', $appPassword->id) }}">
                        @csrf
                        @method('DELETE')
                        <x-secondary-button type="submit">{{ __('Revoke') }}</x-secondary-button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <x-secondary-button
        class="mt-4"
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'create-app-password')"
    >{{ __('Create app password') }}</x-secondary-button>

    <x-modal name="create-app-password" :show="$errors->createAppPassword->isNotEmpty()" focusable>
        <form method="post" action="{{ route('profile.app-passwords.store') }}" class="p-6">
            @csrf

            <x-section-heading id="create-app-password-title" class="pe-10" :title="__('Create app password')"
                :text="__('Name it after the app or device that uses it. Enter your password to confirm.')" />

            <div class="mt-6 space-y-4">
                <x-field name="name" id="app_password_name" bag="createAppPassword" :label="__('Name')" :value="old('name')" maxlength="100" required />
                <x-field name="current_password" id="app_password_current_password" bag="createAppPassword" type="password" :label="__('Password')" autocomplete="current-password" />
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <x-secondary-button x-on:click="$dispatch('close')">{{ __('Cancel') }}</x-secondary-button>
                <x-primary-button>{{ __('Create app password') }}</x-primary-button>
            </div>
        </form>
    </x-modal>
</section>
