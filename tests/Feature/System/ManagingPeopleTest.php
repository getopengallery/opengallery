<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role as RoleModel;
use App\Models\User;
use App\Support\HeldRoles;
use App\Support\RequestMemo;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission as PermissionModel;

beforeEach(function () {
    $this->manager = userManager();
    $this->person = User::factory()->create();

    // What canManage() answered before it was read in bulk: one query per person, always from the database.
    $this->inOneQuery = fn (User $viewer, User $person): bool => $person->roles()
        ->whereNotIn('roles.id', RoleModel::query()->assignableBy($viewer)->select('roles.id'))
        ->doesntExist();

    // The rule itself, worked out from the tables alone.
    $this->fromTheTables = function (User $viewer, User $person): bool {
        $rolesOf = fn (User $user) => DB::table('model_has_roles')->where('model_type', $user->getMorphClass())->where('model_id', $user->getKey())->pluck('role_id');
        $grantedBy = fn ($roles) => DB::table('role_has_permissions')->whereIn('role_id', $roles)->pluck('permission_id');
        $superAdmin = DB::table('roles')->where('name', Role::SuperAdmin->value)->value('id');
        $held = $grantedBy($rolesOf($viewer))
            ->merge(DB::table('model_has_permissions')->where('model_type', $viewer->getMorphClass())->where('model_id', $viewer->getKey())->pluck('permission_id'));

        return $rolesOf($viewer)->contains($superAdmin) || $rolesOf($person)->every(
            fn ($role) => $role !== $superAdmin && $grantedBy([$role])->diff($held)->isEmpty(),
        );
    };
});

it('answers like a direct query for every combination of roles, however the person was loaded', function () {
    RoleModel::findOrCreate('empty');
    RoleModel::findOrCreate('editor')->syncPermissions([Permission::CreateAlbums->value, Permission::UploadPhotos->value]);
    RoleModel::findOrCreate('everything')->syncPermissions(PermissionModel::all());
    $combinations = [
        [], ['empty'], ['user'], ['uploader'], ['moderator'], ['admin'], ['super-admin'], ['user manager'], ['editor'], ['everything'],
        ['user', 'user manager'], ['user', 'editor', 'empty'], ['user manager', 'uploader'], ['admin', 'editor'], ['user', 'super-admin'], ['admin', 'moderator', 'uploader', 'user'],
    ];
    $people = collect($combinations)->map(fn (array $roles) => tap(User::factory()->create())->assignRole($roles));
    $people->push($this->manager, tap(User::factory()->create())->givePermissionTo(Permission::ManageUsers->value, Permission::CreateAlbums->value, Permission::UploadPhotos->value));
    $loaded = [
        'fresh' => fn (User $person) => User::find($person->id),
        'announced by a list' => fn (User $person) => User::query()->withManageChecks()->get()->find($person->id),
        'only with its id' => fn (User $person) => User::query()->select('id')->find($person->id),
        'without its id' => fn (User $person) => User::query()->select('name')->whereKey($person->id)->first(),
        'with roles loaded, then outdated' => fn (User $person) => User::find($person->id)->setRelation('roles', RoleModel::all()),
        'with no roles loaded, then outdated' => fn (User $person) => User::find($person->id)->setRelation('roles', RoleModel::query()->whereKey([])->get()),
        'not saved' => fn () => User::factory()->make(),
    ];
    $checked = 0;

    foreach ($people as $viewer) {
        app()->forgetInstance(RequestMemo::class);
        $viewer = User::find($viewer->id);

        foreach ($people as $person) {
            foreach ($loaded as $how => $load) {
                $instance = $load($person);
                $answer = $viewer->canManage($instance);
                $roles = "{$viewer->getRoleNames()} about {$person->getRoleNames()} ({$how})";

                expect($answer)->toBe(($this->inOneQuery)($viewer, $instance), $roles)
                    ->and($answer)->toBe(($this->fromTheTables)($viewer, $instance), $roles);
                $checked++;
            }
        }
    }

    expect($checked)->toBe(18 * 18 * 7);
});

it('reads the roles of everyone in a list with the first check, and nothing for a list that checks nobody', function () {
    User::factory()->count(5)->create()->each->assignRole(Role::User->value);
    $this->manager->getAllPermissions();
    app()->forgetInstance(RequestMemo::class);

    expect(countQueries(fn () => User::query()->withManageChecks()->get()))->toBe(1);

    $people = User::query()->withManageChecks()->get();

    // The roles of everyone listed, and the roles the manager could give.
    expect(countQueries(fn () => $people->each(fn (User $person) => $this->manager->canManage($person))))->toBe(2)
        // Other ways to read people stay as they are.
        ->and(User::query()->withManageChecks()->pluck('name', 'id'))->toHaveCount($people->count())
        ->and(User::query()->withManageChecks()->paginate(3)->total())->toBe($people->count());
});

it('sees a changed role in the same request', function (Closure $change, bool $before) {
    $custom = RoleModel::findOrCreate('custom');
    $this->person->assignRole($before ? Role::User->value : Role::Admin->value, 'custom');
    // Known to this request, and loaded with roles that the change makes outdated.
    $listed = User::query()->with('roles')->withManageChecks()->get()->find($this->person->id);
    expect($this->manager->can('update', $listed))->toBe($before)
        ->and($this->manager->can('delete', $listed))->toBe($before);

    $change($this->person, $custom, $this->manager);

    expect($this->manager->can('update', $listed))->toBe(! $before)
        ->and($this->manager->can('delete', $listed))->toBe(! $before)
        ->and($this->manager->canManage($listed))->toBe(($this->fromTheTables)($this->manager, $listed));
})->with([
    'a role is given' => [fn (User $person) => $person->assignRole(Role::Admin->value), true],
    'a role is taken away' => [fn (User $person) => $person->removeRole(Role::Admin->value), false],
    'roles are replaced' => [fn (User $person) => $person->syncRoles(Role::User->value), false],
    'roles are saved in the user form' => [fn (User $person) => $person->roles()->sync([RoleModel::findByName(Role::SuperAdmin->value)->id]), true],
    'the role is given on the role page' => [fn (User $person) => RoleModel::findByName(Role::Admin->value)->users()->attach($person), true],
    'the role is taken away on the role page' => [fn (User $person) => RoleModel::findByName(Role::Admin->value)->users()->detach($person), false],
    'the role gains a permission' => [fn (User $person, RoleModel $role) => $role->givePermissionTo(Permission::ManageSettings->value), true],
    'the role gains a permission from the permission' => [fn (User $person, RoleModel $role) => PermissionModel::findByName(Permission::ManageSettings->value)->assignRole($role), true],
    'the role gains a permission in the role form' => [fn (User $person, RoleModel $role) => $role->permissions()->syncWithoutDetaching([permissionId(Permission::ManageSettings)]), true],
    'the role loses its permissions' => [fn (User $person) => RoleModel::findByName(Role::Admin->value)->permissions()->detach(), false],
    'the role is deleted' => [fn (User $person) => RoleModel::findByName(Role::Admin->value)->delete(), false],
    'the role asks for more than the manager holds' => [fn () => RoleModel::findByName(Role::User->value)->givePermissionTo(Permission::UploadPhotos->value), true],
    'the manager gains permissions' => [fn (User $person, RoleModel $role, User $manager) => $manager->givePermissionTo(RoleModel::findByName(Role::Admin->value)->permissions), false],
    'the manager becomes a super admin' => [fn (User $person, RoleModel $role, User $manager) => $manager->assignRole(Role::SuperAdmin->value), false],
]);

it('sees a permission that is deleted, or a role that is renamed, in the same request', function () {
    $permission = PermissionModel::create(['name' => 'extra']);
    $role = RoleModel::findOrCreate('custom')->givePermissionTo($permission);
    $this->person->assignRole($role);
    expect($this->manager->canManage($this->person))->toBeFalse();

    $permission->delete();
    expect($this->manager->canManage($this->person))->toBeTrue();

    RoleModel::findByName(Role::SuperAdmin->value)->update(['name' => 'formerly-super']);
    $role->update(['name' => Role::SuperAdmin->value]);
    expect($this->manager->canManage($this->person))->toBeFalse();
});

it('lets a super admin manage holders of a role made in the same request', function () {
    $superAdmin = userWithRole(Role::SuperAdmin);
    expect($superAdmin->canManage($this->person->assignRole(Role::Admin->value)))->toBeTrue();

    $this->person->assignRole(RoleModel::create(['name' => 'new']));

    expect($superAdmin->canManage($this->person))->toBeTrue();
});

it('forgets what a rolled-back change made of it', function () {
    expect($this->manager->canManage($this->person))->toBeTrue();

    DB::beginTransaction();
    $this->person->assignRole(Role::Admin->value);
    expect($this->manager->canManage($this->person))->toBeFalse();
    DB::rollBack();

    expect($this->manager->canManage($this->person))->toBeTrue();
});

it('works out every request and Livewire update anew, also after a change that fires no events', function () {
    $this->actingAs(userWithRole(Role::Admin));
    $edit = UserResource::getUrl('edit', ['record' => $this->person]);
    $giveSuperAdmin = fn () => DB::table('model_has_roles')->insert([
        'role_id' => RoleModel::findByName(Role::SuperAdmin->value)->id,
        'model_type' => $this->person->getMorphClass(),
        'model_id' => $this->person->id,
    ]);
    $takeRoles = fn () => DB::table('model_has_roles')->where('model_id', $this->person->id)->delete();
    // The rows link to people who may be edited; read from the page's HTML, so only the requests themselves work it out.
    $list = Livewire::test(ListUsers::class)->assertSeeHtml($edit);
    $this->get($edit)->assertOk();

    $giveSuperAdmin();
    $list->call('$refresh')->assertDontSeeHtml($edit);
    $this->get($edit)->assertForbidden();

    $takeRoles();
    $list->call('$refresh')->assertSeeHtml($edit);
    $this->get($edit)->assertOk();
});

it('keeps nothing in the cache, and reads the roles again for another request', function () {
    $this->manager->canManage($this->person);
    DB::table('model_has_roles')->insert(['role_id' => RoleModel::findByName(Role::Admin->value)->id, 'model_type' => $this->person->getMorphClass(), 'model_id' => $this->person->id]);

    app()->forgetScopedInstances();

    expect($this->manager->canManage($this->person))->toBeFalse()
        ->and(HeldRoles::idsOf($this->person))->toBe([RoleModel::findByName(Role::Admin->value)->id]);
});
