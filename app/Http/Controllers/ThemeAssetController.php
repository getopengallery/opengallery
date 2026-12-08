<?php

namespace App\Http\Controllers;

use App\Extensions\ThemeManager;
use App\Models\Photo;
use App\Support\PhotoFileResponse;
use App\Support\PhotoLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ThemeAssetController extends Controller
{
    /** An image uploaded in a theme's settings (private disk, "themes/{slug}/..."). */
    public function upload(string $path): StreamedResponse
    {
        abort_unless(str_starts_with($path, 'themes/') && ! str_contains($path, '..'), 404);
        abort_unless(Storage::disk(ThemeManager::UPLOAD_DISK)->exists($path), 404);

        $response = Storage::disk(ThemeManager::UPLOAD_DISK)->response($path);
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'public, max-age=86400');

        return $response;
    }

    /**
     * A photo chosen in the active theme's settings (e.g. the landing page's
     * background). Served to every visitor, even from a private album:
     * choosing a photo there publishes it on the site, and only there.
     */
    public function photo(Request $request, ThemeManager $themes, Photo $photo, string $conversion = 'preview'): Response
    {
        abort_unless(in_array($photo->id, $themes->imagePhotoIds(), true), 404);

        $media = $photo->original();
        abort_unless($media && $media->hasGeneratedConversion($conversion), 404);

        $disk = Storage::disk($media->conversions_disk);
        $path = $media->getPathRelativeToRoot($conversion);
        abort_unless($disk->exists($path), 404);

        return PhotoFileResponse::make($request, $disk, $path, withoutLocation: PhotoLocation::isHiddenFrom($request->user(), $photo, false), contentType: Photo::CONVERSION_MIME_TYPE);
    }

    public function __invoke(ThemeManager $themes, string $theme, string $path): BinaryFileResponse
    {
        $file = $themes->assetPath($theme, $path);
        abort_unless($file, 404);

        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'css' => 'text/css',
            'js' => 'application/javascript',
            'svg' => 'image/svg+xml',
            'woff2' => 'font/woff2',
            default => mime_content_type($file) ?: 'application/octet-stream',
        };

        return response()->file($file, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }
}
