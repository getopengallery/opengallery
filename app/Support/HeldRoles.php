<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use ArrayObject;

/**
 * Which roles people hold, for User::canManage(). Read from the database,
 * never from a loaded roles relation (which may be outdated), and kept for the
 * rest of the request only (RequestMemo, never cached across requests).
 * Lists announce the people they show (User::scopeWithManageChecks()): the
 * first check then reads the roles of all of them in one query, and a list
 * that checks nobody reads none.
 */
class HeldRoles
{
    /** RequestMemo key prefix of the role ids; forgotten whenever roles change (AppServiceProvider). */
    public const MEMO = 'held-roles.';

    /** RequestMemo key of the announced people. They are no access data, so a role change leaves them. */
    private const LISTED_MEMO = 'people-listed';

    /** @param  iterable<mixed>  $results  of a user query; anything but users (such as plucked values) is ignored */
    public static function announce(iterable $results): void
    {
        $listed = self::listed();

        foreach ($results as $user) {
            if ($user instanceof User && $user->getKey() !== null) {
                $listed[$user->getKey()] = true;
            }
        }
    }

    /** @return list<int> role ids; none for someone without an id (not saved, or loaded without it) */
    public static function idsOf(User $user): array
    {
        $id = $user->getKey();

        if ($id === null) {
            return [];
        }

        $held = self::held();

        if (! isset($held[$id])) {
            $people = array_diff([...array_keys(self::listed()->getArrayCopy()), $id], array_keys($held->getArrayCopy()));

            foreach (self::read(array_unique($people)) as $personId => $roleIds) {
                $held[$personId] = $roleIds;
            }
        }

        return $held[$id];
    }

    /**
     * @param  array<int>  $people
     * @return array<int, list<int>> role ids per person
     */
    private static function read(array $people): array
    {
        $tables = config('permission.table_names');

        return Role::query()->toBase()
            ->join($tables['model_has_roles'], $tables['model_has_roles'].'.role_id', '=', $tables['roles'].'.id')
            ->where('model_type', (new User)->getMorphClass())
            ->whereIntegerInRaw('model_id', $people)
            ->get(['model_id', 'role_id'])
            ->groupBy('model_id')
            ->map(fn ($rows) => $rows->pluck('role_id')->all())
            ->union(array_fill_keys($people, []))
            ->all();
    }

    /** @return ArrayObject<int, list<int>> role ids per person read so far */
    private static function held(): ArrayObject
    {
        return RequestMemo::instance()->remember(self::MEMO, fn () => new ArrayObject);
    }

    /** @return ArrayObject<int, true> ids of the people lists show */
    private static function listed(): ArrayObject
    {
        return RequestMemo::instance()->remember(self::LISTED_MEMO, fn () => new ArrayObject);
    }
}
