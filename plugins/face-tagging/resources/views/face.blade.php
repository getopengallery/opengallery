{{-- One face, cut out of the photo's preview by the browser; the file itself stays behind media.show. --}}
@php
    $face ??= $getRecord();
    $photo = $face->photo;
    $size = max($face->width, $face->height) * 1.3;
    // The padded square, moved back inside the photo where it would stick out.
    $left = max(0, min($face->x + $face->width / 2 - $size / 2, $face->image_width - $size));
    $top = max(0, min($face->y + $face->height / 2 - $size / 2, $face->image_height - $size));
    // The small copy while the face stays sharp in it, else the large one.
    $url = ($size / max($face->image_width, $face->image_height) > 0.2 ? $photo->mediaUrl('thumb') : null) ?? $photo->mediaUrl('preview');
    $label = $face->persona
        ? __('face-tagging::faces.face_of', ['name' => $face->persona->label, 'photo' => $photo->title ?: __('Untitled')])
        : __('face-tagging::faces.unnamed_face', ['photo' => $photo->title ?: __('Untitled')]);
@endphp

<svg viewBox="{{ $left }} {{ $top }} {{ $size }} {{ $size }}"
     role="img" aria-label="{{ $label }}"
     style="display: block; width: {{ $cropWidth ?? '100%' }}; aspect-ratio: 1; border-radius: var(--og-radius, 6px); overflow: hidden">
    @if ($url)
        <image href="{{ $url }}" width="{{ $face->image_width }}" height="{{ $face->image_height }}" preserveAspectRatio="none" />
    @endif
</svg>
