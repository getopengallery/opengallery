{{--
    Block: lightbox. Rendered inside an x-data="ogLightbox(...)" scope by the photo-grid blocks.
    Settings → Photos decides about the slideshow and the "i" panel (configure()); the heart and
    download button appear for items that carry `favorite` / `download`.
    og-viewer swaps the page tokens for the --og-viewer-* set; the og-viewer-* classes are hooks for themes.
    Full screen (is-full) shows the photo only: black in every theme, without the text below the photo.
--}}
<div x-ref="viewer" x-show="index !== null" x-cloak
     x-init="configure(@js(['slideshow' => \App\Support\SiteSettings::slideshowEnabled(), 'seconds' => \App\Support\SiteSettings::slideshowSeconds(), 'info' => \App\Support\SiteSettings::photoInfoEnabled()]))"
     x-transition.opacity.duration.150ms
     @keydown.window="onKey($event)" @fullscreenchange.document="onFullscreenChange()"
     role="dialog" aria-modal="true" :aria-label="current?.title || @js(__('Photo'))"
     class="og-viewer og-safe-area fixed inset-0 z-50 flex flex-col" :class="full && 'is-full'">
    <div class="og-viewer-bar flex h-14 shrink-0 items-center justify-between gap-2 px-2 text-caption sm:px-4">
        <p class="flex min-w-0 items-baseline gap-2 ps-2 sm:ps-0">
            <span class="truncate" x-text="current?.title"></span>
            <span class="shrink-0 text-muted" x-text="counter"></span>
        </p>
        <div class="flex shrink-0 items-center sm:gap-1">
            <button type="button" x-show="slideshow && (items.length > 1 || current?.nextPage || current?.previousPage)" @click="togglePlay()"
                    class="og-icon-btn hover:bg-surface"
                    :aria-label="playing ? @js(__('Pause slideshow')) : @js(__('Play slideshow'))">
                <svg x-show="! playing" class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M6.5 4.5v11l9-5.5z"/></svg>
                <svg x-show="playing" class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M6 4.5h2.5v11H6zM11.5 4.5H14v11h-2.5z"/></svg>
            </button>
            <button type="button" x-show="hasInfo" @click="infoOpen = ! infoOpen" :aria-expanded="infoOpen.toString()" aria-controls="og-lightbox-info"
                    class="og-icon-btn hover:bg-surface" :class="infoOpen && 'bg-surface'"
                    aria-label="{{ __('Photo information') }}">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 20 20" aria-hidden="true"><circle cx="10" cy="10" r="7.5"/><path d="M10 9v5M10 6.2v.1"/></svg>
            </button>
            <button type="button" x-show="current?.favorite" @click="toggleFavorite()" :aria-pressed="(current?.favorite?.active ?? false).toString()"
                    class="og-icon-btn hover:bg-surface"
                    aria-label="{{ __('Favorite') }}" :data-tooltip="current?.favorite?.active ? @js(__('Remove from favorites')) : @js(__('Add to favorites'))">
                <svg class="h-5 w-5" :class="current?.favorite?.active && 'text-mark'" :fill="current?.favorite?.active ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M10 17s-6.5-3.9-6.5-8.6A3.6 3.6 0 0 1 10 6.1a3.6 3.6 0 0 1 6.5 2.3C16.5 13.1 10 17 10 17Z"/></svg>
            </button>
            <a x-show="current?.download" :href="current?.download" download
               class="og-icon-btn hover:bg-surface" aria-label="{{ __('Download') }}">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M10 3v10M6 9l4 4 4-4M4 16h12"/></svg>
            </a>
            <button type="button" x-show="! full" @click="enterFull()"
                    class="og-viewer-fullscreen og-icon-btn hover:bg-surface" aria-label="{{ __('Full screen') }}">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15"/></svg>
            </button>
            <button type="button" x-ref="close" @click="close()"
                    class="og-viewer-close og-icon-btn hover:bg-surface" aria-label="{{ __('Close') }}">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
            </button>
        </div>
    </div>

    <div class="relative flex min-h-0 flex-1">
        <div class="flex min-w-0 flex-1 flex-col">
            <div class="og-viewer-stage relative flex min-h-0 flex-1 touch-pan-y items-center justify-center px-4 pb-6 sm:px-16" :class="full && 'max-sm:px-0'"
                 @pointerdown="swipeStart($event)" @click.self="swiped || close()" @pointerup="swipeEnd($event)" @pointercancel="swipeCancel()">
                <img :src="current?.src" :alt="current?.title || ''" class="max-h-full max-w-full select-none object-contain" draggable="false" @click="tap()"
                     x-on:load="ready = true" x-on:error="ready = true"
                     :class="ready ? 'opacity-100 scale-100 transition duration-200 ease-out' : 'opacity-0 scale-[1.01]'">

                <span x-show="! ready" class="og-spinner pointer-events-none absolute inset-0 m-auto text-muted" aria-hidden="true"></span>

                <p role="status" aria-live="polite"
                   class="pointer-events-none absolute bottom-6 left-1/2 z-20 w-max max-w-[calc(100%-2rem)] -translate-x-1/2 rounded-og text-ink"
                   :class="saveFailed && 'bg-surface px-3.5 py-2 ring-1 ring-line'"
                   x-text="saveFailed ? @js(__("Couldn't save. Try again.")) : ''"></p>

                <template x-if="items.length > 1 || current?.nextPage || current?.previousPage">
                    <div>
                        {{-- The arrows sit on a round backdrop, so they show over a light sky; the ring keeps the circle whole over the dark margin. --}}
                        <button type="button" @click="step(-1)" aria-label="{{ __('Previous photo') }}"
                                class="og-viewer-prev group absolute inset-y-0 start-0 flex w-12 items-center justify-center sm:w-16">
                            <svg class="box-content h-6 w-6 rounded-full bg-canvas/55 p-2 ring-1 ring-line transition-colors group-hover:bg-canvas/85 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M12.5 4l-6 6 6 6"/></svg>
                        </button>
                        {{-- In full screen, beside the open information panel (max-w-xs at end-4), not under it. --}}
                        <button type="button" @click="step(1)" aria-label="{{ __('Next photo') }}"
                                class="og-viewer-next group absolute inset-y-0 end-0 flex w-12 items-center justify-center sm:w-16" :class="full && infoOpen && hasInfo && 'sm:end-[21rem]'">
                            <svg class="box-content h-6 w-6 rounded-full bg-canvas/55 p-2 ring-1 ring-line transition-colors group-hover:bg-canvas/85 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M7.5 4l6 6-6 6"/></svg>
                        </button>
                    </div>
                </template>
            </div>

            {{-- What shows below the photo is chosen in Settings → Photos; each item carries it as `footer` (text, note, license). --}}
            <div x-show="!! current?.footer && ! full" class="max-h-[30vh] shrink-0 overflow-y-auto px-4 pb-6 text-center text-caption sm:px-16">
                <p x-show="!! current?.footer?.text" x-text="current?.footer?.text" class="mx-auto max-w-2xl whitespace-pre-line"></p>
                <p x-show="!! current?.footer?.note" x-text="current?.footer?.note" class="mt-1 text-muted"></p>
                <p x-show="!! current?.footer?.license" class="text-muted">
                    <span>{{ __('License') }}</span>
                    <a x-show="!! current?.footer?.license?.url" :href="current?.footer?.license?.url" :title="current?.footer?.license?.title" target="_blank" rel="license noopener noreferrer"
                       class="underline decoration-muted underline-offset-2 hover:decoration-ink" x-text="current?.footer?.license?.name"></a>
                    <span x-show="! current?.footer?.license?.url" :title="current?.footer?.license?.title" x-text="current?.footer?.license?.name"></span>
                </p>
            </div>

            {{-- The photos the viewer holds (this page's, and neighbouring pages once loaded), at their shape; the open one is ringed in the mark.
                 One tab stop: the arrow keys step through the photos and focus follows. Centred while they fit; "safe" keeps the first one reachable once they scroll. --}}
            <div x-ref="strip" x-show="! full && items.length > 1" role="group" aria-label="{{ __('Photos') }}"
                 class="og-viewer-strip flex shrink-0 items-center gap-1 overflow-x-auto [justify-content:safe_center] px-3 pb-4 pt-2 [scrollbar-color:rgb(var(--og-line))_transparent] [scrollbar-width:thin] sm:px-4 sm:pt-2.5">
                <template x-for="(item, i) in items">
                    <button type="button" @click="show(i, i < index ? -1 : 1)" :tabindex="i === index ? 0 : -1" :aria-current="i === index && 'true'" :aria-label="item.title || @js(__('Photo'))"
                            class="group relative h-12 shrink-0 rounded-sm bg-surface sm:h-14" :class="i === index && 'mx-1 ring-2 ring-mark ring-offset-2 ring-offset-canvas'" :style="{ aspectRatio: item.ratio || 1 }">
                        <img :src="item.thumb" alt="" loading="lazy" decoding="async" class="h-full w-full rounded-[inherit] object-cover transition-opacity" :class="i === index ? 'opacity-100' : 'opacity-60 group-hover:opacity-100'">
                        <svg x-show="item.favorite?.active" class="absolute bottom-[3px] end-[3px] h-3.5 w-3.5 text-mark drop-shadow-[0_0_1.5px_rgb(var(--og-canvas))]" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M10 17s-6.5-3.9-6.5-8.6A3.6 3.6 0 0 1 10 6.1a3.6 3.6 0 0 1 6.5 2.3C16.5 13.1 10 17 10 17Z"/></svg>
                    </button>
                </template>
            </div>
        </div>

        <aside id="og-lightbox-info" x-show="infoOpen && hasInfo" x-transition.opacity.duration.150ms
               class="og-viewer-info absolute inset-x-0 bottom-0 z-10 max-h-[60%] overflow-y-auto rounded-t-og p-5 text-caption sm:max-h-none sm:rounded-none"
               :class="full ? 'bg-canvas/90 sm:inset-x-auto sm:inset-y-0 sm:end-4 sm:w-full sm:max-w-xs' : 'bg-surface sm:static sm:w-80 sm:shrink-0'"
               aria-label="{{ __('Photo information') }}">
            {{-- A column beside the photo; in full screen it lies over the photo. On phones it is a bottom sheet, so it gets its own close button. --}}
            <div class="flex items-start justify-between gap-2">
                <h2 class="font-semibold" x-text="current?.title || @js(__('Photo information'))"></h2>
                <button type="button" @click="infoOpen = false" class="og-icon-btn -me-3 -mt-3 hover:bg-surface sm:hidden" aria-label="{{ __('Close') }}">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
                </button>
            </div>
            <p x-show="current?.description" x-text="current?.description" class="mt-3 whitespace-pre-line"></p>
            <dl class="mt-4 space-y-2">
                <div x-show="current?.taken" class="flex justify-between gap-4">
                    <dt class="text-muted">{{ __('Taken') }}</dt>
                    <dd class="text-end" x-text="current?.taken"></dd>
                </div>
                <template x-for="detail in (current?.info ?? [])" :key="detail.label">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted" x-text="detail.label"></dt>
                        <dd class="text-end" x-text="detail.value"></dd>
                    </div>
                </template>
                <div x-show="current?.license" class="flex justify-between gap-4">
                    <dt class="text-muted">{{ __('License') }}</dt>
                    <dd class="text-end">
                        <a x-show="current?.license?.url" :href="current?.license?.url" :title="current?.license?.title" target="_blank" rel="license noopener noreferrer"
                           class="underline decoration-muted underline-offset-2 hover:decoration-ink" x-text="current?.license?.name"></a>
                        <span x-show="! current?.license?.url" :title="current?.license?.title" x-text="current?.license?.name"></span>
                    </dd>
                </div>
            </dl>
        </aside>
    </div>
</div>
