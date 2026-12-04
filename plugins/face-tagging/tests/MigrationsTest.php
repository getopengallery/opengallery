<?php

use Illuminate\Support\Facades\Schema;
use Plugins\FaceTagging\FaceTagging;

it('removes all its tables with the data, leaves the others and can set them up again', function () {
    $tables = ['face_tagging_personas', 'face_tagging_faces', 'face_tagging_scans', 'face_tagging_tag_links', 'face_tagging_audit'];

    FaceTagging::removeData();

    expect(array_filter($tables, Schema::hasTable(...)))->toBe([])
        ->and(FaceTagging::isSetUp())->toBeFalse()
        ->and(Schema::hasTable('photos'))->toBeTrue();

    FaceTagging::setUp();
    FaceTagging::setUp();

    expect(array_filter($tables, Schema::hasTable(...)))->toBe($tables)
        ->and(FaceTagging::isSetUp())->toBeTrue();
});
