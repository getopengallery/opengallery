{{-- A note beside a Save button that fades after two seconds, shown when the session status is $for. --}}
@props(['for'])

@if (in_array(session('status'), (array) $for, true))
    <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)"
       role="status" {{ $attributes->class('text-caption text-muted') }}>{{ $slot->isEmpty() ? __('Saved.') : $slot }}</p>
@endif
