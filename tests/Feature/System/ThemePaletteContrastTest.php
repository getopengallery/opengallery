<?php

use App\Extensions\ThemeManager;

it('keeps text readable (WCAG 4.5:1) in every palette of a bundled theme, light and dark', function (string $slug) {
    $themes = app(ThemeManager::class);
    $themes->activate($slug);

    $luminance = function (string $hex): float {
        $linear = array_map(function (string $channel): float {
            $value = hexdec($channel) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    };

    $failures = [];

    foreach (array_keys($themes->palettes($slug)) as $palette) {
        $themes->saveOptions($slug, ['palette' => $palette]);
        [$light, $dark] = $themes->resolvedVariables();

        foreach (['light' => $light, 'dark' => array_merge($light, $dark)] as $mode => $tokens) {
            $token = fn (string $name): string => $tokens["--og-{$name}"]
                ?? $tokens['--og-'.str_replace('header-', '', $name)];

            foreach ([
                ['ink', 'canvas'],
                ['muted', 'canvas'],
                ['on-primary', 'primary'],
                ['on-danger', 'danger'],
                ['header-ink', 'header-canvas'],
                ['header-muted', 'header-canvas'],
            ] as [$text, $background]) {
                expect([$token($text), $token($background)])->each->toMatch('/^#[0-9a-f]{6}$/i');

                $values = [$luminance($token($text)), $luminance($token($background))];
                $ratio = (max($values) + 0.05) / (min($values) + 0.05);

                if ($ratio < 4.5) {
                    $failures[] = sprintf('%s %s: %s on %s is %.2f:1', $palette, $mode, $text, $background, $ratio);
                }
            }
        }
    }

    expect($themes->palettes($slug))->not->toBeEmpty()
        ->and($failures)->toBe([]);
})->with(['default', 'default-2', 'scrapbook', 'scrapbook-2', 'salon']);
