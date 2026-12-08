{{-- Every collection the home page lists, at /collections. --}}
<x-app-layout>
    <x-slot:title>{{ __('Collections') }}</x-slot:title>

    <x-slot name="header">
        <x-back-link :href="route('home')">{{ __('Albums') }}</x-back-link>
        <h1 class="text-heading font-semibold">{{ __('Collections') }}</h1>
    </x-slot>

    <div class="og-container">
        @if ($collections->isEmpty())
            <x-block name="empty-state" :message="__('There are no collections here yet.')" />
        @else
            <x-block name="album-grid" :albums="$collections" />
            <div class="mt-14">{{ $collections->links() }}</div>
        @endif
    </div>
</x-app-layout>
