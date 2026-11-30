<?php

use App\Enums\Visibility;
use App\Models\Album;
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
        $public = tagged(Album::factory()->visibility(Visibility::Public)->create(), 'Open');
        $private = tagged(Album::factory()->visibility(Visibility::Private)->create(), 'Secret');
        $photo = Photo::factory()->create();
        $public->addPhotos($photo);
        $private->addPhotos($photo);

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
