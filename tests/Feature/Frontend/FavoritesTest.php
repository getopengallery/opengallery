<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\User;
use App\Support\Favorites;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(fn () => Storage::fake('gallery'));

describe('a guest', function () {
    it('can neither like a photo nor open the Favorites page', function () {
        $photo = favoritesPublicPhoto();

        $this->postJson(route('favorites.toggle', $photo))->assertUnauthorized();
        $this->get(route('favorites.index'))->assertRedirect(route('login'));
    });
});

describe('the heart', function () {
    it('likes a photo and unlikes it on the second call', function () {
        $user = User::factory()->create();
        $photo = favoritesPublicPhoto();

        $this->actingAs($user)->postJson(route('favorites.toggle', $photo))->assertOk()->assertExactJson(['favorite' => true]);
        expect($user->favoritePhotos()->pluck('photos.id')->all())->toBe([$photo->id]);

        $this->postJson(route('favorites.toggle', $photo))->assertOk()->assertExactJson(['favorite' => false]);
        expect($user->favoritePhotos()->count())->toBe(0);
    });

    it('is off for everyone while the setting is off', function () {
        Setting::put(SiteSettings::FAVORITES_ENABLED, false);
        $user = User::factory()->create();
        $photo = favoritesPublicPhoto();
        $user->favoritePhotos()->attach($photo);

        $this->actingAs($user)->postJson(route('favorites.toggle', $photo))->assertNotFound();
        $this->get(route('favorites.index'))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('favorites.index'));
        expect($user->favoritePhotos()->count())->toBe(1)
            ->and(Favorites::enabledFor($user))->toBeFalse();
    });

    it('refuses photos the person cannot see and stores nothing', function () {
        $user = User::factory()->create();
        $hidden = galleryPhoto(Album::factory()->visibility(Visibility::Private)->create());

        $this->actingAs($user)->postJson(route('favorites.toggle', $hidden))->assertNotFound();

        expect($user->favoritePhotos()->count())->toBe(0);
    });

    it('still lets people remove a heart from a photo they can no longer see', function () {
        $user = User::factory()->create();
        $album = Album::factory()->visibility(Visibility::Public)->create();
        $photo = galleryPhoto($album);
        $user->favoritePhotos()->attach($photo);
        $album->update(['visibility' => Visibility::Private]);

        $this->actingAs($user)->postJson(route('favorites.toggle', $photo))->assertOk()->assertExactJson(['favorite' => false]);

        expect($user->favoritePhotos()->count())->toBe(0);
    });

    it('gives no rights to the photo', function () {
        $user = User::factory()->create();
        $photo = favoritesPublicPhoto();
        $media = $photo->original();

        $this->actingAs($user)->postJson(route('favorites.toggle', $photo))->assertOk();

        $this->get(route('media.show', ['media' => $media, 'download' => 1]))->assertNotFound();
        expect($user->can('update', $photo))->toBeFalse()
            ->and($user->can('delete', $photo))->toBeFalse()
            ->and($photo->containingAlbums()->count())->toBe(1);
    });
});

describe('the Favorites page', function () {
    it('offers a way back to the albums when empty, and keeps "My albums" marked in the header', function () {
        $page = $this->actingAs(User::factory()->create())->get(route('favorites.index'))->assertOk()
            ->assertSee('Browse albums')
            ->getContent();

        expect($page)->toMatch('~<a href="'.preg_quote(route('home'), '~').'" class="og-btn-secondary">~')
            ->and($page)->toMatch('~<a href="'.preg_quote(route('dashboard'), '~').'"[^>]*underline[^>]*aria-current="page"~');
    });

    it('shows only the person\'s own favourites, newest liked first', function () {
        $user = User::factory()->create();
        [$first, $second, $theirs] = [favoritesPublicPhoto(), favoritesPublicPhoto(), favoritesPublicPhoto()];
        $user->favoritePhotos()->attach($first, ['created_at' => now()->subDay()]);
        $user->favoritePhotos()->attach($second, ['created_at' => now()]);
        User::factory()->create()->favoritePhotos()->attach($theirs);

        $this->actingAs($user)
            ->get(route('favorites.index'))
            ->assertOk()
            ->assertSeeInOrder([photoThumbUrl($second), photoThumbUrl($first)], false)
            ->assertDontSee(photoThumbUrl($theirs), false);
    });

    it('leaves out photos in the trash and brings them back on restore', function () {
        $user = User::factory()->create();
        $photo = favoritesPublicPhoto();
        $user->favoritePhotos()->attach($photo);

        $photo->delete();
        $this->actingAs($user)->get(route('favorites.index'))->assertOk()->assertDontSee(photoThumbUrl($photo), false);

        $photo->restore();
        $this->get(route('favorites.index'))->assertSee(photoThumbUrl($photo), false);
    });

    it('leaves out photos the person can no longer see', function () {
        $user = User::factory()->create();
        $album = Album::factory()->visibility(Visibility::Public)->create();
        $photo = galleryPhoto($album);
        $user->favoritePhotos()->attach($photo);

        $album->update(['visibility' => Visibility::Private]);

        $this->actingAs($user)->get(route('favorites.index'))->assertOk()->assertDontSee(photoThumbUrl($photo), false);
        expect($user->favoritePhotos()->count())->toBe(1);
    });

    it('drops a photo from everyone\'s favourites when it is deleted for good', function () {
        $photo = favoritesPublicPhoto();
        $user = User::factory()->create();
        $user->favoritePhotos()->attach($photo);

        $photo->forceDelete();

        expect($user->favoritePhotos()->count())->toBe(0)
            ->and(DB::table('photo_favorites')->count())->toBe(0);
    });

    it('is paged', function () {
        $user = User::factory()->create();
        $photos = collect(range(1, 3))->map(fn () => favoritesPublicPhoto());
        $user->favoritePhotos()->attach($photos->pluck('id'));

        $page = Favorites::page($user, 2);

        expect($page->total())->toBe(3)
            ->and($page->items())->toHaveCount(2);
    });
});

describe('a favourite', function () {
    it('shows exactly while the person may see the photo', function (string $situation, bool $visible) {
        $user = userWithRole(Role::User);
        $user->favoritePhotos()->attach(favoriteInSituation($situation, $user));

        expect(favoriteTitles($user))->toBe($visible ? [$situation] : []);
    })->with(collect(favoriteSituations())->map(fn (bool $visible, string $situation) => [$situation, $visible])->all());

    it('is shown to staff by what they may view and edit', function (Role|array $type, bool $visible) {
        $user = userWithRoleOrPermissions($type);
        $user->favoritePhotos()->attach(favoriteInSituation('a private album', $user));

        expect(favoriteTitles($user))->toBe($visible ? ['a private album'] : []);
    })->with([
        'member' => [Role::User, false],
        'uploader' => [Role::Uploader, false],
        'moderator' => [Role::Moderator, true],
        'admin' => [Role::Admin, true],
        'super admin' => [Role::SuperAdmin, true],
        'someone who may only view any album' => [[Permission::ViewAnyAlbum], true],
        'someone who may only edit any album' => [[Permission::EditAnyAlbum], true],
        'someone who may only delete any album' => [[Permission::DeleteAnyAlbum], false],
    ]);

    it('in a trashed album is only shown to people who may edit it', function (Role|array $type, bool $visible) {
        $user = userWithRoleOrPermissions($type);
        $user->favoritePhotos()->attach(favoriteInSituation('a trashed public album', $user));

        expect(favoriteTitles($user))->toBe($visible ? ['a trashed public album'] : []);
    })->with([
        'super admin' => [Role::SuperAdmin, true],
        'someone who may only view any album' => [[Permission::ViewAnyAlbum], false],
        'someone who may only edit any album' => [[Permission::EditAnyAlbum], true],
    ]);
});

describe('a mixed list of favourites', function () {
    it('pages through the photos the person may see, whoever they are', function (Role|array $type, bool $publicAlbums) {
        config(['gallery.public_albums_enabled' => $publicAlbums]);
        $user = userWithRoleOrPermissions($type);
        $minutes = 0;

        // Twice, so that several favourites share a situation; every third pair is liked at the same moment.
        foreach ([...array_keys(favoriteSituations()), ...array_keys(favoriteSituations())] as $i => $situation) {
            $minutes += $i % 3 === 0 ? 0 : 7 - 14 * ($i % 2);
            $user->favoritePhotos()->attach(favoriteInSituation($situation, $user), ['created_at' => now()->startOfHour()->addMinutes($minutes)]);
        }

        $titles = favoriteTitles($user, 5);

        expect(count($titles))->toBeGreaterThan(40);

        if ($type === Role::User) {
            expect($titles)->toEqualCanonicalizing([...array_keys(array_filter(favoriteSituations())), ...array_keys(array_filter(favoriteSituations()))]);
        }
    })->with([
        'member' => Role::User,
        'uploader' => Role::Uploader,
        'moderator' => Role::Moderator,
        'super admin' => Role::SuperAdmin,
        'someone who may only view any album' => [[Permission::ViewAnyAlbum]],
        'someone who may only edit any album' => [[Permission::EditAnyAlbum]],
    ])->with(['public albums on' => true, 'public albums off' => false]);

    it('lists photos liked at the same moment by the order they were liked in', function () {
        $user = User::factory()->create();
        $album = Album::factory()->visibility(Visibility::Public)->create();
        $photos = Photo::factory()->count(5)->inAlbum($album)->create();
        $likedAt = now()->startOfHour();

        foreach ([[2, 0], [0, 0], [4, -1], [1, 0], [3, 1]] as [$index, $hours]) {
            $user->favoritePhotos()->attach($photos[$index], ['created_at' => $likedAt->copy()->addHours($hours)]);
        }

        expect(favoriteTitles($user, 2))->toBe([$photos[3]->title, $photos[1]->title, $photos[0]->title, $photos[2]->title, $photos[4]->title]);
    });

    it('shows a photo that is in several open collections once', function () {
        $user = User::factory()->create();
        $photo = favoriteInSituation('a private and a public album', $user);
        Album::factory()->count(2)->collection()->visibility(Visibility::Public)->create()->each(fn (Album $album) => $album->addPhotos($photo));
        $user->favoritePhotos()->attach($photo);

        expect(favoriteTitles($user))->toHaveCount(1);
    });

    it('is empty without favourites', function () {
        expect(favoriteTitles(User::factory()->create()))->toBe([]);
    });

    it('keeps the address and the rest of the query on its page links', function () {
        $user = User::factory()->create();
        $album = Album::factory()->visibility(Visibility::Public)->create();
        $user->favoritePhotos()->attach(Photo::factory()->count(61)->inAlbum($album)->create()->modelKeys());

        $photos = $this->actingAs($user)->get(route('favorites.index', ['page' => 2, 'from' => 'menu']))->assertOk()->viewData('photos');

        expect($photos->count())->toBe(1)
            ->and($photos->total())->toBe(61)
            ->and($photos->previousPageUrl())->toBe(route('favorites.index', ['from' => 'menu', 'page' => 1]))
            ->and($this->get(route('favorites.index', ['page' => 9]))->assertOk()->viewData('photos')->isEmpty())->toBeTrue();
    });
});

describe('a plugin that decides through the Gate', function () {
    it('can show or hide single photos of an album', function () {
        $user = User::factory()->create();
        $album = Album::factory()->visibility(Visibility::Private)->create();

        foreach (['granted', 'left alone', 'own', 'own, denied'] as $title) {
            $user->favoritePhotos()->attach(Photo::factory()->inAlbum($album)->create([
                'title' => $title,
                'uploader_id' => str_starts_with($title, 'own') ? $user->id : null,
                'description' => ['granted' => 'yes', 'own, denied' => 'no'][$title] ?? null,
            ]));
        }

        Gate::before(fn (User $user, string $ability, array $arguments) => $ability === 'update' && ($arguments[0] ?? null) instanceof Photo
            ? ['yes' => true, 'no' => false][$arguments[0]->description] ?? null
            : null);

        expect(favoriteTitles($user))->toBe(['own', 'granted']);
    });

    it('can bring its own policy for photos', function () {
        $user = User::factory()->create();
        $photos = Photo::factory()->count(3)->inAlbum(Album::factory()->visibility(Visibility::Private)->create())->create(['uploader_id' => $user->id]);
        $user->favoritePhotos()->attach($photos->modelKeys());
        $policy = new class
        {
            public ?Photo $editable = null;

            public function update(User $user, Photo $photo): bool
            {
                return $photo->is($this->editable);
            }
        };
        $policy->editable = $photos[1];
        app()->instance($policy::class, $policy);
        Gate::policy(Photo::class, $policy::class);

        expect(favoriteTitles($user))->toBe([$photos[1]->title]);
    });

    it('can decide by the albums of the photo, trashed ones included', function () {
        $user = User::factory()->create();
        $user->favoritePhotos()->attach([
            favoriteInSituation('two private albums', $user)->id,
            favoriteInSituation('a trashed public album', $user)->id,
            favoriteInSituation('no album', $user)->id,
        ]);

        Gate::before(fn (User $user, string $ability, array $arguments) => $ability === 'update' && ($arguments[0] ?? null) instanceof Photo
            ? $arguments[0]->containingAlbums()->contains(fn (Album $album) => $album->trashed()) ?: null
            : null);

        expect(favoriteTitles($user))->toBe(['a trashed public album']);
    });

    it('can open or close an album', function () {
        $user = User::factory()->create();

        foreach ([['opened', Visibility::Private], ['private', Visibility::Private], ['closed', Visibility::Public], ['public', Visibility::Public]] as [$title, $visibility]) {
            $album = Album::factory()->visibility($visibility)->create(['title' => $title]);
            $user->favoritePhotos()->attach(Photo::factory()->count(2)->inAlbum($album)->create(['title' => $title]));
        }

        Gate::before(fn (User $user, string $ability, array $arguments) => $ability === 'view' && ($arguments[0] ?? null) instanceof Album
            ? ['opened' => true, 'closed' => false][$arguments[0]->title] ?? null
            : null);

        expect(favoriteTitles($user))->toBe(['public', 'public', 'opened', 'opened']);
    });
});

describe('what the Favorites page costs', function () {
    beforeEach(function () {
        $this->user = userWithRole(Role::User);
        $shared = Album::factory()->visibility(Visibility::Restricted)->create();
        $shared->sharedUsers()->attach($this->user);
        $this->albums = [Album::factory()->visibility(Visibility::Public)->create(), $shared, Album::factory()->visibility(Visibility::Private)->create()];

        // A photo in an open album, one in a shared album, one they cannot see and their own upload in a closed album, $times times.
        $this->like = function (int $times): void {
            foreach (range(1, $times) as $ignored) {
                foreach ([...$this->albums, $this->albums[2]] as $i => $album) {
                    $this->user->favoritePhotos()->attach(Photo::factory()->inAlbum($album)->create(['uploader_id' => $i === 3 ? $this->user->id : null]));
                }
            }
        };
    });

    it('runs the same number of queries however many favourites there are', function () {
        ($this->like)(2);
        favoritesPage($this->user, 5);
        $few = countQueries(fn () => favoritesPage($this->user, 5));
        ($this->like)(15);
        $many = countQueries(fn () => favoritesPage($this->user, 5));

        expect(favoriteTitles($this->user, 5))->toHaveCount(51)
            ->and($many)->toBe($few);
    });

    it('asks for every album once', function () {
        ($this->like)(6);
        $asked = [];
        Gate::before(function (User $user, string $ability, array $arguments) use (&$asked) {
            if ($ability === 'view' && ($arguments[0] ?? null) instanceof Album) {
                $asked[] = $arguments[0]->id;
            }
        });
        $this->user->favoritePhotos()->detach($this->albums[2]->photos->modelKeys());

        favoritesPage($this->user, 5);

        expect($asked)->toEqualCanonicalizing([$this->albums[0]->id, $this->albums[1]->id]);
    });

    it('only loads the photos of the page when the albums show them', function () {
        ($this->like)(6);
        $this->user->favoritePhotos()->detach($this->albums[2]->photos->modelKeys());
        $this->user->favoritePhotos()->attach(galleryPhoto($this->albums[0]), ['created_at' => now()->addMinute()]);
        $loaded = [];
        Event::listen('eloquent.retrieved: '.Photo::class, function (Photo $photo) use (&$loaded) {
            $loaded[] = $photo->id;
        });
        $media = 0;
        Event::listen('eloquent.retrieved: '.Media::class, function () use (&$media) {
            $media++;
        });

        $page = favoritesPage($this->user, 5);

        expect($page->total())->toBe(13)
            ->and($loaded)->toBe($page->getCollection()->modelKeys())
            ->and($loaded)->toHaveCount(5)
            ->and($media)->toBe(1)
            ->and(Favorites::ids($this->user))->toHaveCount(13)
            ->and($loaded)->toHaveCount(5)
            ->and($page->getCollection()->every(fn (Photo $photo) => $photo->relationLoaded('media') && $photo->relationLoaded('album')))->toBeTrue();
    });

    it('asks for photos that no open album shows in portions', function () {
        $photos = Photo::factory()->count(205)->sequence(fn ($sequence) => ['uploader_id' => $sequence->index % 41 === 40 ? null : $this->user->id])->create();
        $this->user->favoritePhotos()->attach($photos->modelKeys());

        expect(favoriteTitles($this->user, 100))->toHaveCount(200)
            ->and(countQueries(fn () => favoritesPage($this->user, 100)))->toBeLessThan(15);
    });

    it('answers differently in the next request when access changes', function () {
        ($this->like)(1);
        expect(favoriteTitles($this->user))->toHaveCount(3);

        $this->albums[0]->update(['visibility' => Visibility::Private]);
        $this->albums[1]->sharedUsers()->detach($this->user);

        expect(favoriteTitles($this->user))->toHaveCount(1);
    });
});
