{{--
    One face, cut out of the photo by the browser (the file itself stays behind
    media.show): the whole image, enlarged and moved behind a square window.
    Styles: faces.blade.php.
--}}
@php
    $photo = $face->photo;
    $size = min(max($face->width, $face->height) * 1.3, $face->image_width, $face->image_height);
    // The padded square, moved back inside the photo where it would stick out.
    $left = max(0, min($face->x + $face->width / 2 - $size / 2, $face->image_width - $size));
    $top = max(0, min($face->y + $face->height / 2 - $size / 2, $face->image_height - $size));
    // The small copy while the face stays sharp in it, else the large one.
    $url = ($size / max($face->image_width, $face->image_height) > 0.25 ? $photo->mediaUrl('thumb') : null) ?? $photo->mediaUrl('preview');
    $image = $url ? \App\Support\ImageLoading::next() : null;
@endphp

<span class="og-face-crop">
    @if ($url)
        <img src="{{ $url }}" alt="{{ $alt ?? '' }}"
             style="width: {{ $face->image_width / $size * 100 }}%; height: {{ $face->image_height / $size * 100 }}%; left: {{ -$left / $size * 100 }}%; top: {{ -$top / $size * 100 }}%"
             loading="{{ $image['loading'] }}" fetchpriority="{{ $image['fetchpriority'] }}" decoding="{{ $image['decoding'] }}">
    @endif
</span>
