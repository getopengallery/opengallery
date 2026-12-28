---
order: 25
---

# WebDAV

Albums can be opened as a network drive at `{site}/dav`. It is built on `sabre/dav` (pure PHP, no extension needed) and is off by default. For what people see and can do, see [Working with albums over WebDAV](../../user/content/webdav.md).

## Switches

- `SiteSettings::WEBDAV` (`access.webdav`, `SiteSettings::webdavEnabled()`), set on the Users & visitors settings page (`AccessSettings`). While it is off the controller answers 404.
- The permission `Permission::UseWebdav` (`use webdav`), seeded for `admin`, `moderator` and `uploader` in `RolesAndPermissionsSeeder::matrix()`. Without it the answer is 403.

## Route

`routes/files.php` registers `Route::match(WebDavController::METHODS, '/dav/{path?}', WebDavController::class)` with `where('path', '.*')`. It is outside the `web` group: no session, cookies, CSRF token or `EnsureAccountIsActive`. It also drops `ValidatePostSize`, because a photo is capped by the upload size limit in `AlbumFolder::createFile()` and not by `post_max_size`. `public/.htaccess` must pass the `Authorization` header to PHP (it already does with `RewriteRule .* - [E=HTTP_AUTHORIZATION:...]`); a host or proxy that strips it makes every sign-in fail.

The same file must skip Laravel's "Redirect Trailing Slashes If Not A Folder" rule for `/dav`: WebDAV names every folder with a trailing slash, and macOS Finder and the Windows WebClient do not follow a 301 on `PROPFIND`, `OPTIONS` or `LOCK`. The first condition of that block is `RewriteCond %{REQUEST_URI} !/dav(/|$)`. It has to stay first, because the `RewriteRule` reads `%1` from the last matched condition, `(.+)/$`. A test client and `php artisan serve` never read `.htaccess`, so only a real Apache or LiteSpeed host shows the problem; nginx does not use the file and routes `/dav` and `/dav/` alike. The updater keeps an existing `public/.htaccess` (see [Updates](updates.md)), so installs from before this line need it added by hand (see [Working with albums over WebDAV](../../user/content/webdav.md#if-finder-or-windows-cannot-connect)).

## Signing in

`App\Http\Controllers\WebDavController` reads HTTP Basic credentials: the e-mail address and an [app password](../architecture/security.md#app-passwords) (`App\Support\AppPasswords::user()`); the account password never works. Missing or wrong credentials get 401 with `WWW-Authenticate: Basic`. Each wrong password counts in `RateLimiter` under `webdav:{ip}`: 10 per minute, then 429. Because the middleware group is missing, the controller refuses accounts that must confirm their e-mail address or await approval itself.

The user is set with `Auth::setUser()` for this request only. `Auth::login()` would start a session and log a sign-in on every request. App passwords skip two-factor sign-in.

## The tree

`App\Support\WebDav` holds the nodes handed to `Sabre\DAV\Server`:

| Class | Node |
| --- | --- |
| `AlbumFolder` | The root and every album. The children are `Album::workableBy()` albums (own, collaborator roles, all for `edit any album`), never collections or system albums; sub-albums nest like the album tree. Same-named albums and photos get ` (id)` added. It creates photos (`createFile()`), albums (`createDirectory()`), renames and deletes. |
| `PhotoFile` | A photo's original. Reads strip GPS through `PhotoLocation::isHiddenFrom()` for people who may not update the photo. It cannot be overwritten or renamed. Deleting trashes the photo; moving needs `upload` on the target album and `removePhotos` on the source. |
| `TemporaryFiles` | A `TemporaryFileFilterPlugin` that keeps `._*`, `.DS_Store`, `Thumbs.db` and the empty files Windows and macOS send before the real PUT (an empty PUT or a LOCK on a missing file) out of the albums. |
| `Sapi` | Lets sabre run inside Laravel's request instead of reading PHP's globals. `WebDavController` sends sabre's response itself and copies only `Content-Length` bytes, so a partial download (`206` for a `Range` header, as Finder sends) ends where it should. |

Every action goes through the existing policies (`upload`, `create`, `createSubAlbum`, `editSettings`, `delete`) and the upload code (`PhotoUploads`: size limit, accepted types, storage limit, compression), so WebDAV has no access rules of its own. New albums are private. Deleting moves albums and photos to the trash.

Refused on purpose: `COPY` (it would upload every photo again, `Forbidden` from `beforeMethod:COPY`), overwriting or renaming photos, and moving albums (sabre would fall back to copy and delete).

## Housekeeping

Locks and the files `TemporaryFiles` keeps aside live under `upload-chunks/webdav-{user id}` on the `local` disk and are removed with unfinished uploads by `PhotoUploads::prune()` (see [Photo uploads](uploads.md#housekeeping)). Exceptions that are not sabre's own are reported with `report()`.
