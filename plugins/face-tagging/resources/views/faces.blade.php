<x-filament-panels::page>
    {{-- What the admin styles (resources/css/admin.css) do not cover: a cut-out face instead of a whole photo, the scan progress, and the toolbar order those styles only give to tables with filter chips (this block is only on this page). --}}
    <style>
        .og-face-crop { position: absolute; inset: calc(var(--og-photo-mat) / 2); overflow: hidden; transition: transform 120ms ease-out, border-radius 120ms ease-out; }
        .og-face-crop img { position: absolute; max-width: none; }
        .og-pick.is-selected .og-face-crop { transform: scale(var(--og-selected-photo-scale)); border-radius: calc(var(--og-radius-photo) * 0.75); }
        .og-pick.is-selected .og-pick-photo .og-face-crop img { transform: none; border-radius: 0; }
        span.og-pick-photo { cursor: default; }
        button.og-pick-open { cursor: pointer; }
        .og-pick-open.og-face-ignore { right: auto; left: 0.5rem; }
        .og-face-portrait { position: relative; display: block; width: 3rem; height: 3rem; overflow: hidden; border-radius: var(--radius-md); }
        .og-scan { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; }
        .og-scan p { flex: 1 1 12rem; }
        .og-scan .og-uploader-bar { flex-basis: 100%; }
        .fi-ta-header-toolbar > .fi-ta-actions:not(:has(*)) { display: none; }
        .fi-ta-header-toolbar > :nth-child(2) { flex: 1 1 14rem; max-width: 30rem; margin-inline-start: 0; }
        .fi-ta-header-toolbar .fi-ta-search-field { flex: 1; }
        @media (max-width: 39.99rem) {
            .fi-ta-header-toolbar { row-gap: 0.75rem; }
            .fi-ta-header-toolbar > :nth-child(2) { order: 1; flex-basis: 100%; max-width: none; }
        }
        @media (prefers-reduced-motion: reduce) { .og-face-crop, .og-scan .og-uploader-bar span { transition: none; } }
    </style>

    @if (! $ready)
        <x-filament::empty-state
            icon="heroicon-o-face-smile"
            :heading="__('face-tagging::faces.not_set_up_heading')"
            :description="__('face-tagging::faces.not_set_up')"
        >
            @if (\Plugins\FaceTagging\Filament\Settings::canAccess())
                <x-slot name="footer">
                    <x-filament::button tag="a" :href="\Plugins\FaceTagging\Filament\Settings::getUrl()">{{ __('face-tagging::faces.open_settings') }}</x-filament::button>
                </x-slot>
            @endif
        </x-filament::empty-state>
    @else
        @php
            $texts = [
                'loading' => __('face-tagging::faces.scan_loading'),
                'scanning' => __('face-tagging::faces.scan_progress'),
                'slow' => __('face-tagging::faces.scan_slow'),
                'paused' => __('face-tagging::faces.scan_paused'),
                'done' => __('face-tagging::faces.scan_done'),
                'failed' => __('face-tagging::faces.scan_failed'),
            ];
        @endphp

        {{-- Runs on its own; wire:ignore keeps the worker while the table below changes. --}}
        <div wire:ignore
             x-data="{
                 config: @js($scanner),
                 texts: @js($texts),
                 waiting: @js($waiting),
                 total: @js($waiting),
                 state: 'idle',
                 slow: false,
                 error: '',
                 seen: 0,
                 worker: null,
                 init() {
                     if (this.waiting === 0) return;
                     sessionStorage.getItem('og-face-scan') === 'paused' ? this.state = 'paused' : this.start();
                 },
                 start() {
                     sessionStorage.removeItem('og-face-scan');
                     this.state = 'loading';
                     this.worker = new Worker(this.config.workerUrl, { type: 'module' });
                     this.worker.onerror = (event) => this.fail(event.message);
                     this.worker.onmessage = ({ data }) => {
                         if (data.type === 'ready') this.slow = data.backend === 'cpu';
                         if (data.type === 'progress') {
                             this.state = 'scanning';
                             this.waiting = data.remaining;
                             // Photos uploaded meanwhile make the list longer.
                             this.total = Math.max(this.total, data.remaining);
                             if (data.faces !== undefined && ++this.seen % 10 === 0) this.$wire.$refresh();
                         }
                         if (data.type === 'done') { this.stop(); this.state = 'done'; this.$wire.$refresh(); }
                         if (data.type === 'failed') this.fail(data.message);
                     };
                     // A copy: Alpine's reactive proxy cannot be sent to a worker.
                     this.worker.postMessage({ ...this.config });
                 },
                 pause() { this.stop(); sessionStorage.setItem('og-face-scan', 'paused'); this.state = 'paused'; this.$wire.$refresh(); },
                 fail(message) { this.stop(); this.error = message ?? ''; this.state = 'failed'; },
                 stop() { this.worker?.terminate(); this.worker = null; },
                 destroy() { this.stop(); },
                 get percent() { return this.total ? Math.round((this.total - this.waiting) / this.total * 100) : 0; },
                 get status() {
                     return (this.texts[this.state] ?? '').replace(':count', this.waiting).replace(':error', this.error)
                         + (this.slow && this.state === 'scanning' ? ' ' + this.texts.slow : '');
                 },
             }"
             x-show="state !== 'idle'"
             x-cloak
        >
            <x-filament::section compact>
                <div class="og-scan">
                    <x-filament::loading-indicator x-show="state === 'loading' || state === 'scanning'" style="width: 1.25rem; height: 1.25rem" />
                    <p class="og-muted" role="status" aria-live="polite" x-text="status"></p>
                    <x-filament::button color="gray" size="sm" x-show="state === 'loading' || state === 'scanning'" x-on:click="pause()">{{ __('face-tagging::faces.pause') }}</x-filament::button>
                    <x-filament::button color="gray" size="sm" x-show="state === 'paused' || state === 'failed'" x-on:click="start()">{{ __('face-tagging::faces.resume') }}</x-filament::button>
                    <div class="og-uploader-bar" role="progressbar" aria-label="{{ __('face-tagging::faces.scan_bar') }}" aria-valuemin="0" aria-valuemax="100"
                         x-bind:aria-valuenow="percent" x-show="state === 'scanning' || (state === 'paused' && percent > 0)">
                        <span x-bind:style="{ width: percent + '%' }"></span>
                    </div>
                </div>
            </x-filament::section>
        </div>

        {{ $this->table }}
    @endif
</x-filament-panels::page>
