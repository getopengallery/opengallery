<?php

use App\Enums\AlbumKind;
use App\Enums\CollaboratorRole;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Group;
use App\Models\Photo;
use App\Models\Pivots\PhotoTag;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\SiteSettings;
use App\Support\Tagging;
use Illuminate\Support\Facades\DB;

describe('tag names', function () {
    it('treats case and extra spaces as the same tag and keeps other spellings apart', function () {
        $album = Album::factory()->create();

        Tagging::sync($album, ['Pet 1', 'pet  1', 'PET 1', 'pet1'], User::factory()->create());

        expect(Tagging::namesOf($album))->toBe(['Pet 1', 'pet1'])
            ->and(Tag::count())->toBe(2);
    });

    it('reuses an existing tag in its existing spelling', function () {
        $existing = Tag::factory()->create(['name' => 'Summer Camp']);
        $album = Album::factory()->create();

        Tagging::sync($album, ['summer  camp'], User::factory()->create());

        expect($album->tags()->sole()->id)->toBe($existing->id)
            ->and(Tagging::namesOf($album))->toBe(['Summer Camp']);
    });

    it('rejects names without a letter or number and names that are too long', function (string $name) {
        expect(Tagging::problemWith([$name], null))->not->toBeNull();
    })->with(['only symbols' => '!!!', 'too long' => fn () => str_repeat('a', Tag::MAX_LENGTH + 1)]);

    it('removes a tag nothing uses any more but keeps one on an album in the trash', function () {
        $user = User::factory()->create();
        $album = tagged(Album::factory()->create(), 'typo');
        $trashed = tagged(Album::factory()->create(), 'kept');
        $other = tagged(Album::factory()->create(), 'kept');
        $trashed->delete();

        Tagging::sync($album, [], $user);
        Tagging::sync($other, [], $user);

        expect(Tag::pluck('name')->all())->toBe(['kept']);
    });
});

describe('bulk tagging', function () {
    beforeEach(function () {
        $this->freezeTime();
        $this->user = User::factory()->create();
        Setting::put(SiteSettings::TAGS_PREDEFINED, ['Harbour', 'Summer Camp']);

        // Random own tags for each photo, some close to the limit.
        $this->randomPhotos = function (int $seed): array {
            mt_srand($seed);
            $names = array_map(fn (int $i) => "Tag {$i}", range(1, 32));
            $photos = [];

            foreach (range(1, 6) as $i) {
                shuffle($names);
                $photos[] = tagged(Photo::factory()->create(), ...array_slice($names, 0, [0, 2, 10, 28, 29, 30][mt_rand(0, 5)]));
            }

            $chosen = array_map(fn () => ['tag '.mt_rand(1, 32), 'HARBOUR', 'New '.mt_rand(1, 3), '2026', '!!!', 'new  1'][mt_rand(0, 5)], range(1, mt_rand(1, 6)));
            mt_srand();

            return [$photos, $chosen];
        };
    });

    it('adds the same tags as photo by photo', function (int $seed, bool $allowsCustom) {
        Setting::put(SiteSettings::TAGS_ALLOW_CUSTOM, $allowsCustom);
        [$photos, $names] = ($this->randomPhotos)($seed);

        $oneByOne = outcomeOf(fn () => addTagsOneByOne($photos, $names, $this->user));

        expect(outcomeOf(fn () => Tagging::addToAll($photos, $names, $this->user)))->toEqual($oneByOne);
    })->with(range(1, 8))->with(['any tag' => true, 'predefined tags only' => false]);

    it('removes the same tags as photo by photo', function (int $seed) {
        [$photos, $names] = ($this->randomPhotos)($seed);

        $oneByOne = outcomeOf(fn () => removeTagsOneByOne($photos, $names));

        expect(outcomeOf(fn () => Tagging::removeFromAll($photos, $names)))->toEqual($oneByOne);
    })->with(range(1, 8));

    it('keeps a tag that a photo outside the selection or an album still has', function () {
        [$first, $second, $other] = Photo::factory()->count(3)->create()->all();
        tagged($first, 'Shared', 'Gone', 'On album');
        tagged($second, 'Gone');
        tagged($other, 'Shared');
        tagged(Album::factory()->create(), 'On album');

        expect(Tagging::removeFromAll([$first, $second], ['shared', 'gone', 'on album']))->toBe(2)
            ->and(Tag::orderBy('name')->pluck('name')->all())->toBe(['On album', 'Shared'])
            ->and(Tagging::namesOf($other))->toBe(['Shared']);
    });

    it('copes with a tag another request deletes, and with one it adds to a photo, meanwhile', function () {
        [$first, $second, $third] = Photo::factory()->count(3)->create()->all();
        PhotoTag::created(function (PhotoTag $link) use ($first, $third) {
            if ((int) $link->photo_id === $first->id) {
                DB::table('tags')->delete();
            } elseif (! $third->tags()->exists()) {
                DB::table('photo_tag')->insert(['photo_id' => $third->id, 'tag_id' => $link->tag_id]);
            }
        });

        Tagging::addToAll([$first, $second, $third], ['Lake'], $this->user);

        expect(Tagging::namesOf($second))->toBe(['Lake'])
            ->and(Tagging::namesOf($third))->toBe(['Lake'])
            ->and(Tag::count())->toBe(1);
    });

    it('leaves nothing half done when removing from one photo fails', function () {
        [$first, $second] = Photo::factory()->count(2)->create()->all();
        tagged($first, 'Lake');
        tagged($second, 'Lake', 'Sea');
        PhotoTag::deleting(fn (PhotoTag $link) => (int) $link->photo_id === $second->id ? throw new RuntimeException('Kept') : null);

        expect(fn () => Tagging::removeFromAll([$first, $second], ['Lake', 'Sea']))->toThrow('Kept')
            ->and(Tagging::namesOf($first))->toBe([])
            ->and(Tagging::namesOf($second))->toBe(['Lake', 'Sea']);
    });

    it('costs one query for each link in a bulk action', function () {
        // Filament runs bulk actions in an activity-log batch.
        ActivityLog::startBatch();
        tagged(Album::factory()->create(), 'Lake', 'Sea');

        $perPhoto = queriesPerItem(function (int $count): Closure {
            $photos = Photo::factory()->count($count)->create();

            return fn () => Tagging::addToAll($photos, ['Lake', 'Sea'], $this->user);
        });

        $perPhotoRemoved = queriesPerItem(function (int $count): Closure {
            $photos = Photo::factory()->count($count)->create()->each(fn (Photo $photo) => tagged($photo, 'Lake', 'Sea'));

            return fn () => Tagging::removeFromAll($photos, ['Lake', 'Sea']);
        });

        ActivityLog::finishBatch();

        expect($perPhoto)->toEqual(2)->and($perPhotoRemoved)->toEqual(2);
    });
});

describe('what a viewer sees', function () {
    it('shows a photo only the tags of albums the viewer may open', function () {
        $viewer = User::factory()->create();
        $public = tagged(Album::factory()->collection()->visibility(Visibility::Public)->create(), 'Open');
        $private = tagged(Album::factory()->visibility(Visibility::Private)->create(), 'Secret');
        $photo = Photo::factory()->inAlbum($private)->create();
        $public->addPhotos($photo);

        expect(Tagging::inheritedNames($photo, $viewer))->toBe(['Open']);
    });

    it('lists passed-on tags for albums and photos, only from albums the viewer may open', function () {
        $viewer = User::factory()->create();
        [, $bottom, $photo] = albumTree(true);
        [, $hiddenBottom] = albumTree(false);
        $private = tagged(Album::factory()->visibility(Visibility::Private)->create(['tags_apply_to_sub_albums' => true]), 'Secret');
        $inside = Album::factory()->visibility(Visibility::Public)->create(['parent_id' => $private->id]);

        expect(Tagging::namesFromParents($bottom, $viewer))->toBe(['Family'])
            ->and(Tagging::inheritedNames($photo, $viewer))->toBe(['Family'])
            ->and(Tagging::namesFromParents($hiddenBottom, $viewer))->toBe([])
            ->and(Tagging::namesFromParents($inside, $viewer))->toBe([]);
    });

    it('finds the tags of every album above, whatever happened to the tree', function (Closure $change) {
        $admin = userWithRole(Role::Admin);
        $chain = albumChain(8, ['tags_apply_to_sub_albums' => true]);
        $other = albumChain(3, ['tags_apply_to_sub_albums' => true]);
        $chain[5]->update(['tags_apply_to_sub_albums' => false]);
        Album::all()->each(fn (Album $album) => tagged($album, sprintf('tag %04d', $album->id)));
        $photo = Photo::factory()->inAlbum($chain[7])->create();
        $other[1]->update(['kind' => AlbumKind::Collection]);
        $photo->collections()->attach($other[1]);
        $change($chain, $other);

        $tagsOf = fn (array $own, array $above): array => Album::query()->get()
            ->filter(fn (Album $album) => in_array($album->id, $own, true) || (in_array($album->id, $above, true) && $album->tags_apply_to_sub_albums))
            ->map(fn (Album $album) => sprintf('tag %04d', $album->id))->sort()->values()->all();

        foreach (Album::withTrashed()->get() as $album) {
            expect(Tagging::namesFromParents($album, $admin))->toBe($tagsOf([], climbedIdsAbove($album->id)));
        }

        // An album read before the tree changed must not bring its old place along.
        expect(Tagging::namesFromParents($chain[7], $admin))->toBe($tagsOf([], climbedIdsAbove($chain[7]->id)))
            ->and(Tagging::inheritedNames($photo, $admin))
            ->toBe($tagsOf([$chain[7]->id, $other[1]->id], [...climbedIdsAbove($chain[7]->id), ...climbedIdsAbove($other[1]->id)]));
    })->with([
        'nothing special' => function () {},
        'an album in the trash with the albums inside it' => fn (array $chain) => $chain[3]->fresh()->delete(),
        'only albums in the middle in the trash' => fn (array $chain) => DB::table('albums')->whereIn('id', [$chain[3]->id, $chain[6]->id])->update(['deleted_at' => now()]),
        'a moved album' => fn (array $chain, array $other) => $chain[3]->fresh()->update(['parent_id' => $other[2]->id]),
        'a move without a new tree path' => fn (array $chain, array $other) => DB::table('albums')->where('id', $chain[3]->id)->update(['parent_id' => $other[2]->id]),
        'albums without a tree path' => fn () => DB::table('albums')->update(['tree_path' => null]),
        'some albums without a tree path' => fn (array $chain) => DB::table('albums')->whereIn('id', [$chain[4]->id, $chain[7]->id])->update(['tree_path' => null]),
        'tree paths that make no sense' => fn () => DB::table('albums')->update(['tree_path' => 'x/0/9999999999999999999999/']),
        'the tree path of another album' => fn (array $chain, array $other) => DB::table('albums')->whereIn('id', array_column($chain, 'id'))->update(['tree_path' => $other[2]->fresh()->tree_path]),
        'a top-level album whose tree path names a parent' => fn (array $chain) => DB::table('albums')->where('id', $chain[5]->id)->update(['parent_id' => null]),
        'a permanently deleted album above' => fn (array $chain) => $chain[3]->fresh()->forceDelete(),
        'albums inside each other' => fn (array $chain) => DB::table('albums')->where('id', $chain[0]->id)->update(['parent_id' => $chain[2]->id]),
        'an album inside itself' => fn (array $chain) => DB::table('albums')->where('id', $chain[0]->id)->update(['parent_id' => $chain[0]->id]),
    ]);

    it('needs the same number of queries however many albums and however deep', function () {
        $admin = userWithRole(Role::Admin);
        $admin->can('anything');
        $count = function (int $levels, int $chains) use ($admin): array {
            $albums = collect(range(1, $chains))->map(fn () => albumChain($levels, ['tags_apply_to_sub_albums' => true])[$levels - 1]);
            $photo = Photo::factory()->inAlbum($albums[0])->create();
            $albums->skip(1)->each(fn (Album $album) => $album->update(['kind' => AlbumKind::Collection]));
            $photo->collections()->attach($albums->skip(1)->pluck('id')->all());
            Tagging::inheritedNames($photo, $admin);

            return [countQueries(fn () => Tagging::namesFromParents($albums[0], $admin)), countQueries(fn () => Tagging::inheritedNames($photo, $admin))];
        };

        expect($count(9, 4))->toBe([3, 3])->and($count(2, 1))->toBe([3, 3]);
    });

    it('hides and shows inherited tags in the same request as access to the album changes', function (Closure $before, Closure $change, array $then) {
        $viewer = User::factory()->create();
        $group = Group::factory()->create();
        $top = tagged(Album::factory()->visibility(Visibility::Restricted)->create(['tags_apply_to_sub_albums' => true]), 'Family');
        $bottom = Album::factory()->visibility(Visibility::Public)->create(['parent_id' => $top->id]);
        $photo = Photo::factory()->inAlbum($bottom)->create();
        $before($top, $viewer, $group);
        $names = fn (): array => [Tagging::namesFromParents($bottom, $viewer), Tagging::inheritedNames($photo, $viewer)];
        $now = $then === [] ? ['Family'] : [];

        expect($names())->toBe([$now, $now]);
        $change($top, $viewer, $group, $bottom);
        expect($names())->toBe([$then, $then]);
    })->with([
        'made visible' => [function () {}, fn (Album $top) => $top->update(['visibility' => Visibility::Public]), ['Family']],
        'hidden' => [fn (Album $top) => $top->update(['visibility' => Visibility::Public]), fn (Album $top) => $top->update(['visibility' => Visibility::Private]), []],
        'given a password' => [fn (Album $top) => $top->update(['visibility' => Visibility::Public]), fn (Album $top) => $top->update(['password' => 'secret']), []],
        'expired' => [fn (Album $top) => $top->update(['visibility' => Visibility::Public]), fn (Album $top) => $top->update(['access_expires_at' => now()->subMinute()]), []],
        'in the trash' => [fn (Album $top) => $top->update(['visibility' => Visibility::Public]), fn (Album $top) => DB::table('albums')->where('id', $top->id)->update(['deleted_at' => now()]), []],
        'shared' => [function () {}, fn (Album $top, User $viewer) => $top->sharedUsers()->attach($viewer), ['Family']],
        'no longer shared' => [fn (Album $top, User $viewer) => $top->sharedUsers()->attach($viewer), fn (Album $top, User $viewer) => $top->sharedUsers()->detach($viewer), []],
        'shared with a group they join' => [fn (Album $top, User $viewer, Group $group) => $top->sharedGroups()->attach($group), fn (Album $top, User $viewer, Group $group) => $group->users()->attach($viewer), ['Family']],
        'shared with a group they leave' => [function (Album $top, User $viewer, Group $group) {
            $top->sharedGroups()->attach($group);
            $group->users()->attach($viewer);
        }, fn (Album $top, User $viewer, Group $group) => $group->users()->detach($viewer), []],
        'a collaborator' => [function () {}, fn (Album $top, User $viewer) => addCollaborator($top, CollaboratorRole::Contributor, $viewer), ['Family']],
        'owned' => [function () {}, fn (Album $top, User $viewer) => $top->update(['owner_id' => $viewer->id]), ['Family']],
        'tags no longer passed on' => [fn (Album $top) => $top->update(['visibility' => Visibility::Public]), fn (Album $top) => $top->update(['tags_apply_to_sub_albums' => false]), []],
        'tag removed' => [fn (Album $top) => $top->update(['visibility' => Visibility::Public]), fn (Album $top) => $top->tags()->detach(), []],
        'album moved out' => [fn (Album $top) => $top->update(['visibility' => Visibility::Public]), fn (Album $top, User $viewer, Group $group, Album $bottom) => Album::find($bottom->id)->update(['parent_id' => null]), []],
    ]);
});

describe('suggestions', function () {
    it('offers predefined, own and reachable tags while global suggestions are off', function () {
        $user = User::factory()->create();
        Setting::put(SiteSettings::TAGS_PREDEFINED, ['Predefined']);
        tagged(Album::factory()->for($user, 'owner')->create(), 'Mine');
        tagged(Album::factory()->visibility(Visibility::Public)->create(), 'Public');
        $shared = tagged(Album::factory()->visibility(Visibility::Restricted)->create(), 'Shared');
        $shared->sharedUsers()->attach($user);
        tagged(Album::factory()->visibility(Visibility::Private)->create(), 'Private');
        tagged(Album::factory()->visibility(Visibility::Public)->create(['password' => 'secret']), 'Protected');

        expect(Tagging::suggestionsFor($user))->toBe(['Mine', 'Predefined', 'Public', 'Shared']);
    });

    it('offers every tag in use with global suggestions on', function () {
        $user = User::factory()->create();
        Setting::put(SiteSettings::TAGS_GLOBAL_SUGGESTIONS, true);
        tagged(Album::factory()->visibility(Visibility::Private)->create(), 'Private');
        Tag::factory()->create(['name' => 'Unused']);

        expect(Tagging::suggestionsFor($user))->toBe(['Private']);
    });

    it('offers only predefined tags while new tags are not allowed', function () {
        $user = User::factory()->create();
        Setting::put(SiteSettings::TAGS_ALLOW_CUSTOM, false);
        Setting::put(SiteSettings::TAGS_PREDEFINED, ['Predefined']);
        tagged(Album::factory()->for($user, 'owner')->create(), 'Mine');

        expect(Tagging::suggestionsFor($user))->toBe(['Predefined']);
    });
});

it('is on with private suggestions and free tags by default', function () {
    expect(SiteSettings::taggingEnabled())->toBeTrue()
        ->and(SiteSettings::allowsCustomTags())->toBeTrue()
        ->and(SiteSettings::globalTagSuggestions())->toBeFalse()
        ->and(SiteSettings::predefinedTags())->toBe([]);
});
