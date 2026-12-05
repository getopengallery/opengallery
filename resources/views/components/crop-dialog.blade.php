{{--
    Crop dialog: the photo moves under a fixed frame and people drag and zoom
    it (pointer, mouse wheel, two fingers, slider or keys), then apply. Logic:
    Alpine component "ogCropDialog" (resources/js/image-dialogs.js); styles:
    resources/css/image-dialogs.css (site and admin).

    Opens on the browser event "og-image-dialog" with { name, src, value }:
      $dispatch('og-image-dialog', { name: 'avatar', src: url, value: crop })

    Props (onApply and onCancel are JavaScript expressions):
      name      the name the event must carry
      ratio     width / height of the frame
      round     a round frame (profile pictures)
      title     the heading
      onApply   function called with {x, y, w, h} in percent of the image
      onCancel  function called when the dialog closes without applying
--}}
@props(['name', 'ratio' => 1, 'round' => false, 'title' => null, 'onApply' => '() => {}', 'onCancel' => '() => {}'])

@php
    $headingId = 'og-crop-'.\Illuminate\Support\Str::random(8);
    $ratio = (float) $ratio;
@endphp

<div wire:ignore x-data="ogCropDialog({ name: @js($name), ratio: {{ $ratio }}, onApply: {{ $onApply }}, onCancel: {{ $onCancel }} })" x-on:og-image-dialog.window="open($event.detail)">
    <dialog x-ref="dialog" class="og-dlg" tabindex="-1" aria-labelledby="{{ $headingId }}" x-on:cancel.prevent="cancel()">
        <div class="og-dlg-body">
            <header class="og-dlg-head">
                <h2 id="{{ $headingId }}">{{ $title ?? __('Position the picture') }}</h2>
                <p>{{ __('Drag to move it. Zoom with the slider, the mouse wheel or two fingers.') }}</p>
            </header>

            <div
                @class(['og-crop-stage', 'is-round' => $round])
                style="--og-crop-ratio: {{ $ratio }}"
                x-bind:class="{ 'is-ready': ready, 'is-moving': isMoving }"
                x-on:pointerdown="pointerDown($event)"
                x-on:pointermove="pointerMove($event)"
                x-on:pointerup="pointerUp($event)"
                x-on:pointercancel="pointerUp($event)"
                x-on:wheel.prevent="wheel($event)"
            >
                <div class="og-crop-frame" x-ref="frame">
                    <img class="og-crop-image" alt="" draggable="false" x-bind:src="src" x-bind:style="imageStyle" x-on:load="loaded($event.target)">
                </div>
                <div class="og-crop-veil" aria-hidden="true"></div>
                <div
                    class="og-crop-ring"
                    role="group"
                    tabindex="0"
                    aria-label="{{ __('Picture. Use the arrow keys to move it, + and - to zoom.') }}"
                    x-on:keydown="key($event)"
                ><span class="og-crop-thirds" aria-hidden="true"></span></div>
            </div>

            <div class="og-crop-zoom">
                <button type="button" class="og-dlg-icon" aria-label="{{ __('Zoom out') }}" x-on:click="zoomBy(1 / 1.25)" x-bind:disabled="! ready || zoom <= 1">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.75" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M6 8.5h5M13 13l4 4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
                </button>
                <input
                    type="range"
                    class="og-range"
                    min="0"
                    max="100"
                    step="0.1"
                    aria-label="{{ __('Zoom') }}"
                    x-bind:value="zoomLevel"
                    x-bind:style="{ '--og-range-fill': zoomLevel + '%' }"
                    x-bind:disabled="! ready"
                    x-on:input="setZoomLevel($event.target.value)"
                >
                <button type="button" class="og-dlg-icon" aria-label="{{ __('Zoom in') }}" x-on:click="zoomBy(1.25)" x-bind:disabled="! ready || zoom >= 4.99">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.75" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M6 8.5h5M8.5 6v5M13 13l4 4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
                </button>
            </div>

            <footer class="og-dlg-foot">
                <button type="button" class="og-dlg-btn og-btn-secondary" x-on:click="cancel()">{{ __('Cancel') }}</button>
                <button type="button" class="og-dlg-btn og-btn-primary is-primary" x-on:click="apply()" x-bind:disabled="! ready">{{ __('Apply') }}</button>
            </footer>

            <button type="button" class="og-dlg-icon og-dlg-close" aria-label="{{ __('Close') }}" x-on:click="cancel()">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
            </button>
        </div>
    </dialog>
</div>
