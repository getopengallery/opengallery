{{--
    Block: photo-grid (Salon theme, variant "pairs"). Each photograph on its
    own, at its own proportions, with its number and title underneath. Props:
    photos. Chosen with the "Photo layout" setting. Two photographs side by side.
--}}
@php($items = \App\Support\PhotoGridItems::from($photos))

<div x-data="ogLightbox(@js($items->pluck('lightbox')))">
    <ol role="list" style="counter-reset: sl {{ max(($photos instanceof \Illuminate\Contracts\Pagination\Paginator ? $photos->firstItem() : 1) - 1, 0) }}" class="sl-figures sl-figures--pairs">
        @foreach ($items as $i => $item)
            <li>
                <figure style="--sl-ratio: {{ $item['ratio'] }}">
                    <a href="{{ $item['lightbox']['src'] }}" @click.prevent="open({{ $i }}, $event)" class="sl-figure-link">
                        <img src="{{ $item['thumb'] }}" @if ($item['srcset']) srcset="{{ $item['srcset'] }}" sizes="(min-width: 1024px) 560px, 100vw" @endif alt="{{ $item['lightbox']['title'] }}" loading="{{ $item['loading'] }}" fetchpriority="{{ $item['fetchpriority'] }}" decoding="{{ $item['decoding'] }}" style="aspect-ratio: {{ $item['ratio'] }}">
                    </a>
                    <figcaption><span class="sl-no" aria-hidden="true"></span><b>{{ $item['lightbox']['title'] }}</b></figcaption>
                </figure>
            </li>
        @endforeach
    </ol>

    <x-block name="lightbox" />
</div>
