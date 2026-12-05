<?php

use App\Enums\ActivityType;
use App\Models\ActivityEvent;
use App\Models\User;
use App\Notifications\SignInCodesBlocked;
use App\Support\TwoFactor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->user = User::factory()->withTwoFactor()->create();
    $this->before = (int) ActivityEvent::max('id');
});

describe('after the password', function () {
    it('signs nobody in while the code is pending, then opens the page that was wanted', function (bool $remember) {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));

        startTwoFactorSignIn($this->user, $remember)->assertCookieMissing(rememberCookie());

        $this->assertGuest();
        expect($this->user->fresh()->last_login_at)->toBeNull()
            ->and(newEntries()->where('type', ActivityType::Login))->toBeEmpty();

        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Enter your code');
        $this->travel(9)->minutes();
        $response = $this->post(route('two-factor.challenge'), ['code' => twoFactorCode($this->user)])
            ->assertRedirect(route('profile.edit'));

        $this->assertAuthenticatedAs($this->user);
        expect($this->user->fresh()->last_login_at)->not->toBeNull()
            ->and(newEntries()->where('type', ActivityType::Login))->toHaveCount(1);
        $remember ? $response->assertCookie(rememberCookie()) : $response->assertCookieMissing(rememberCookie());
    })->with(['without "remember me"' => [false], 'with "remember me"' => [true]]);

    it('signs in without a code step while the set-up was never confirmed', function () {
        $user = User::factory()->withTwoFactor()->create(['two_factor_confirmed_at' => null]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    });

    it('shows the code form in the active theme', function () {
        useScrapbookTheme();
        startTwoFactorSignIn($this->user);

        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('class="sb-auth-card"', false);
    });
});

describe('a waiting sign-in', function () {
    it('has to start again once it is no longer valid', function (Closure $invalidate) {
        startTwoFactorSignIn($this->user);
        $code = twoFactorCode($this->user);

        $invalidate($this->user);

        $this->post(route('two-factor.challenge'), ['code' => $code])
            ->assertRedirect(route('login', ['local' => 1]))
            ->assertSessionHasErrors(['email' => 'Please log in again.']);
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login', ['local' => 1]));
        $this->assertGuest();
    })->with([
        'after ten minutes' => [fn (User $user) => test()->travel(11)->minutes()],
        'after a password change' => [fn (User $user) => $user->update(['password' => 'a-new-long-password'])],
        'after two-factor sign-in was turned off' => [fn (User $user) => TwoFactor::turnOff($user->fresh())],
    ]);

    it('does not exist without the password step', function () {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login', ['local' => 1]));
        $this->post(route('two-factor.challenge'), ['code' => twoFactorCode($this->user)])->assertRedirect(route('login', ['local' => 1]));

        $this->assertGuest();
    });
});

describe('entering a code', function () {
    it('refuses an app code that was used before', function () {
        $code = twoFactorCode($this->user);
        startTwoFactorSignIn($this->user);
        $this->post(route('two-factor.challenge'), ['code' => $code]);
        $this->assertAuthenticatedAs($this->user);
        $this->post(route('logout'));

        startTwoFactorSignIn($this->user);
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
    });

    it('accepts each recovery code once and records its use', function () {
        [$first, $second] = $this->user->recoveryCodes();
        startTwoFactorSignIn($this->user);

        $this->post(route('two-factor.challenge'), ['code' => $first])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($this->user);
        $entry = newEntries()->where('type', ActivityType::RecoveryCodeUsed)->sole();
        expect($this->user->fresh()->recoveryCodes())->toHaveCount(7)->not->toContain($first)
            ->and($entry->user_id)->toBe($this->user->id)
            ->and($entry->subject_id)->toBe($this->user->id)
            ->and(json_encode(newEntries()))->not->toContain($first);

        $this->post(route('logout'));
        startTwoFactorSignIn($this->user);
        $this->post(route('two-factor.challenge'), ['code' => $first])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.challenge'), ['code' => $second]);
        $this->assertAuthenticatedAs($this->user);
        expect($this->user->fresh()->recoveryCodes())->toHaveCount(6);
    });

    it('refuses a wrong code and records it as a failed login, without the code', function (Closure $wrong) {
        $code = $wrong($this->user);
        $failed = [];
        Event::listen(function (Failed $event) use (&$failed) {
            $failed[] = [$event->user?->getAuthIdentifier(), $event->credentials];
        });
        startTwoFactorSignIn($this->user);

        $this->post(route('two-factor.challenge'), ['code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
        $entry = newEntries()->where('type', ActivityType::LoginFailed)->sole();
        expect($failed)->toBe([[$this->user->id, ['two_factor' => true]]])
            ->and($entry->subject_id)->toBe($this->user->id)
            ->and($entry->properties)->toMatchArray(['known' => true, 'wrong_code' => true])
            ->and(json_encode(newEntries()))->not->toContain($code)
            ->and($this->user->fresh()->recoveryCodes())->toHaveCount(8);
    })->with([
        'an old app code' => [fn (User $user) => wrongTwoFactorCode($user)],
        'an unknown recovery code' => [fn (User $user) => 'unknown-recovery-code'],
    ]);

    it('drops the sign-in after too many codes for one account, and tells the account once per quiet period', function () {
        mailWorks();
        $wrongCodes = function () {
            foreach (range(1, 5) as $attempt) {
                $this->post(route('two-factor.challenge'), ['code' => 'unknown-recovery-code'])->assertSessionHasErrors('code');
            }
        };
        // From another address and with the right code: the account's own count decides.
        $oneTooMany = fn () => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->post(route('two-factor.challenge'), ['code' => $this->user->recoveryCodes()[0]])
            ->assertRedirect(route('login', ['local' => 1]))
            ->assertSessionHasErrors(['email' => 'Too many codes were tried. Wait a while, then log in again.']);

        startTwoFactorSignIn($this->user);
        $wrongCodes();
        $oneTooMany();

        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login', ['local' => 1]));
        expect(newEntries()->where('type', ActivityType::LockedOut)->sole()->subject_id)->toBe($this->user->id);
        Notification::assertSentToTimes($this->user, SignInCodesBlocked::class, 1);

        startTwoFactorSignIn($this->user);
        $oneTooMany();
        Notification::assertSentToTimes($this->user, SignInCodesBlocked::class, 1);

        $this->travel(61)->minutes();
        startTwoFactorSignIn($this->user);
        $wrongCodes();
        $oneTooMany();
        Notification::assertSentToTimes($this->user, SignInCodesBlocked::class, 2);
    });
});
