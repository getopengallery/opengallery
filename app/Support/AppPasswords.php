<?php

namespace App\Support;

use App\Models\AppPassword;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * App passwords: random tokens that let apps (WebDAV, later the API) sign in
 * instead of the account password, which those apps never accept. The token is
 * shown once; a fast hash is enough because it is long and random, and apps
 * send it with every request.
 */
class AppPasswords
{
    /** last_used_at is written at most this often, not on every request. */
    private const TOUCH_MINUTES = 5;

    /**
     * Creates a password for $user and returns it with its plain token.
     *
     * @return array{0: AppPassword, 1: string}
     */
    public static function create(User $user, string $name): array
    {
        $token = implode('-', str_split(Str::lower(Str::random(24)), 4));

        $password = $user->appPasswords()->create(['name' => $name, 'token_hash' => self::hash($token)]);

        return [$password, $token];
    }

    /** The user with this e-mail address, when $token is one of their app passwords. */
    public static function user(string $email, string $token): ?User
    {
        $password = AppPassword::query()->with('user')->where('token_hash', self::hash($token))->first();

        if (! $password || ! hash_equals(Str::lower($password->user->email), Str::lower(trim($email)))) {
            return null;
        }

        if (! $password->last_used_at || $password->last_used_at->lt(now()->subMinutes(self::TOUCH_MINUTES))) {
            $password->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $password->user;
    }

    /** Dashes and case do not matter when the token is typed. */
    public static function hash(string $token): string
    {
        return hash('sha256', Str::lower(str_replace(['-', ' '], '', $token)));
    }
}
