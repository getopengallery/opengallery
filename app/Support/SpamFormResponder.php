<?php

namespace App\Support;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Spatie\Honeypot\SpamResponder\SpamResponder;

/**
 * What a form gets that fell into the spam trap (spatie/laravel-honeypot):
 * itself again with a message, instead of the package's blank page, because a
 * person can fall in too (sent within a second, or a hidden field filled in
 * for them).
 */
class SpamFormResponder implements SpamResponder
{
    public function respond(Request $request, Closure $next): RedirectResponse
    {
        // Both protected forms have an e-mail field, so the message shows there.
        return back()
            ->onlyInput('name', 'email')
            ->withErrors(['email' => __('The form could not be sent. Please wait a moment and try again.')]);
    }
}
