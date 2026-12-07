<?php

namespace App\Support\WebDav;

use Sabre\DAV\TemporaryFileFilterPlugin;

/**
 * Keeps files that are not photos out of the albums: the system files sabre
 * already knows (._*, .DS_Store, Thumbs.db, …) and the empty file Windows and
 * macOS create (PUT without content, or LOCK) before they send the real one.
 * Those wait in a folder of their own, which PhotoUploads::prune() empties.
 */
class TemporaryFiles extends TemporaryFileFilterPlugin
{
    protected function isTempFile($path)
    {
        if ($location = parent::isTempFile($path)) {
            return $location;
        }

        $location = $this->getDataDir().'/sabredav_'.md5($path).'.tempfile';
        $request = $this->server->httpRequest;
        $method = $request->getMethod();

        $placeholder = ($method === 'LOCK' || ($method === 'PUT' && $request->getHeader('Content-Length') === '0'))
            && ! $this->server->tree->nodeExists($path);

        if ($placeholder) {
            return $location;
        }

        // The real content replaces the empty file.
        if ($method === 'PUT') {
            @unlink($location);

            return false;
        }

        return is_file($location) ? $location : false;
    }
}
