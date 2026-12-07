<?php

namespace App\Http\Controllers;

use App\Support\AppPasswords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * App passwords on the profile (App\Support\AppPasswords): create one, which
 * is shown once, or revoke one.
 */
class AppPasswordController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('createAppPassword', [
            'name' => ['required', 'string', 'max:100'],
            'current_password' => ['required', 'current_password'],
        ]);

        [, $token] = AppPasswords::create($request->user(), $validated['name']);

        return redirect()->route('profile.edit')
            ->with('status', 'app-password-created')
            ->with('app_password', $token);
    }

    public function destroy(Request $request, int $appPassword): RedirectResponse
    {
        abort_unless($request->user()->appPasswords()->whereKey($appPassword)->delete() > 0, 404);

        return redirect()->route('profile.edit')->with('status', 'app-password-deleted');
    }
}
