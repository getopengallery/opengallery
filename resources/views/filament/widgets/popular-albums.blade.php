@php($max = max(1, (int) $rows->max('views')))

<x-filament-widgets::widget>
    <x-filament::section :heading="__('Most viewed albums')" :description="__('Last 30 days')">
        @if ($more)
            <x-slot name="afterHeader">
                <x-filament::link :href="$more">{{ __('Show all') }}</x-filament::link>
            </x-slot>
        @endif

        @if ($rows->isEmpty())
            <p class="og-muted">{{ __('No album has been opened in the last 30 days.') }}</p>
        @else
            <ol class="og-list">
                @foreach ($rows as $row)
                    <x-admin.bar-row :url="$url($row->album)" :label="$row->album->title" :share="$row->views / $max">
                        {{ trans_choice(':count view|:count views', $row->views) }}
                    </x-admin.bar-row>
                @endforeach
            </ol>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
