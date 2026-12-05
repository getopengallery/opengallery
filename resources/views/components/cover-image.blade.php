{{--
    The cover of a tile among the albums: the photo's thumbnail with its
    srcset and load priority, or the slot when there is no photo. Tile blocks
    (core and themes) only choose markup, classes and `sizes`.

    Props:
      photo  the Photo to show, or null
      sizes  the img `sizes` attribute for this layout
      focus  inline style from Album::coverFocusStyle() for the box's shape
--}}
@props(['photo' => null, 'sizes' => '100vw', 'focus' => null])

@php
    $media = $photo?->getFirstMedia(\App\Models\Photo::COLLECTION);
@endphp

@if ($media)
    @php
        $image = \App\Support\ImageLoading::next();
        $srcset = \App\Support\Srcset::for($photo, [
            'small' => $media->hasGeneratedConversion('small') ? route('media.show', [$media, 'small']) : null,
            'thumb' => route('media.show', [$media, 'thumb']),
        ]);
    @endphp

    <img src="{{ route('media.show', [$media, 'thumb']) }}" @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif alt="" loading="{{ $image['loading'] }}" fetchpriority="{{ $image['fetchpriority'] }}" decoding="{{ $image['decoding'] }}" {{ $attributes }} @if ($focus) style="{{ $focus }}" @endif>
@else
    {{ $slot }}
@endif
