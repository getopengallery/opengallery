<?php

use App\Extensions\ThemeManager;
use Illuminate\Support\Facades\File;

afterEach(fn () => File::deleteDirectory(app(ThemeManager::class)->path()));

/** A theme whose "viewer" select sets several variables per option, over a light canvas. */
$viewerTheme = fn (array $field = [], array $extra = []) => array_merge([
    'name' => 'Viewer',
    'variables' => ['--og-viewer-canvas' => '#FFFFFF', '--og-viewer-ink' => '#111111'],
    'palettes' => ['night' => ['variables' => ['--og-viewer-canvas' => '#222222']]],
    'settings' => [['label' => 'Viewer', 'fields' => [array_merge([
        'key' => 'viewer',
        'type' => 'select',
        'label' => 'Viewer',
        'default' => '',
        'options' => ['' => 'Auto', 'dark' => 'Dark', 'light' => 'Light'],
        'css_variables' => ['dark' => ['--og-viewer-canvas' => '#000000', '--og-viewer-ink' => '#FFFFFF']],
    ], $field)]]],
], $extra);

it('sets every variable of the chosen option in the light variables and the CSS, and none in dark', function () use ($viewerTheme) {
    $themes = useThemeManifests(['viewer' => $viewerTheme()], 'viewer');
    $themes->saveOptions('viewer', ['viewer' => 'dark']);

    [$light, $dark] = $themes->resolvedVariables();

    expect($light)->toMatchArray(['--og-viewer-canvas' => '#000000', '--og-viewer-ink' => '#FFFFFF'])
        ->and($dark)->toBe([])
        ->and($themes->cssVariables())->toBe(':root { --og-viewer-canvas: 0 0 0; --og-viewer-ink: 255 255 255; }');
});

it('leaves the variables alone for an option without an entry and for the empty default', function (?string $choice) use ($viewerTheme) {
    $themes = useThemeManifests(['viewer' => $viewerTheme()], 'viewer');
    $choice === null || $themes->saveOptions('viewer', ['viewer' => $choice]);

    expect($themes->resolvedVariables()[0])->toMatchArray(['--og-viewer-canvas' => '#FFFFFF', '--og-viewer-ink' => '#111111']);
})->with([
    'an option without an entry' => 'light',
    'the empty default' => null,
]);

it('wins over the same variable from a palette and from the field\'s own css_variable', function () use ($viewerTheme) {
    $themes = useThemeManifests(['viewer' => $viewerTheme(
        [],
        ['settings' => [['label' => 'Viewer', 'fields' => [
            ['key' => 'palette', 'type' => 'palette', 'label' => 'Palette', 'default' => 'night'],
            ['key' => 'viewer', 'type' => 'select', 'label' => 'Viewer', 'css_variable' => '--og-viewer-canvas', 'options' => ['dark' => 'Dark'],
                'css_variables' => ['dark' => ['--og-viewer-canvas' => '#000000']]],
        ]]]],
    )], 'viewer');

    expect($themes->resolvedVariables()[0]['--og-viewer-canvas'])->toBe('#222222');

    $themes->saveOptions('viewer', ['palette' => 'night', 'viewer' => 'dark']);

    expect($themes->resolvedVariables()[0]['--og-viewer-canvas'])->toBe('#000000');
});

it('ignores the map of a field hidden by visible_if', function () use ($viewerTheme) {
    $themes = useThemeManifests(['viewer' => $viewerTheme(['visible_if' => ['custom' => true]])], 'viewer');
    $themes->saveOptions('viewer', ['viewer' => 'dark', 'custom' => false]);

    expect($themes->resolvedVariables()[0]['--og-viewer-canvas'])->toBe('#FFFFFF');

    $themes->saveOptions('viewer', ['viewer' => 'dark', 'custom' => true]);

    expect($themes->resolvedVariables()[0]['--og-viewer-canvas'])->toBe('#000000');
});

it('lets a child theme replace the map of one option and keeps the parent\'s other options', function () use ($viewerTheme) {
    $themes = useThemeManifests([
        'viewer' => $viewerTheme(['css_variables' => [
            'dark' => ['--og-viewer-canvas' => '#000000', '--og-viewer-ink' => '#FFFFFF'],
            'light' => ['--og-viewer-canvas' => '#EEEEEE'],
        ]]),
        'child' => ['name' => 'Child', 'parent' => 'viewer', 'settings' => [['label' => 'Viewer', 'fields' => [
            ['key' => 'viewer', 'css_variables' => ['dark' => ['--og-viewer-canvas' => '#101010']]],
        ]]]],
    ], 'child');

    $themes->saveOptions('child', ['viewer' => 'dark']);
    [$dark] = $themes->resolvedVariables();

    $themes->saveOptions('child', ['viewer' => 'light']);
    [$light] = $themes->resolvedVariables();

    expect($dark)->toMatchArray(['--og-viewer-canvas' => '#101010', '--og-viewer-ink' => '#111111'])
        ->and($light['--og-viewer-canvas'])->toBe('#EEEEEE');
});
