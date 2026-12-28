@props(['messages'])

@if ($messages)
    <ul role="alert" {{ $attributes->merge(['class' => 'space-y-1 text-caption text-danger']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
