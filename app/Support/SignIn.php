<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The one way into an account. Passwords, invitations, sign-ups and identity
 * providers all end here, so people with two-factor sign-in are asked for a
 * code before anything signs them in: until then the session only holds who is
 * waiting, with no signed-in user and no "remember me" cookie. Plugins that
 * sign people in call SignIn::user(), never Auth::login().
 */
class SignIn
{
    /** Session key of a sign-in that waits for its code. */
    private const PENDING = 'sign_in.pending';

    /** How long the code can be entered. */
    public const MINUTES = 10;

    /**
     * Signs in $user, whose identity the caller has just proven. Returns null
     * when that is done, or the redirect to the code form when the second step
     * comes first; the page the person wanted stays "intended".
     *
     *     return SignIn::user($request, $user, remember: true)
     *         ?? redirect()->intended(route('dashboard'));
     */
    public static function user(Request $request, User $user, bool $remember = false): ?RedirectResponse
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            Auth::guard('web')->login($user, $remember);
            $request->session()->regenerate();

            return null;
        }

        // Someone else who was signed in here must not stay while this person is asked.
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        $request->session()->regenerate();
        $request->session()->put(self::PENDING, [
            'user' => $user->id,
            'password' => self::fingerprint($user),
            'remember' => $remember,
            'expires' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('two-factor.challenge');
    }

    /**
     * Who is waiting to enter a code in this session. Nobody once the time is
     * up, the password changed or two-factor sign-in was turned off.
     */
    public static function pending(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);

        if (! $pending || $pending['expires'] < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->find($pending['user']);

        return $user?->hasEnabledTwoFactorAuthentication() && hash_equals($pending['password'], self::fingerprint($user))
            ? $user
            : null;
    }

    /** Signs in the pending() person, whose code was right. */
    public static function complete(Request $request, User $user): void
    {
        $remember = $request->session()->pull(self::PENDING)['remember'] ?? false;

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
    }

    /** Back to the password form, when there is no code to enter any more. */
    public static function startAgain(Request $request, ?string $message = null): RedirectResponse
    {
        $request->session()->forget(self::PENDING);

        return redirect()
            ->route('login', ['local' => 1])
            ->withErrors(['email' => $message ?? __('Please log in again.')]);
    }

    /** Too many codes (the "two-factor" rate limiter): the waiting sign-in is dropped and the account told. */
    public static function tooManyCodes(Request $request): RedirectResponse
    {
        if ($user = self::pending($request)) {
            ActivityLog::lockedOut($user, $request);
            SecurityNotices::signInCodesBlocked($user);
        }

        return self::startAgain($request, __('Too many codes were tried. Wait a while, then log in again.'));
    }

    /** Whose codes the rate limiter counts, without looking anything up. */
    public static function pendingId(Request $request): ?int
    {
        return $request->session()->get(self::PENDING)['user'] ?? null;
    }

    private static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->password, (string) config('app.key'));
    }
}
