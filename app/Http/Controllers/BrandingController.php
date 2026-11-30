<?php

namespace App\Http\Controllers;

use App\Support\SiteSettings;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves the uploaded logo / favicon from private storage, so no
 * `storage:link` is needed on shared hosting.
 */
class BrandingController extends Controller
{
    /**
     * Image types by the ending of the stored file, which was chosen from the
     * file's content on upload. Looking the type up again would load PHP's
     * MIME database; a file with another ending is still looked at.
     */
    private const CONTENT_TYPES = [
        'ico' => 'image/vnd.microsoft.icon',
        'jpeg' => 'image/jpeg',
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
    ];

    public function __invoke(string $asset): StreamedResponse
    {
        $path = SiteSettings::assetPath($asset);
        abort_unless($path, 404);

        $type = self::CONTENT_TYPES[pathinfo($path, PATHINFO_EXTENSION)] ?? null;
        $response = Storage::disk(SiteSettings::DISK)->response($path, headers: ['Content-Type' => $type]);

        // Uploaded SVGs must never execute scripts when opened directly.
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'public, max-age=31536000, immutable');

        return $response;
    }
}
