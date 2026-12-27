<x-app-layout :meta="\App\Support\PageMeta::hidden()">
    <x-slot:title>{{ __('Favorites') }}</x-slot:title>

    <x-slot name="header">
        <x-back-link :href="route('dashboard')">{{ __('My albums') }}</x-back-link>
        <h1 class="text-heading font-semibold">{{ __('Favorites') }}</h1>
        <p class="mt-2 text-caption text-muted">{{ __('Only you can see this album. Photos leave it when you remove the heart, or when you can no longer see them.') }}</p>
    </x-slot>

    <div class="og-container space-y-14">
        @if ($photos->isEmpty())
            <x-block name="empty-state" :message="__('Photos you mark with the heart in the photo viewer appear here.')">
                <a href="{{ route('home') }}" class="og-btn-secondary">{{ __('Browse albums') }}</a>
            </x-block>
        @else
            <section aria-label="{{ __('Photos') }}">
                <x-block name="photo-grid" :photos="$photos" />
                <div class="mt-14">{{ $photos->links() }}</div>
            </section>
        @endif
    </div>
</x-app-layout>
