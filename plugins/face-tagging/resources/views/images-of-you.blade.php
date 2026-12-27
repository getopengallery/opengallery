<x-app-layout :meta="\App\Support\PageMeta::hidden()">
    <x-slot:title>{{ __('face-tagging::faces.images_of_you') }}</x-slot:title>

    <x-slot name="header">
        <x-back-link :href="route('dashboard')">{{ __('My albums') }}</x-back-link>
        <h1 class="text-heading font-semibold">{{ __('face-tagging::faces.images_of_you') }}</h1>
        <p class="mt-2 text-caption text-muted">{{ __('face-tagging::faces.images_of_you_help') }}</p>
    </x-slot>

    <div class="og-container space-y-14">
        @if ($photos->isEmpty())
            <x-block name="empty-state" :message="__('face-tagging::faces.images_of_you_empty')" />
        @else
            <section aria-label="{{ __('Photos') }}">
                <x-block name="photo-grid" :photos="$photos" />
                <div class="mt-14">{{ $photos->links() }}</div>
            </section>
        @endif
    </div>
</x-app-layout>
