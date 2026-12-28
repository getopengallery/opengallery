<?php

namespace Plugins\UiInventory\Http;

use Closure;
use Illuminate\Http\Request;
use Plugins\UiInventory\Inventory;
use Symfony\Component\HttpFoundation\Response;

/** Every inventory route is a 404 unless the gallery runs locally with debug on. */
class EnsureInventoryIsOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Inventory::isOpen(), 404);

        return $next($request);
    }
}
