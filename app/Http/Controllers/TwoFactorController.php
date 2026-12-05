<?php

namespace App\Http\Controllers;

use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Two-factor sign-in on the profile (App\Support\TwoFactor); the section
 * itself is profile.partials.two-factor. Everything that changes an existing
 * protection, or starts one, asks for the password.
 */
class TwoFactorController extends Controller
{
    /** Start setting it up: shows the QR code. */
    public function store(Request $request): RedirectResponse
    {
        $this->confirmPassword($request, 'twoFactorSetUp');

        TwoFactor::setUp($request->user());

        return $this->backToSection();
    }

    /** Turn it on with the first code from the app, and show the recovery codes. */
    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('twoFactorConfirm', ['code' => ['required', 'string', 'max:20']]);

        return TwoFactor::confirm($request->user(), $validated['code'])
            ? $this->backToSection()->with('showRecoveryCodes', true)
            : $this->backToSection();
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $this->confirmPassword($request, 'twoFactorCodes');
        abort_unless($request->user()->hasEnabledTwoFactorAuthentication(), 404);

        TwoFactor::newRecoveryCodes($request->user());

        return $this->backToSection()->with('showRecoveryCodes', true);
    }

    /** Turn it off; dropping a set-up that was never confirmed needs no password. */
    public function destroy(Request $request): RedirectResponse
    {
        $wasOn = $request->user()->hasEnabledTwoFactorAuthentication();

        if ($wasOn) {
            $this->confirmPassword($request, 'twoFactorOff');
        }

        TwoFactor::turnOff($request->user());

        return $wasOn ? $this->backToSection()->with('status', 'two-factor-off') : $this->backToSection();
    }

    private function confirmPassword(Request $request, string $errorBag): void
    {
        $request->validateWithBag($errorBag, ['current_password' => ['required', 'current_password']]);
    }

    private function backToSection(): RedirectResponse
    {
        return redirect()->to(route('profile.edit').'#two-factor');
    }
}
