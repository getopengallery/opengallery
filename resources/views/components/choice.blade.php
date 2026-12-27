{{-- A radio shown as a card with a title and a description. Other attributes (x-model) go to the radio. --}}
@props(['name', 'value', 'label', 'description', 'checked' => false])

<label class="flex cursor-pointer gap-3 rounded-og border border-line p-3 has-[:checked]:border-ink has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ink">
    <input type="radio" name="{{ $name }}" value="{{ $value }}" @checked($checked)
        {{ $attributes->class('mt-1 border-muted/80 bg-canvas text-ink focus:ring-0 focus:ring-offset-0') }}>
    <span>
        <span class="block text-caption font-medium">{{ $label }}</span>
        <span class="block text-caption text-muted">{{ $description }}</span>
    </span>
</label>
