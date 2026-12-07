<?php

namespace App\Support\WebDav;

use Sabre\HTTP\Request;
use Sabre\HTTP\ResponseInterface;

/** Lets sabre run inside Laravel: WebDavController hands it the request and sends its response. */
class Sapi extends \Sabre\HTTP\Sapi
{
    public static function getRequest(): Request
    {
        return new Request('GET', '/');
    }

    public static function sendResponse(ResponseInterface $response): void {}
}
