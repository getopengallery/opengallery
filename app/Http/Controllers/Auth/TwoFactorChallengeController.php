<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SignIn;
use App\Support\TwoFactor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The second step of a sign-in (App\Support\SignIn): a code from the app, or a recovery code. */
class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        return SignIn::pending($request) ? view('auth.two-factor-challenge') : SignIn::startAgain($request);
    }

    /** @throws ValidationException */
    public function store(Request $request): RedirectResponse
    {
        $user = SignIn::pending($request);

        if (! $user) {
            return SignIn::startAgain($request);
        }

        $validated = $request->validate(['code' => ['required', 'string', 'max:40']]);

        if (! TwoFactor::accepts($user, $validated['code'])) {
            // Never the code itself: the listener only needs to know which step failed.
            event(new Failed('web', $user, ['two_factor' => true]));

            throw ValidationException::withMessages([
                'code' => __('That code is not right. Enter the one your app shows now, or an unused recovery code.'),
            ]);
        }

        SignIn::complete($request, $user);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
