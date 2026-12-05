{{-- Writes the database file in portions, then downloads it (App\Support\DatabaseExport). --}}
<div
    wire:ignore
    x-data="{
        percent: 0,
        done: false,
        error: null,
        async run() {
            try {
                for (;;) {
                    const result = await $wire.advanceDatabaseExport();
                    if (result.error) { this.error = result.error; return; }
                    this.percent = result.percent;
                    if (result.url) { this.done = true; window.location.assign(result.url); return; }
                }
            } catch (exception) {
                this.error = @js(__('The database file could not be created.'));
            }
        },
    }"
    x-init="run()"
>
    <template x-if="! error && ! done">
        <div>
            <p class="og-muted" role="status" x-text="@js(__('Creating the database file')) + ' (' + percent + ' %)'"></p>
            <div class="og-uploader-bar og-update-bar" role="progressbar" aria-label="{{ __('Export progress') }}"
                aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent"><span :style="{ width: percent + '%' }"></span></div>
            <p class="og-note">{{ __('Keep this page open.') }}</p>
        </div>
    </template>
    <template x-if="done">
        <p role="status">{{ __('Your download is starting. The file is removed from the server once it has been sent.') }}</p>
    </template>
    <template x-if="error">
        <p role="alert" x-text="error"></p>
    </template>
    <template x-if="done || error">
        <button type="button" class="og-link" x-on:click="window.location.reload()">{{ __('Back') }}</button>
    </template>
</div>
