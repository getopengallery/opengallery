{{--
    Focus point dialog: people click or drag a marker on the whole photo to
    mark the spot that should stay in view when a theme cuts it to its own
    shape; previews show a few common shapes. Logic: Alpine component
    "ogFocusDialog" (resources/js/image-dialogs.js); styles:
    resources/css/image-dialogs.css.

    Opens on the browser event "og-image-dialog" with { name, src, value }
    (value: the saved point {x, y} in percent, or null for the middle).

    Props (onApply and onCancel are JavaScript expressions):
      name      the name the event must carry
      onApply   function called with {x, y} in percent of the photo
      onCancel  function called when the dialog closes without applying
--}}
@props(['name', 'onApply' => '() => {}', 'onCancel' => '() => {}'])

@php
    $headingId = 'og-focus-'.\Illuminate\Support\Str::random(8);
    $positionId = $headingId.'-position';
    // Width / height of each preview: a link preview, the default album tile, a square and a portrait tile.
    $shapes = [
        ['label' => __('Wide'), 'ratio' => 1.91],
        ['label' => __('Landscape'), 'ratio' => 1.5],
        ['label' => __('Square'), 'ratio' => 1],
        ['label' => __('Portrait'), 'ratio' => 0.8],
    ];
@endphp

<div
    wire:ignore
    x-data="ogFocusDialog({ name: @js($name), describe: @js(__(':x% from the left, :y% from the top')), onApply: {{ $onApply }}, onCancel: {{ $onCancel }} })"
    x-on:og-image-dialog.window="open($event.detail)"
>
    <dialog x-ref="dialog" class="og-dlg is-wide" tabindex="-1" aria-labelledby="{{ $headingId }}" x-on:cancel.prevent="cancel()">
        <div class="og-dlg-body">
            <header class="og-dlg-head">
                <h2 id="{{ $headingId }}">{{ __('Set the focus point') }}</h2>
                <p>{{ __('Click the part of the photo that matters most. Each theme cuts the cover to its own shape and keeps this spot in view.') }}</p>
            </header>

            <div class="og-focus-stage">
                <div
                    class="og-focus-photo"
                    x-ref="photo"
                    x-bind:class="{ 'is-ready': ready, 'is-moving': isMoving }"
                    x-on:pointerdown="pointerDown($event)"
                    x-on:pointermove="pointerMove($event)"
                    x-on:pointerup="pointerUp()"
                    x-on:pointercancel="pointerUp()"
                >
                    <img alt="" draggable="false" x-bind:src="src" x-on:load="loaded($event.target)">
                    <span class="og-focus-shade" aria-hidden="true" x-show="shape" style="display: none"><span class="og-focus-window" x-bind:style="windowStyle"></span></span>
                    <span
                        class="og-focus-marker"
                        x-ref="marker"
                        role="group"
                        tabindex="0"
                        aria-label="{{ __('Focus point. Use the arrow keys to move it.') }}"
                        aria-describedby="{{ $positionId }}"
                        x-bind:style="markerStyle"
                        x-on:keydown="key($event)"
                    ></span>
                </div>
                <span id="{{ $positionId }}" class="og-dlg-sr-only" aria-live="polite" x-text="position"></span>
            </div>

            <ul class="og-focus-shapes" role="list">
                @foreach ($shapes as $shape)
                    <li class="og-focus-shape" x-on:mouseenter="shape = {{ $shape['ratio'] }}" x-on:mouseleave="shape = null">
                        <span class="og-focus-shape-box" style="--og-shape: {{ $shape['ratio'] }}">
                            <img alt="" x-bind:src="src" x-bind:style="{ objectPosition: previewPosition({{ $shape['ratio'] }}) }">
                        </span>
                        <span>{{ $shape['label'] }}</span>
                    </li>
                @endforeach
            </ul>

            <footer class="og-dlg-foot">
                <button type="button" class="og-dlg-btn is-quiet" x-on:click="reset()">{{ __('Reset to middle') }}</button>
                <button type="button" class="og-dlg-btn og-btn-secondary" x-on:click="cancel()">{{ __('Cancel') }}</button>
                <button type="button" class="og-dlg-btn og-btn-primary is-primary" x-on:click="apply()">{{ __('Use focus point') }}</button>
            </footer>

            <button type="button" class="og-dlg-icon og-dlg-close" aria-label="{{ __('Close') }}" x-on:click="cancel()">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
            </button>
        </div>
    </dialog>
</div>
