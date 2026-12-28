<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\User;
use App\Support\AppPasswords;
use App\Support\PhotoUploads;
use App\Support\SiteSettings;
use App\Support\WebDav\AlbumFolder;
use App\Support\WebDav\Sapi;
use App\Support\WebDav\TemporaryFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Sabre\DAV\Exception;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Locks\Backend\File as LockFile;
use Sabre\DAV\Locks\Plugin as LocksPlugin;
use Sabre\DAV\Server;
use Sabre\HTTP\Request as DavRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * WebDAV at /dav (Settings → Users & visitors, off by default): the albums a
 * person may work on as folders (App\Support\WebDav). People sign in with their
 * e-mail address and an app password, never their account password, and need
 * the "use webdav" permission. Runs outside the web middleware: no session,
 * cookies or CSRF token.
 */
class WebDavController extends Controller
{
    /** Methods the route accepts. */
    public const METHODS = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS', 'PROPFIND', 'PROPPATCH', 'MKCOL', 'MOVE', 'COPY', 'LOCK', 'UNLOCK'];

    /** Wrong app passwords per address and minute. */
    private const ATTEMPTS = 10;

    public function __invoke(Request $request): Response
    {
        abort_unless(SiteSettings::webdavEnabled(), 404);

        $user = $this->user($request);

        if (! $user) {
            return response('', 401, ['WWW-Authenticate' => 'Basic realm="'.addslashes(SiteSettings::name()).'", charset="UTF-8"']);
        }

        abort_unless($user->can(Permission::UseWebdav->value), 403);

        // For this request only: Auth::login() would start a session and log a sign-in each time.
        Auth::setUser($user);

        return $this->serve($request, $user);
    }

    /** The active account whose app password was sent, if any. */
    private function user(Request $request): ?User
    {
        $email = (string) $request->getUser();
        $token = (string) $request->getPassword();

        if ($email === '' || $token === '') {
            return null;
        }

        $key = 'webdav:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, self::ATTEMPTS), 429);

        $user = AppPasswords::user($email, $token);

        if (! $user) {
            RateLimiter::hit($key);

            return null;
        }

        return $user->mustConfirmEmail() || $user->awaiting_approval ? null : $user;
    }

    private function serve(Request $request, User $user): Response
    {
        // Pruned with unfinished uploads (PhotoUploads::prune()).
        $folder = PhotoUploads::CHUNK_DIRECTORY.'/webdav-'.$user->id;
        Storage::disk('local')->makeDirectory($folder.'/temp');
        $folder = Storage::disk('local')->path($folder);

        Server::$exposeVersion = false;
        $server = new Server(new AlbumFolder($user), new Sapi);
        $server->setBaseUri(rtrim((string) parse_url(url('dav'), PHP_URL_PATH), '/').'/');
        $server->addPlugin(new LocksPlugin(new LockFile($folder.'/locks')));
        $server->addPlugin(new TemporaryFiles($folder.'/temp'));
        // A copy would upload every photo again.
        $server->on('beforeMethod:COPY', fn () => throw new Forbidden(__('Copying is not supported. Upload the photos instead.')));
        $server->on('exception', fn (Throwable $e) => $e instanceof Exception ? null : report($e));

        $server->httpRequest = new DavRequest($request->getMethod(), $request->getRequestUri(), $request->headers->all(), $request->getContent(true));
        $server->start();

        $response = $server->httpResponse;
        $body = $response->getBody();
        $length = $response->getHeader('Content-Length');

        return new StreamedResponse(function () use ($body, $length) {
            if (is_resource($body)) {
                // A part of a file (206) stops at Content-Length, not at the end of the file.
                $output = fopen('php://output', 'wb');
                stream_copy_to_stream($body, $output, $length === null ? null : (int) $length);
                fclose($output);
                fclose($body);
            } elseif (is_string($body)) {
                echo $body;
            } elseif (is_callable($body)) {
                $body();
            }
        }, $response->getStatus(), $response->getHeaders());
    }
}
