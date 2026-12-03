<x-setup.layout :step="$step" :reached="$reached" :title="__('Demo content')">
    <p class="mt-3 text-muted">
        {{ __('Start with an empty gallery, or add demo content to see what OpenGallery can do.') }}
    </p>

    <form method="POST" action="{{ route('setup.finish') }}" class="mt-8 space-y-6" x-data="{ content: @js(old('content', 'empty')), busy: false }" x-on:submit="busy = true">
        @csrf

        <fieldset>
            <legend class="sr-only">{{ __('Content') }}</legend>
            <div class="grid gap-2">
                <x-choice name="content" value="empty" x-model="content" :label="__('Start with an empty gallery')"
                    :description="__('For a gallery you are going to use.')" :checked="old('content', 'empty') === 'empty'" />
                <x-choice name="content" value="demo" x-model="content" :label="__('Add demo content')"
                    :description="__('About 30 generated photos in albums that each show a feature, sample pages, groups, people for every role and a year of activity.')"
                    :checked="old('content') === 'demo'" />
            </div>
            <x-input-error :messages="$errors->get('content')" class="mt-2" />
        </fieldset>

        <div x-show="content === 'demo'" x-cloak class="rounded-og border border-danger/40 px-4 py-3 text-sm">
            <p class="font-medium">{{ __('Only for trying things out') }}</p>
            <p class="mt-1 text-muted">
                {{ __('The demo adds accounts with the password ":password", one of them an administrator. Do not add it to a gallery on the internet, or delete those accounts afterwards under Users.', ['password' => \Database\Seeders\DemoSeeder::PASSWORD]) }}
            </p>
            <p class="mt-1 text-muted">{{ __('Adding it takes up to a few minutes. Keep this page open.') }}</p>
        </div>

        <div class="flex items-center gap-3">
            <x-primary-button x-bind:disabled="busy">{{ __('Finish setup') }}</x-primary-button>
            <span x-show="busy" x-cloak class="text-sm text-muted" role="status">{{ __('Working…') }}</span>
        </div>
    </form>
</x-setup.layout>
