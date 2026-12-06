<x-app-layout :meta="filled($search ?? null) ? \App\Support\PageMeta::hidden() : null">
    <x-slot:title>{{ __('Albums') }}</x-slot:title>

    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="text-heading font-semibold">{{ __('Albums') }}</h1>
            @if ($search !== '' || $albums->isNotEmpty() || ($collections ?? collect())->isNotEmpty())
                <x-block name="album-search" :query="$search" />
            @endif
        </div>
    </x-slot>

    @include('albums.partials.list')
</x-app-layout>
