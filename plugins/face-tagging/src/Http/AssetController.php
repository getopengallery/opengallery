<?php

namespace Plugins\FaceTagging\Http;

use App\Http\Controllers\Controller;
use Plugins\FaceTagging\FaceTagging;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the detection worker, the library and the models from the plugin's
 * folder, so nothing is loaded from other servers. The address holds a version,
 * so browsers may keep the files for good.
 */
class AssetController extends Controller
{
    public function __invoke(string $version, string $file): BinaryFileResponse
    {
        abort_unless(isset(FaceTagging::ASSETS[$file]), 404);

        return response()->file(FaceTagging::assetPath($file), [
            'Content-Type' => match (pathinfo($file, PATHINFO_EXTENSION)) {
                'js' => 'text/javascript; charset=utf-8',
                'json' => 'application/json',
                default => 'application/octet-stream',
            },
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
