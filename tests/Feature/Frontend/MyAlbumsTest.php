<?php

use App\Enums\CollaboratorRole;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Extensions\PinnedTiles;
use App\Filament\Resources\Albums\AlbumResource;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;

describe('a person without albums of their own', function () {
    it('is offered a New album button only when they may create albums', function (Role $role, bool $mayCreate) {
        $response = $this->actingAs(userWithRole($role))->get(route('dashboard'))->assertOk();

        if ($mayCreate) {
            $response->assertSee("You don't have any albums of your own yet.")
                ->assertSee(AlbumResource::getUrl('create'))
                ->assertDontSee('Albums that are shared with you will appear here.');
        } else {
            $response->assertSee('Albums that are shared with you will appear here.')
                ->assertDontSee("You don't have any albums of your own yet.")
                ->assertDontSee(AlbumResource::getUrl('create'));
        }
    })->with([
        'uploader' => [Role::Uploader, true],
        'member' => [Role::User, false],
    ]);

    it('lists albums without an owner that are shared with them', function () {
        $member = userWithRole(Role::User);
        $album = Album::factory()->visibility(Visibility::Restricted)->create(['title' => 'Orphaned camp', 'owner_id' => null]);
        $album->sharedUsers()->attach($member);

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Shared with you')
            ->assertSee('Orphaned camp')
            ->assertDontSee('Albums that are shared with you will appear here.');
    });

    it('lists direct, group and inherited albums under "Shared with you" with the role', function () {
        $user = User::factory()->create();
        $direct = Album::factory()->create(['title' => 'Direct album']);
        addCollaborator($direct, CollaboratorRole::Contributor, $user);
        $throughGroup = Album::factory()->create(['title' => 'Group album']);
        addGroupCollaborator($throughGroup, CollaboratorRole::Organizer, $user);
        $parent = Album::factory()->create(['title' => 'Parent album']);
        addCollaborator($parent, CollaboratorRole::Editor, $user);
        Album::factory()->for($parent->owner, 'owner')->create(['title' => 'Inherited album', 'parent_id' => $parent->id]);
        Album::factory()->create(['title' => 'Unrelated album']);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(['Shared with you', 'Manage albums', 'Direct album', 'Group album', 'Inherited album', 'Your role: Contributor', 'Your role: Organizer', 'Your role: Editor'])
            ->assertDontSee('Unrelated album');
    });
});

describe('a person with albums of their own', function () {
    it('splits a long list into pages', function () {
        $uploader = userWithRole(Role::Uploader);
        foreach (range(1, 25) as $i) {
            Album::factory()->for($uploader, 'owner')->create([
                'title' => sprintf('Album %02d', $i),
                'updated_at' => now()->subMinutes($i),
            ]);
        }

        $this->actingAs($uploader)->get(route('dashboard'))
            ->assertSee('Album 24')->assertDontSee('Album 25');
        $this->actingAs($uploader)->get(route('dashboard', ['own' => 2]))
            ->assertSee('Album 25')->assertDontSee('Album 24');
    });
});

describe('the Favorites tile', function () {
    beforeEach(fn () => Storage::fake('gallery'));

    it('appears once the person has a favourite they can see, links to the favorites page and counts the photos', function () {
        $user = User::factory()->create();
        $photo = favoritesPublicPhoto();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(route('favorites.index'));

        $user->favoritePhotos()->attach($photo);

        $this->get(route('dashboard'))->assertOk()->assertSee(route('favorites.index'))->assertSee('1 photo');

        $user->favoritePhotos()->attach(favoritesPublicPhoto());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('favorites.index').'"', false)
            ->assertSee('Favorites')
            ->assertSee('2 photos');
    });

    it('is not shown when the only favourite is in the trash', function () {
        $user = User::factory()->create();
        $photo = favoritesPublicPhoto();
        $user->favoritePhotos()->attach($photo);
        $photo->delete();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(route('favorites.index'));
    });

    it('is not shown when the person can no longer see any favourite', function () {
        $user = User::factory()->create();
        $user->favoritePhotos()->attach(favoriteInSituation('a private album', $user));

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(route('favorites.index'));
    });

    it('loads only the photo it shows, however many favourites there are', function () {
        $user = User::factory()->create();
        $user->favoritePhotos()->attach(Photo::factory()->count(12)->inAlbum(Album::factory()->visibility(Visibility::Public)->create())->create()->modelKeys());
        $loaded = 0;
        Event::listen('eloquent.retrieved: '.Photo::class, function () use (&$loaded) {
            $loaded++;
        });

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('12 photos');

        expect($loaded)->toBe(1);
    });

    it('counts and shows only photos the person can see, the latest of them as its picture', function () {
        $user = User::factory()->create();
        $hidden = galleryPhoto(Album::factory()->visibility(Visibility::Private)->create());
        $photos = [favoritesPublicPhoto(), favoritesPublicPhoto(), $hidden];

        foreach ($photos as $day => $photo) {
            $user->favoritePhotos()->attach($photo, ['created_at' => now()->subDays(5 - $day)]);
        }

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('2 photos')
            ->assertSee(photoThumbUrl($photos[1]), false)
            ->assertDontSee(photoThumbUrl($photos[0]), false)
            ->assertDontSee(photoThumbUrl($hidden), false);
    });
});

describe('the Unsorted uploads tile', function () {
    beforeEach(fn () => Storage::fake('gallery'));

    it('is not shown while the inbox is empty', function () {
        $uploader = userWithRole(Role::Uploader);
        $inbox = Album::inbox($uploader);

        $this->actingAs($uploader)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('albums.show', $inbox))
            ->assertDontSee('Unsorted uploads');
    });

    it('is pinned once, with its photo count, and not repeated among the own albums', function () {
        $uploader = userWithRole(Role::Uploader);
        $inbox = Album::inbox($uploader);
        galleryPhoto($inbox, $uploader);
        $pageImages = Album::pageImages($uploader);
        $own = Album::factory()->for($uploader, 'owner')->create(['title' => 'Holiday trip']);

        $response = $this->actingAs($uploader)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('albums.show', $inbox).'"', false)
            ->assertSee('1 photo')
            ->assertSee('Holiday trip')
            ->assertSee(route('albums.show', $pageImages), false);

        expect(substr_count($response->getContent(), 'href="'.route('albums.show', $inbox).'"'))->toBe(1);
    });
});

describe('tiles pinned by plugins', function () {
    it('shows a tile next to Favorites and names it in the heading of the section', function () {
        frontendPinTile('Pinned by a plugin');

        $this->actingAs(userWithRole(Role::User))->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['<h2 id="pinned" class="sr-only">Pinned by a plugin</h2>', '<a href="#pinned-tile">Pinned by a plugin</a>'], false);
    });

    it('pins nothing for someone the plugin has no tile for', function () {
        app(PinnedTiles::class)->add(fn () => null);

        $this->actingAs(userWithRole(Role::User))->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('aria-labelledby="pinned"', false);
    });

    it('reports a tile that fails and leaves it out without breaking the page', function () {
        Exceptions::fake();
        app(PinnedTiles::class)->add(fn () => throw new RuntimeException('Tile broke'));
        frontendPinTile('Still here');

        $this->actingAs(userWithRole(Role::User))->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<a href="#pinned-tile">Still here</a>', false);

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Tile broke');
    });
});
