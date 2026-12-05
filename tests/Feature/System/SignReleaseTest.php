<?php

use App\Enums\UpdateChannel;
use App\Support\Setup\Requirements;
use App\Support\Updates\ReleaseManifest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->root = storage_path('framework/testing/sign-'.Str::lower(Str::random(10)));
    File::ensureDirectoryExists($this->root);

    $pair = sodium_crypto_sign_keypair();
    $this->keyFile = "{$this->root}/secret.key";
    File::put($this->keyFile, base64_encode(sodium_crypto_sign_secretkey($pair)));
    config(['gallery.update_keys.stable' => base64_encode(sodium_crypto_sign_publickey($pair))]);

    $this->manifest = "{$this->root}/opengallery-v1.2.0.update.json";
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('signs the PHP version the release itself needs, not the one of the signing code', function () {
    $zip = releaseZip($this->root, '1.2.0', ['composer.json' => json_encode(['config' => ['platform' => ['php' => '8.4.1']]])]);

    $this->artisan('gallery:release-sign', ['zip' => $zip['path'], '--key-file' => $this->keyFile])->assertSuccessful();

    $manifest = ReleaseManifest::fromArray(json_decode(File::get($this->manifest), true));
    $manifest->verify(UpdateChannel::Stable);

    expect($manifest->requiresPhp)->toBe('8.4.1')->not->toBe(Requirements::PHP_VERSION);
});

it('refuses to sign a release that does not name the PHP version it needs', function (array $files) {
    $zip = releaseZip($this->root, '1.2.0', $files);

    $this->artisan('gallery:release-sign', ['zip' => $zip['path'], '--key-file' => $this->keyFile])
        ->expectsOutputToContain('config.platform.php')
        ->assertFailed();

    expect(File::exists($this->manifest))->toBeFalse();
})->with([
    'no composer.json' => [[]],
    'broken composer.json' => [['composer.json' => '{']],
    'no platform version' => [['composer.json' => '{"require":{"php":"^8.3"}}']],
    'only major and minor' => [['composer.json' => '{"config":{"platform":{"php":"8.3"}}}']],
    'a constraint' => [['composer.json' => '{"config":{"platform":{"php":"^8.3.0"}}}']],
    'not a string' => [['composer.json' => '{"config":{"platform":{"php":8}}}']],
]);
