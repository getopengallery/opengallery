<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Plugins\FaceTagging\FaceTagging;
use Tests\FaceTaggingTestCase;

require_once __DIR__.'/FaceTaggingTestCase.php';
require_once __DIR__.'/Helpers.php';

pest()->extend(FaceTaggingTestCase::class)
    ->use(RefreshDatabase::class)
    // RefreshDatabase migrates once per process, maybe without the plugin; this adds its tables.
    ->beforeEach(fn () => FaceTagging::setUp())
    ->in(__DIR__);
