<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

/**
 * The code $user's authenticator app shows now. Each code is accepted once per
 * test, and travel() does not move the app's clock.
 */
function twoFactorCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret));
}

/** Six digits $user's app showed hours ago, so they are wrong now. */
function wrongTwoFactorCode(User $user): string
{
    $app = app(Google2FA::class);

    return $app->oathTotp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret), $app->getTimestamp() - 1000);
}

/** The password step for a two-factor $user, which ends at the code form. */
function startTwoFactorSignIn(User $user, bool $remember = false): TestResponse
{
    return test()->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => $remember])
        ->assertRedirect(route('two-factor.challenge'));
}

/** The name of the "remember me" cookie. */
function rememberCookie(): string
{
    return Auth::guard('web')->getRecallerName();
}
