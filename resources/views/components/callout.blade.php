{{-- A box that warns before something risky or destructive. --}}
<div {{ $attributes->class('rounded-og border border-danger/40 p-4 text-caption text-ink [overflow-wrap:anywhere] max-sm:hyphens-auto') }}>
    {{ $slot }}
</div>
