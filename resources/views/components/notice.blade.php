{{-- A page that only tells visitors something and leads back to the gallery. --}}
@props(['title', 'heading'])

<x-guest-layout>
    <x-slot:title>{{ $title }}</x-slot:title>

    <h1 class="text-heading font-semibold">{{ $heading }}</h1>
    <p class="mt-2 text-muted">{{ $slot }}</p>

    <a href="{{ route('home') }}" class="og-btn-secondary mt-8">{{ __('Go to the gallery') }}</a>
</x-guest-layout>
