{{-- A radio shown as a card with a title and a description. Other attributes (x-model) go to the radio. --}}
@props(['name', 'value', 'label', 'description', 'checked' => false])

<label class="flex cursor-pointer gap-3 rounded-og border border-line p-3 has-[:checked]:border-ink">
    <input type="radio" name="{{ $name }}" value="{{ $value }}" @checked($checked)
        {{ $attributes->class('mt-1 border-line bg-canvas text-ink focus:ring-0 focus:ring-offset-0') }}>
    <span>
        <span class="block text-sm font-medium">{{ $label }}</span>
        <span class="block text-caption text-muted">{{ $description }}</span>
    </span>
</label>
