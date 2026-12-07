<x-app-layout :meta="\App\Support\PageMeta::hidden()">
    <x-slot:title>{{ __('Profile') }}</x-slot:title>

    <x-slot name="header">
        <h1 class="text-heading font-semibold">{{ __('Profile') }}</h1>
    </x-slot>

    <div class="og-container">
        <div class="max-w-xl divide-y divide-line [&>*]:py-10 [&>*:first-child]:pt-0">
            <div>@include('profile.partials.update-avatar-form')</div>
            <div>@include('profile.partials.update-profile-information-form')</div>
            <div>@include('profile.partials.update-password-form')</div>
            <div>@include('profile.partials.two-factor')</div>
            @if (\App\Support\UserSessions::available())
                <div>@include('profile.partials.sessions')</div>
            @endif
            <div>@include('profile.partials.app-passwords')</div>
            {{-- No wrapper: the partial prints its own section, or nothing (no empty row between two lines). --}}
            @include('profile.partials.linked-accounts')
            @if ($uploadedPhotos > 0)
                <div>@include('profile.partials.download-photos')</div>
            @endif
            <div>@include('profile.partials.delete-user-form')</div>
        </div>
    </div>
</x-app-layout>
