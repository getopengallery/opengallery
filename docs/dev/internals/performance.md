---
order: 70
---

# Speed

OpenGallery runs on shared hosting, so speed comes from doing less per request, not from extra servers. This page explains the mechanisms and the rules for new code.

## Work once per request

- **Settings**: `Setting::get()` reads all settings from the cache store once per request (`Cache::memo()`), see [Site settings internals](../architecture/site-settings.md).
- **`App\Support\RequestMemo`**: a scoped instance for values that are worked out once and reused during the request: the albums shared with a person (`Album::idsSharedWith()`), the roles of listed people and the roles a person may hand out (`HeldRoles`, `Role::idsAssignableBy()`, for `User::canManage()`), the albums above a list of albums (`AlbumPaths`), trash counts (`TrashActions::count()`), the pages linked in menus (`Page::linkable()`) and the order of images on the page (`ImageLoading`). It starts empty for every HTTP request (`RequestHandled`), queued job and test, and is never written to the cache, so it may hold access decisions. Whoever changes what a value depends on calls `forget($prefix)`; `AppServiceProvider` and the models do this for shares, group members, roles and their permissions, albums, the trash and pages. A rolled-back transaction (`TransactionRolledBack`) forgets the role and album values too, because it undoes changes without a model event.
- **Lists of albums and people**: a list reads what its rows need together instead of once per row. `Album::scopeSharingPaths()` hands the albums it found to `AlbumPaths::share()`, so the first `Album::path()` reads every album above all of them with one query per level (`Photo::containingAlbums()` uses it); `parent_id` decides what the parent is, the `tree_path` only says which albums to read in one go, so an outdated tree path costs queries, not a wrong path. `User::scopeWithManageChecks()` announces the people of a list to `HeldRoles`, whose first `idsOf()` reads all their roles in one query; a list that never calls `canManage()` reads none. Use these scopes on a new list that shows album paths or checks `canManage()` for each row.

Rules: never cache an access decision across requests (a revoked share must count at once), and never use `once()` for request state (it survives between queued jobs).

## Photo files

Photos, profile pictures, branding and theme images are served by the routes in `routes/files.php`, not by the `web` stack (`bootstrap/app.php`):

| Group | Middleware | Routes |
| --- | --- | --- |
| `files` | `EncryptCookies`, `ReadOnlySession`, `SubstituteBindings`, `SetLocale`, `EnsureAccountIsActive` | `media.show`, `pages.photo`, `avatars.show`, `docs.asset` |
| `static` | `SubstituteBindings` | `site.asset`, `theme.upload`, `theme.asset`, `web-app.*`, `search.robots`, `search.sitemap`, `albums.shared.cover`, `albums.cover` |

`App\Http\Middleware\ReadOnlySession` reads the visitor's session (who is logged in, which albums they unlocked with a share link or password) but never saves it: no session row is written or created and no cookie or CSRF token is sent. A "remember me" cookie is ignored there; the next page view signs the person in again. It sits in the middleware priority list after `StartSession`, so `auth` on these routes sees the session. Access checks stay in the controllers.

With `config('gallery.sendfile')` set (`GALLERY_SENDFILE=apache|nginx`), `PhotoFileResponse` returns an empty response with `X-Sendfile` (absolute path) or `X-Accel-Redirect` (`gallery.sendfile_nginx_prefix` + path below `storage/`) instead of streaming, only for files inside `storage/`. `App\Support\PhotoFileResponse` sends the file after those checks: `Cache-Control: private, max-age=86400`, `ETag` and `Last-Modified`, and `304 Not Modified` for an unchanged file. See [Media library](media-library.md#serving-photos).

`PhotoFileResponse::make()` takes the content type of files the gallery made itself (the `Photo::CONVERSION_MIME_TYPE` of thumbnails and previews, passed by `MediaController`), so PHP's MIME database is not loaded for each one; originals and uploaded files are still looked at. `BrandingController` sets the type of logos and icons from the ending of the stored file (`CONTENT_TYPES`), which the upload (`hashName()`) chose from the file's content; a file with another ending is looked at, and SVGs keep their restrictive `Content-Security-Policy`. `AlbumAccess::canView()` and `Album::isVisibleTo()` check the owner, visibility and password first and look up direct access through roles last, which costs several queries.

## Photo sizes

Each photo has three WebP conversions (`Photo::CONVERSION_SIZES`): `preview` (1920 px), `thumb` (720 px) and `small` (360 px). `preview` is made first and `App\Support\ConversionsFromPreview` (the media library's image generator) starts `thumb` and `small` from it, so the original is decoded once per upload. Blocks offer `small` and `thumb` in a `srcset` (`App\Support\Srcset`), see [Blocks](../extending/blocks.md#loading-photos). Photos uploaded before `small` existed get it from the background jobs (`App\Support\SmallThumbnails`, made from their `thumb`).

## Many items at once

Code that handles a list reads what it needs for the whole list, not for each item, and keeps events as they are:

- Adding or removing many photos goes through `Album::addPhotos()`, `removePhotos()` and `detachPhotos()`, tagging many through `Tagging::addToAll()` and `removeFromAll()`; see [Many photos at once](media-library.md#many-photos-at-once).
- `Setting::putMany()` stores the values of a settings page together, see [Site settings](../architecture/site-settings.md#how-a-setting-flows).
- `PhotoZip::photos($ids)` loads the photos of a zip a few at a time (a lazy collection), so a zip of a large selection stays within the memory of shared hosting.
- `Favorites::page()` first reads only ids, asks each album once and loads just the photos of the page, see [Downloads and favourites](../architecture/access-model.md#downloads-and-favourites).
- A search is an `AlbumSearch` instance: `albums()` and `photos()` share the tags the term finds.

## Statistics

The Statistics page and the dashboard's figures read from `App\Support\Statistics\*` (see [Activity log internals](activity-log.md#statistics-and-the-dashboard)): aggregate queries on `activity_events`, `media` and `users`, each cached for 600 seconds with site-wide keys, so the page costs a handful of queries a few times an hour. File sizes are not read from disk when the page opens; they are stored as media custom properties and filled by a background task ([File sizes](media-library.md#file-sizes)).

## Admin pages

What is the same on every admin page is a cached file, not part of the page: the admin's styles and scripts are built files (see [Frontend build](../contributing/frontend-build.md#what-is-built)), and only the theme's variables are inline. Markup that repeats per photo is kept small: the tile's icons are one `<symbol>` per page, and the filter bar loads the choices of a relationship filter, with its counts, only when its chip is opened ([The filter bar](admin-ui.md#the-filter-bar)). Filament's own row actions are the largest remaining part of a list.

## Production caches

Live sites (`APP_ENV=production`) keep Laravel's configuration, route and event caches and Filament's component and icon caches built without anyone running a command (`App\Support\ProductionCaches`, run by the global `KeepProductionCachesFresh` middleware on every request except the file routes below):

- The check reads dozens of file dates and one page loads dozens of files, so addresses in `KeepProductionCachesFresh::FILES` skip it; the next page does it. The middleware runs before the route is known, so the list is of addresses (`$request->is()`), not route names. **A new route in `routes/files.php` needs its address in that list**, or its requests keep paying for the check (`ProductionCachesTest` fails when a `files` or `static` route is missing). Do not add a page to it: outdated code or routes must not be able to stop the check.

- A request without caches builds them after the response is sent. While building fails (for example because `bootstrap/cache` is not writable), it is tried at most once an hour and **Site health** reports it.
- `config('gallery.code_fingerprint')` records the dates of `.env`, `bootstrap/app.php`, the route and configuration files, the installed packages, the admin page folders and the plugins when the configuration cache is built. A request whose live fingerprint differs drops the caches at once and rebuilds them, so uploading a new release or editing `.env` needs no command.
- Filament's component list lives in `bootstrap/cache/filament`, which the updater's cache reset does not remove. A request whose admin panel was loaded from that list never writes it back while the caches are rebuilt: it drops the list before `route:cache`, and the next request discovers the current pages and caches them. Its compiled OPcache copy is invalidated too, so the first visit does not show the old menu. New admin pages therefore appear after an update.
- The updater deletes the old configuration cache but not that list, which could still name a page the new version removed and fail while the panel boots, before any middleware runs. The app writes the list only while the configuration is cached, so `AdminPanelProvider::panel()` first calls `ProductionCaches::dropOrphanedAdmin('admin')`, which deletes the list (and its OPcache copy) whenever the configuration cache is missing. It must run before `Panel::id()`, because `id()` reads the list straight away.
- Enabling or disabling a plugin (`PluginManager::enable()` / `disable()`) drops the caches and rebuilds Laravel's after the response. Filament's are cached by the next request, because the admin panel of the current request still has the old plugins.
- The configuration cache holds only what the files say. While it is built, `AppServiceProvider::boot()` skips `SiteSettings::apply()` and the theme's view paths (`ProductionCaches::buildingConfigCache()`), so no decrypted secret and no theme folder is written into `bootstrap/cache/config.php`. Stored settings are applied on every request as before.
- Compiled views are left to Blade (compiled on first use and kept).

`GALLERY_OPTIMIZE=false` turns the automatic caches off. Development (`APP_ENV=local`) never builds them; caches you build by hand there are still dropped when the files change. Filament's and Blade Icons' Artisan commands only exist on the command line, so `ProductionCaches` calls their APIs directly, and it puts the request's application back after `config:cache` (which boots a fresh one).

Rules: no `env()` outside `config/`, no closures in configuration files, and nothing in a plugin's `register()` or `boot()` that only works without the route cache.

## Photos by upload date

The index on `photos.created_at` + `deleted_at` (migration `add_created_at_index_to_photos_table`) lets the database read the newest photos in order and stop after the page. The media library, the photo picker and the uploads of the last days on the dashboard use it instead of sorting the whole library (measured with MySQL 8.4 and SQLite). On SQLite, lists limited to one person's uploads or to the albums someone may see still start from `photos.uploader_id`.

- The index starts with `created_at` on purpose. `deleted_at` is null for nearly every photo, so an index that starts with it makes MySQL look up almost the whole library row by row. Sorting by title, counting photos for people who are not staff and pages of very large albums got slower with such an index, although the trash got faster.
- MySQL also walks this index for a list that a filter or search narrows down to a few photos. It then reads most of the library in date order, which is slower than sorting the few matches. Keep that in mind when you add a filter: one that a join or another index answers (album, tag, uploader) is not affected.

## SQLite

MySQL and MariaDB index every foreign key by themselves; on SQLite the migration `add_foreign_key_indexes_for_sqlite` adds the indexes the gallery looks things up by (`photos.uploader_id`, `albums.parent_id`, `albums.cover_photo_id`, `activity_events.user_id` and `album_id`). It does nothing on other databases.

SQLite allows one writer at a time, and every request writes its session. `config/database.php` therefore sets `busy_timeout` to 10 seconds and `transaction_mode` to `IMMEDIATE`, so requests wait for the lock instead of failing with "database is locked". Keep slow work such as image processing out of transactions (see [Photo uploads](uploads.md#making-a-photo)). The journal mode stays at SQLite's default: WAL is not safe on the network file systems some shared hosts use.

## Loading pages

The first `ImageLoading::EAGER` (6) photos of a page load straight away, the first with `fetchpriority="high"`; the rest load lazily. `public/.htaccess` compresses text and lets browsers keep the hashed files in `public/build/assets` for a year (`immutable`) and Filament's files for a week. See [Speed](../../user/getting-started/installation.md#speed) in the installation guide.
