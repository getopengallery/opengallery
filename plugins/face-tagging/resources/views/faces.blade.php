<x-filament-panels::page>
    @if (! $ready)
        <p class="og-muted">{{ __('face-tagging::faces.not_set_up') }}</p>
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
                 get status() {
                     return (this.texts[this.state] ?? '').replace(':count', this.waiting).replace(':error', this.error)
                         + (this.slow && this.state === 'scanning' ? ' ' + this.texts.slow : '');
                 },
             }"
             x-show="state !== 'idle'"
             x-cloak
             class="og-actions"
             style="align-items: center"
        >
            <x-filament::loading-indicator x-show="state === 'loading' || state === 'scanning'" style="width: 1.25rem; height: 1.25rem" />
            <p class="og-muted" role="status" aria-live="polite" x-text="status"></p>
            <x-filament::button color="gray" size="sm" x-show="state === 'loading' || state === 'scanning'" x-on:click="pause()">{{ __('face-tagging::faces.pause') }}</x-filament::button>
            <x-filament::button color="gray" size="sm" x-show="state === 'paused' || state === 'failed'" x-on:click="start()">{{ __('face-tagging::faces.resume') }}</x-filament::button>
        </div>

        @if ($this->person === null)
            <x-filament::tabs :label="__('face-tagging::faces.faces')">
                <x-filament::tabs.item tag="a" :href="static::getUrl()" :active="$this->tab === 'unnamed'" :badge="$unnamedCount">
                    {{ __('face-tagging::faces.unnamed') }}
                </x-filament::tabs.item>
                <x-filament::tabs.item tag="a" :href="static::getUrl(['tab' => 'people'])" :active="$this->tab === 'people'" :badge="$peopleCount">
                    {{ __('face-tagging::faces.people') }}
                </x-filament::tabs.item>
            </x-filament::tabs>
        @endif

        {{ $this->table }}
    @endif
</x-filament-panels::page>
