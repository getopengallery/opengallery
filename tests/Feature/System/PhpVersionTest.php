<?php

use App\Support\Setup\Requirements;
use Illuminate\Support\Facades\File;

it('names the same minimum PHP version everywhere it is written', function () {
    $composer = json_decode(File::get(base_path('composer.json')), true);
    [$major, $minor, $patch] = array_map('intval', explode('.', Requirements::PHP_VERSION));
    $versionId = $major * 10000 + $minor * 100 + $patch;

    expect($composer['require']['php'])->toBe('^'.Requirements::PHP_VERSION)
        ->and($composer['config']['platform']['php'])->toBe(Requirements::PHP_VERSION);

    // The checks in front of the autoloader cannot read the constant.
    foreach (['public/index.php', 'artisan'] as $entryPoint) {
        expect(File::get(base_path($entryPoint)))
            ->toContain("PHP_VERSION_ID < {$versionId}", 'PHP '.Requirements::PHP_VERSION.' or newer');
    }
});
