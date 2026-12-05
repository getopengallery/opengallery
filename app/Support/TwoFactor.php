<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;

/**
 * Two-factor sign-in with an authenticator app, on Fortify's actions. A person
 * has it once they proved with a code that their app works
 * (User::hasEnabledTwoFactorAuthentication()). Turning it on or off goes
 * through here, so it is logged and the person hears about losing it.
 */
class TwoFactor
{
    /** Session key: the id of the account being set up in this browser. */
    private const SETTING_UP = 'two_factor.setting_up';

    /**
     * Gives $user a new secret and recovery codes. Sign-in does not change
     * before confirm(), and only this session sees the secret until then.
     */
    public static function setUp(User $user): void
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            app(EnableTwoFactorAuthentication::class)($user, force: true);
            session()->put(self::SETTING_UP, $user->id);
        }
    }

    public static function isSettingUp(User $user): bool
    {
        return ! $user->hasEnabledTwoFactorAuthentication()
            && $user->two_factor_secret !== null
            && session(self::SETTING_UP) === $user->id;
    }

    /**
     * Turns it on with a code from the app that was just set up. False when
     * nothing is being set up here.
     *
     * @throws ValidationException when the code is wrong
     */
    public static function confirm(User $user, string $code): bool
    {
        if (! self::isSettingUp($user)) {
            return false;
        }

        try {
            app(ConfirmTwoFactorAuthentication::class)($user, preg_replace('/\s+/', '', $code));
        } catch (ValidationException) {
            throw ValidationException::withMessages(['code' => __('That code is not right. Enter the one your app shows now.')])
                ->errorBag('twoFactorConfirm')
                ->redirectTo(route('profile.edit').'#two-factor');
        }

        session()->forget(self::SETTING_UP);
        ActivityLog::twoFactorChanged($user, on: true);

        return true;
    }

    /** Turns it off, or drops a set-up that was never confirmed. $by: whoever did it, when not $user. */
    public static function turnOff(User $user, ?User $by = null): void
    {
        $wasOn = $user->hasEnabledTwoFactorAuthentication();

        app(DisableTwoFactorAuthentication::class)($user);

        if ($wasOn) {
            ActivityLog::twoFactorChanged($user, on: false, by: $by);
            SecurityNotices::twoFactorTurnedOff($user, $by);
        }
    }

    /** Replaces all recovery codes; the old ones stop working. */
    public static function newRecoveryCodes(User $user): void
    {
        app(GenerateNewRecoveryCodes::class)($user);
    }

    /** The key to type into the app when the QR code cannot be scanned. */
    public static function setUpKey(User $user): string
    {
        return Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    }
}
