{{-- Block: empty-state. Props: message, (optional) slot for an action. --}}
<div class="mx-auto max-w-md px-6 py-16 text-center">
    <p class="text-muted">{{ $message }}</p>
    @if (! $slot->isEmpty())
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
