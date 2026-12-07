---
order: 50
---

# Security measures

Protections that apply across the application. Who may see and change what is described in the [access model](access-model.md).

## Site address

Laravel builds absolute links from the request's `Host` header. `App\Http\Middleware\UseConfiguredSiteAddress` (first global middleware) keeps a forged header out of links, above all out of password reset e-mails.

A request is on one of the site's addresses when its host is `APP_URL`, the www or non-www twin of `APP_URL`, or listed in `GALLERY_TRUSTED_HOSTS` (`config('gallery.trusted_hosts')`). Any other request gets its links from `APP_URL` through `URL::forceRootUrl()` and `URL::forceScheme()`. Nothing is pinned in the `local` environment, before the installation is finished, or while `APP_URL` is a loopback address.

## Security headers

`App\Http\Middleware\AddSecurityHeaders` (global) adds these to every response unless the controller already set them:

| Header | Value |
| --- | --- |
| `Content-Security-Policy` | `base-uri 'self'; object-src 'none'; frame-ancestors 'self'` |
| `X-Frame-Options` | `SAMEORIGIN` |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), payment=()` |
| `Strict-Transport-Security` | `max-age` from `config('gallery.hsts_max_age')`, on HTTPS only; `0` turns it off |

The content security policy does not limit scripts or styles: Alpine and Filament use inline code and `eval`, and themes and plugins may load their own files. Controllers that serve uploaded files keep their stricter policy.

## Sessions and passwords

`AuthenticateSession` runs in the `web` group and the admin panel, so a session or "remember me" cookie from before a password change stops working. `PasswordController` also replaces the remember token and calls `logoutOtherDevices()`, which keeps the current device signed in.

### Where people are signed in

Profile (`SessionController`, routes `profile.sessions.destroy` and `profile.sessions.destroy-others`) and the admin's user page (`App\Filament\Resources\Users\RelationManagers\SessionsRelationManager`) list and end sessions through `App\Support\UserSessions`. Deleting the `sessions` row signs that browser out on its next request. Everything is hidden unless `UserSessions::available()` (the `database` driver).

- `signOut()` ends one session. It does not touch the remember token, so a remembered browser can sign itself back in.
- `signOutAll()` ends every session except an optional current one and replaces `remember_token`; the profile action then calls `logoutOtherDevices()` (without events) so this browser gets a fresh cookie. The route has `throttle:password-check` and asks for the current password.
- The admin's relation manager is only visible to people who pass `UserResource::canEdit()` (`ManageUsers` plus the role hierarchy; super admins always).
- Both write `ActivityType::SessionsSignedOut` through `ActivityLog::sessionsSignedOut()`. When someone else signs a person out, `SecurityNotices::sessionsSignedOut()` sends `App\Notifications\SessionsSignedOut` in the gallery and by e-mail.

The `files` route group uses `App\Http\Middleware\IgnoreOutdatedFileSession` instead: an outdated session counts as a guest there rather than being redirected, because an image cannot follow a redirect and public photos should still load.

Changing the e-mail address on the profile needs the current password (`ProfileUpdateRequest`).

## Two-factor sign-in

Optional per account, with an authenticator app (TOTP). It builds on `laravel/fortify` (^1.44), of which only the two-factor actions, the `TwoFactorAuthenticatable` trait, the code provider and the encrypter are used. `AppServiceProvider::register()` calls `Fortify::ignoreRoutes()`; the routes are core's own, and `config/fortify.php` only enables the feature with `confirm`. `User::hasEnabledTwoFactorAuthentication()` overrides the trait's method: it requires both `two_factor_secret` and `two_factor_confirmed_at`, so it does not depend on Fortify's configuration and an unconfirmed set-up never changes sign-in.

### Signing in

`App\Support\SignIn` is the only code that logs a person in (a "remember me" cookie is restored by Laravel's guard without it). `LoginRequest` (which only validates the credentials), `RegisteredUserController`, `InvitationController` and the identity-providers plugin all call `SignIn::user($request, $user, $remember)`. Without two-factor it logs in, regenerates the session and returns null. With it, it logs out whoever was signed in, regenerates the session and returns a redirect to `/two-factor` (`two-factor.challenge`, `TwoFactorChallengeController`). Until the code is right the session only holds the user id, the remember choice, an expiry (`SignIn::MINUTES`, 10) and an HMAC of the password hash: no signed-in user and no remember cookie. `SignIn::pending()` answers null after the expiry, a password change or two-factor being turned off.

`TwoFactor::accepts()` takes six digits as an app code (Fortify's provider remembers the time step in the cache, so a code works once) and anything else as a recovery code. A recovery code is removed with an update that only matches the list just read, so two requests cannot both use it.

Existing sessions and remember cookies are not ended when someone turns two-factor on.

### Setting up and turning off

The profile section (`profile/partials/two-factor.blade.php`, `TwoFactorController`) goes through `App\Support\TwoFactor`. `setUp()` stores a new secret and recovery codes and notes the account in the session; only that session is shown the secret and can `confirm()` it (`isSettingUp()`). Starting a set-up, new recovery codes and turning it off need the password; dropping an unconfirmed set-up does not. `TwoFactor::turnOff()` also serves the `turnOffTwoFactor` header action on `EditUser` (people who pass `UserPolicy::update()`, never for themselves). It logs the change and notifies the account.

The secret and recovery codes are encrypted with `APP_KEY` and hidden on the model.

## App passwords

Apps that cannot show a login page (WebDAV, later the API) sign in with an app password instead of the account password, which they never accept. People make and revoke them on the profile (`profile/partials/app-passwords.blade.php`, `AppPasswordController`, routes `profile.app-passwords.store` with `throttle:password-check` and `profile.app-passwords.destroy`); creating one needs the current password.

`App\Support\AppPasswords` creates a token (24 random characters in groups of four), returns it once and stores only its SHA-256 in `app_passwords.token_hash`. A fast hash is enough because the token is long and random and apps send it with every request. `hash()` ignores dashes, spaces and case, so a typed token still matches. `AppPasswords::user($email, $token)` returns the user only when the token exists and belongs to that e-mail address, and touches `last_used_at` at most every 5 minutes.

An app password never goes through `SignIn`, so it skips two-factor sign-in. Changing the password, `logoutOtherDevices()` and `signOutAll()` do not touch it; it is only removed by revoking it or deleting the account. A new API or plugin that accepts app passwords must call `AppPasswords::user()` and never `Auth::login()`.

## Hiding which accounts exist

- `PasswordResetLinkController` always gives the same answer and sends the e-mail after the response with `defer()`, so the sending time reveals nothing either.
- `NewPasswordController` and `InvitationController` answer an unknown address like a wrong link.
- `RegisteredUserController` gives the same answer for new and taken addresses while `Mailing::delivers()` is true: a new account confirms by e-mail and logs in afterwards, and the owner of a taken address gets `App\Notifications\SignUpAttempted` (at most once per hour). Without working e-mail nobody could confirm, so a taken address is reported as a validation error.

The e-mail field on the profile and the admin's user form still report a taken address, because only logged-in people reach them.

## Rate limits

Named limiters are defined in `AppServiceProvider::configureRateLimiting()`. Use named limiters for new forms: plain `throttle:6,1` limits with the same signature share one counter per visitor across routes.

| Limiter | Routes | Limit |
| --- | --- | --- |
| `login` | `POST /login` | 30 per minute and IP, on top of 5 failures per address and IP (`LoginRequest`) |
| `two-factor` | `POST /two-factor` | 20 per minute per IP, and 5 per minute, 30 per hour and 100 per day per waiting account (per IP without one). Exceeding any drops the waiting sign-in through `SignIn::tooManyCodes()` |
| `password-email` | `POST /forgot-password` | 5 per minute and 30 per hour per IP |
| `password-reset` | `POST /reset-password` | 10 per minute per IP |
| `register` | `POST /register` | 5 per minute and 20 per hour per IP |
| `guest-link` | `GET /albums/{album}/guest/{token}` | 20 per minute per IP |
| `guest-code-send` | `POST /albums/{album}/guest/{token}/resend` | 3 per minute per IP and 10 per hour per link |
| `guest-code-verify` | `POST /albums/{album}/guest/{token}` | 10 per minute per IP and 30 per hour per link |
| (none, `RateLimiter` key `webdav:{ip}`) | `/dav` | 10 wrong app passwords per minute per IP, then 429 (`WebDavController`) |
| `password-check` | confirm password, change password, update and delete profile, sign out all other devices, start a two-factor set-up, new recovery codes, turn two-factor off | 6 per minute per account, only for requests that send a password |

Confirming a two-factor set-up (`profile.two-factor.confirm`) has its own `throttle:10,1,two-factor-setup`.

Because the per-account counters of `two-factor` are keyed by user id, someone who knows a password can use them up and keep the owner from the code step for up to a day. Changing the password ends their waiting sign-in but does not clear the counters.

Guest links (albums shared by e-mail, see [Album guests](access-model.md#album-guests)) store only the SHA-256 of their token, and their 6-digit codes hashed, valid for 10 minutes and 5 tries. The per-link hourly limits (keyed by a hash of the token) keep one address from being flooded with codes or guessed at. The session key `album_guests.{albumId}` is checked against the guest's fingerprint on every request.

## Spam trap

Sign-up (`POST /register`) and "Forgot password?" (`POST /forgot-password`) also run `Spatie\Honeypot\ProtectAgainstSpam` (`spatie/laravel-honeypot`), after their rate limit. Their views print `<x-honeypot />`: hidden fields holding a trap with a randomised name (`my_name_…`) that must stay empty, and an encrypted time (`valid_from`). A request that carries either field is caught when:

- the trap is filled in or missing,
- the time is missing or cannot be decrypted, or
- the form was sent within 1 second of being rendered.

`App\Support\SpamFormResponder` (set in `config/honeypot.php`, everything else is the package's defaults) then returns the visitor to the form with an error on the e-mail field and keeps only the name and e-mail address, because a person can be caught too.

A request with neither field passes, so a theme that replaces one of the views keeps working, but that form then has no trap. A bot that strips the fields passes as well and is only held back by the rate limits. `HONEYPOT_ENABLED=false` in `.env` turns the trap off.

Tests read the fields from the rendered form with `frontendSpamTrapFields($path)`.

## Location data

`App\Support\PhotoLocation` removes GPS positions from photo files while they are sent. The stored file never changes. It overwrites the GPS block of EXIF (JPEG, PNG, WebP, HEIC, AVIF) and GPS values in XMP with as many bytes as were there, and updates PNG checksums.

`PhotoLocation::isHiddenFrom()` decides per photo: on while `SiteSettings::removesPhotoLocation()` is true, for everyone who may not update the photo. Conversions are only processed with the Imagick driver, because GD writes no metadata. `PhotoFileResponse` then streams through PHP instead of `GALLERY_SENDFILE`, and album zips go through `App\Support\PhotoZipStream`.

## Updates

One-click updates run new code on the server, so a release is only installed with a valid Ed25519 signature made by the key of its channel. Only super administrators can start one, with their password. See [One-click updates](../internals/updates.md).

The [database download](../internals/updates.md#database-download) on the same page holds password hashes and personal data. It needs a super administrator and their password, the download address works once and only in that session, the file is removed after sending (or after an hour) and each download is a security event in the activity log.

## Protecting the project folder

The `.htaccess` in the project root refuses every request on Apache-compatible servers, in case the document root points there by mistake. `public/.htaccess` turns the rewrite engine on with its own rules, which replace the parent's, so the site itself is not affected. nginx ignores these files and must use `public` as its root.
