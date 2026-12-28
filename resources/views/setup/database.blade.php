<x-setup.layout :step="$step" :reached="$reached" :title="__('Database')">
    <p class="mt-3 text-muted">
        {{ __('OpenGallery keeps albums, accounts and settings in a database. Create one in your hosting panel and enter its details here. They are saved in the server configuration file (.env).') }}
    </p>

    @if ($ready)
        <x-auth-session-status class="mt-6" :status="__('The database is set up. Save again only if you want to switch to another database.')" />
    @endif

    @php
        $labels = [
            'mysql' => [__('MySQL'), __('The usual choice on web hosting.')],
            'mariadb' => [__('MariaDB'), __('If your host offers MariaDB.')],
            'sqlite' => [__('SQLite (for trying out)'), __('A single file in the database folder. No setup needed; for testing and small private galleries.')],
        ];
    @endphp

    <form method="POST" action="{{ route('setup.database') }}" class="mt-8 space-y-6" x-data="{ connection: @js(old('connection', $values['connection'])) }">
        @csrf

        <fieldset>
            <legend class="text-caption font-medium text-ink">{{ __('Database type') }}</legend>
            <div class="mt-2 grid gap-2">
                @foreach ($drivers as $driver)
                    <x-choice name="connection" :value="$driver" x-model="connection" :label="$labels[$driver][0]"
                        :description="$labels[$driver][1]" :checked="old('connection', $values['connection']) === $driver" />
                @endforeach
            </div>
            <x-input-error :messages="$errors->get('connection')" class="mt-2" />
        </fieldset>

        <div class="space-y-5" x-show="connection !== 'sqlite'">
            <div class="grid gap-5 sm:grid-cols-[minmax(0,1fr)_7rem]">
                <x-field name="host" :label="__('Server')" :value="old('host', $values['host'])" />
                <x-field name="port" type="number" :label="__('Port')" min="1" max="65535" :value="old('port', $values['port'])" />
            </div>
            <x-field name="database" :label="__('Database name')" :value="old('database', $values['database'])" />
            <x-field name="username" :label="__('User name')" autocomplete="off" :value="old('username', $values['username'])" />
            <x-field name="password" type="password" :label="__('Password')" autocomplete="new-password" />
        </div>

        <div>
            <x-primary-button>{{ __('Set up database') }}</x-primary-button>
            <p class="mt-2 text-caption text-muted">{{ __('Creating the tables can take a moment.') }}</p>
        </div>
    </form>
</x-setup.layout>
