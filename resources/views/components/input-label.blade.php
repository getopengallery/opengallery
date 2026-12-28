@props(['value'])

<label {{ $attributes->merge(['class' => 'block text-caption font-medium text-ink']) }}>
    {{ $value ?? $slot }}
</label>
