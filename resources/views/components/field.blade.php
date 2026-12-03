{{--
    A form field: label, input, hint and error, tied together for screen readers.
    Other attributes go to the input; with a slot (the options) it is a select.
--}}
@props(['name', 'label', 'hint' => null, 'id' => null, 'bag' => 'default'])

@php
    $id ??= $name;
    $messages = $errors->getBag($bag)->get($name);
    // Named $attributes: Blade only forwards a bag of that name to <x-text-input>.
    $attributes = $attributes->class('mt-1.5 w-full')->merge(array_filter([
        'id' => $id,
        'name' => $name,
        'aria-describedby' => implode(' ', array_filter([$hint ? $id.'-hint' : null, $messages ? $id.'-error' : null])),
        'aria-invalid' => $messages ? 'true' : null,
    ]));
@endphp

<div>
    <x-input-label :for="$id" :value="$label" />
    @if ($slot->isNotEmpty())
        <select {{ $attributes->class('og-input') }}>{{ $slot }}</select>
    @else
        <x-text-input {{ $attributes }} />
    @endif
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-caption text-muted">{{ $hint }}</p>
    @endif
    <x-input-error :id="$id.'-error'" :messages="$messages" class="mt-2" />
</div>
