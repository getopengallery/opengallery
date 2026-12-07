<?php

use App\Enums\Role;
use App\Models\AppPassword;
use App\Models\Setting;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Testing\TestResponse;

/** WebDAV on, and a member with $role who has the app password "token-{id}" (the one dav() sends). */
function webdavUser(Role $role = Role::Uploader, array $attributes = []): User
{
    Setting::put(SiteSettings::WEBDAV, true);

    return tap(userWithRole($role, $attributes), fn (User $user) => AppPassword::factory()->token('token-'.$user->id)->for($user)->create());
}

/**
 * A WebDAV request to /dav/$path, signed in with $user's e-mail address and the app password from webdavUser() (or $password).
 *
 * @param  array<string, mixed>  $server  more server variables, such as HTTP_DESTINATION or CONTENT_LENGTH
 */
function dav(string $method, string $path, ?User $user = null, string $content = '', array $server = [], ?string $password = null): TestResponse
{
    $credentials = $user ? ['PHP_AUTH_USER' => $user->email, 'PHP_AUTH_PW' => $password ?? 'token-'.$user->id] : [];

    return test()->call($method, '/dav/'.$path, [], [], [], [...($method === 'PROPFIND' ? ['HTTP_DEPTH' => '1'] : []), ...$credentials, ...$server], $content);
}

/**
 * The names (decoded paths below /dav/) PROPFIND at $path lists, without $path itself.
 *
 * @return list<string>
 */
function davListing(User $user, string $path = ''): array
{
    preg_match_all('#<d:href>/dav/(.*?)</d:href>#', dav('PROPFIND', $path, $user)->streamedContent(), $matches);

    return array_values(array_filter(array_map(fn (string $href) => rawurldecode(rtrim($href, '/')), $matches[1]), fn (string $name) => $name !== rtrim($path, '/')));
}
