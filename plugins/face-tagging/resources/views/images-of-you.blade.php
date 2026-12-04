<x-app-layout :meta="\App\Support\PageMeta::hidden()">
    <x-slot:title>{{ __('face-tagging::faces.images_of_you') }}</x-slot:title>

    <x-slot name="header">
        <div class="space-y-2">
            <p class="text-caption text-muted"><a href="{{ route('dashboard') }}" class="hover:text-ink hover:underline">{{ __('My albums') }}</a></p>
            <h1 class="text-heading font-semibold">{{ __('face-tagging::faces.images_of_you') }}</h1>
            <p class="text-sm text-muted">{{ __('face-tagging::faces.images_of_you_help') }}</p>
        </div>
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
