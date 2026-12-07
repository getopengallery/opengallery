<?php

namespace App\Http\Middleware;

use App\Support\ProductionCaches;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps Laravel's and Filament's production caches built on live sites and
 * drops them as soon as they no longer match the code or `.env` (see
 * ProductionCaches). Building happens after the response is sent.
 *
 * Files (routes/files.php) leave that to the pages: one page loads dozens of
 * them, and the check reads dozens of file dates. They are told apart by
 * address, because the check runs before the route is known: outdated code
 * or routes must not be able to stop it.
 */
class KeepProductionCachesFresh
{
    /** Addresses of the routes in routes/files.php. */
    private const FILES = [
        'media/*',
        'pages/*/photos/*',
        'avatars/*',
        'help/assets/*',
        'robots.txt',
        'sitemap.xml',
        's/*/cover',
        'albums/*/cover',
        'site/*',
        'manifest.webmanifest',
        'app-icons/*',
        'theme-media/*',
        'theme-photos/*',
        'themes/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is(...self::FILES)) {
            ProductionCaches::check();
        }

        return $next($request);
    }
}
