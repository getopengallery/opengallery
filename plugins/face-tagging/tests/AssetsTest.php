<?php

use Plugins\FaceTagging\FaceTagging;

it('serves each file the scanning browser needs, to be kept for good', function (string $file, string $type) {
    $response = $this->get(FaceTagging::assetUrl($file))->assertOk();

    $response->assertHeader('Content-Type', $type)->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('public', 'max-age=31536000', 'immutable')
        ->and($response->baseResponse->getFile()->getSize())->toBeGreaterThan(0);
})->with([
    ['worker.js', 'text/javascript; charset=utf-8'],
    ['human.esm.js', 'text/javascript; charset=utf-8'],
    ['models/blazeface.json', 'application/json'],
    ['models/blazeface.bin', 'application/octet-stream'],
    ['models/facemesh.json', 'application/json'],
    ['models/facemesh.bin', 'application/octet-stream'],
    ['models/faceres.json', 'application/json'],
    ['models/faceres.bin', 'application/octet-stream'],
]);

it('returns 404 for anything else', function (string $file) {
    $this->get('face-tagging/assets/1/'.$file)->assertNotFound();
})->with([
    'a real file under another address' => 'js/worker.js',
    'the licence' => 'human/LICENSE',
    'the manifest, by climbing up' => '../plugin.json',
    'a source file, by climbing out of the models' => 'models/../../src/FaceTagging.php',
    'an encoded climb' => '..%2F..%2F..%2F.env',
]);
