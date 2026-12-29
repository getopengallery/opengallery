{{--
    One choice on the theme settings page, drawn as a picture button (ThemeSettings::pictures()):
    the theme's sketch ($svg), a sample of the font ($fonts, $display) or the palette's light and
    dark colours ($light, $dark, $round), then the option's name. The picture is decoration: the
    name and the field's help describe the choice.
--}}
<span class="og-pick-art" aria-hidden="true">
    @if (isset($svg))
        {!! $svg !!}
    @elseif (isset($fonts))
        <span class="og-pick-type" style="@foreach ($fonts as $name => $value){{ $name }}: {{ $value }}; @endforeach" @if ($display) data-face="display" @endif>
            <span class="og-pick-type-large">Aa</span>
            <span>{{ __('Summer by the lake') }}</span>
        </span>
    @else
        <svg viewBox="0 0 160 100">
            @foreach ([0 => $light, 80 => $dark] as $x => $colours)
                <rect x="{{ $x }}" y="0" width="80" height="100" fill="{{ $colours['canvas'] }}" />
                <rect x="{{ $x }}" y="0" width="80" height="16" fill="{{ $colours['header'] }}" />
                <rect x="{{ $x + 8 }}" y="6.5" width="14" height="3" rx="1" fill="{{ $colours['ink'] }}" />
                <rect x="{{ $x + 8 }}" y="26" width="64" height="40" rx="{{ $round ? 2 : 0 }}" fill="{{ $colours['surface'] }}" stroke="{{ $colours['line'] }}" stroke-width="0.8" />
                <rect x="{{ $x + 14 }}" y="33" width="34" height="4" rx="1" fill="{{ $colours['ink'] }}" />
                <rect x="{{ $x + 14 }}" y="41" width="44" height="2.5" rx="1.2" fill="{{ $colours['ink'] }}" opacity="0.45" />
                <rect x="{{ $x + 14 }}" y="54" width="20" height="7" rx="{{ $round ? 1.5 : 0 }}" fill="{{ $colours['primary'] }}" />
                @foreach ($colours['tiles'] as $i => $tile)
                    <rect x="{{ $x + 8 + $i * (68 / count($colours['tiles'])) }}" y="74" width="{{ 68 / count($colours['tiles']) - 4 }}" height="20" rx="{{ $round ? 2 : 0 }}" fill="{{ $tile }}" />
                @endforeach
            @endforeach
        </svg>
    @endif
</span>
<span class="og-pick-label">{{ $label }}</span>
