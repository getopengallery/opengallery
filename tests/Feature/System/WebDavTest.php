<?php

use App\Enums\AlbumKind;
use App\Enums\CollaboratorRole;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Setting;
use App\Support\SiteSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('gallery');
    Storage::fake('local');
});

/** The bytes of a small JPEG. */
dataset('jpeg', [fn () => UploadedFile::fake()->image('x.jpg', 40, 30)->getContent()]);

describe('signing in', function () {
    it('is off by default, even with a valid app password', function () {
        $user = webdavUser();
        Setting::put(SiteSettings::WEBDAV, false);

        dav('PROPFIND', '', $user)->assertNotFound();
    });

    it('asks for credentials when there are none', function () {
        webdavUser();

        dav('PROPFIND', '')->assertUnauthorized()->assertHeader('WWW-Authenticate');
    });

    it('refuses the account password and accepts the app password', function () {
        $user = webdavUser(attributes: ['password' => 'account-password']);

        dav('PROPFIND', '', $user, password: 'account-password')->assertUnauthorized()->assertHeader('WWW-Authenticate');
        expect(dav('PROPFIND', '', $user)->getStatusCode())->toBe(207);
    });

    it('refuses people without the permission and accounts awaiting approval', function () {
        $member = webdavUser(Role::User);
        $waiting = webdavUser(attributes: ['awaiting_approval' => true]);

        dav('PROPFIND', '', $member)->assertForbidden();
        dav('PROPFIND', '', $waiting)->assertUnauthorized();
    });

    it('stops guessing app passwords after ten wrong ones', function () {
        $user = webdavUser();

        foreach (range(1, 10) as $attempt) {
            dav('PROPFIND', '', $user, password: 'wrong-'.$attempt)->assertUnauthorized();
        }

        dav('PROPFIND', '', $user, password: 'wrong-again')->assertStatus(429);
        dav('PROPFIND', '', $user)->assertStatus(429);
    });
});

describe('the folders', function () {
    it('lists the own albums, but no collections, system albums or other people\'s albums', function () {
        $user = webdavUser();
        Album::factory()->for($user, 'owner')->create(['title' => 'Holiday']);
        Album::factory()->for($user, 'owner')->collection()->create(['title' => 'Best of']);
        Album::inbox($user);
        Album::factory()->create(['title' => 'Stranger album', 'visibility' => Visibility::Public]);

        expect(davListing($user))->toBe(['Holiday']);
    });

    it('nests a sub-album under its parent and tells sibling albums with the same title apart', function () {
        $user = webdavUser();
        $parent = Album::factory()->for($user, 'owner')->create(['title' => 'Trip']);
        $child = Album::factory()->for($user, 'owner')->create(['title' => 'Day 1', 'parent_id' => $parent->id]);
        $twin = Album::factory()->for($user, 'owner')->create(['title' => 'Trip']);

        expect(davListing($user))->toBe(['Trip', "Trip ({$twin->id})"])
            ->and(davListing($user, 'Trip'))->toBe(['Trip/Day 1']);
    });

    it('shows an album shared with a contributor', function () {
        $user = webdavUser();
        addCollaborator(Album::factory()->create(['title' => 'Shared']), CollaboratorRole::Contributor, $user);

        expect(davListing($user))->toBe(['Shared']);
    });

    it('creates a private album owned by the person, only with the permission to create albums', function () {
        $user = webdavUser();
        $member = webdavUser(Role::User);
        $member->givePermissionTo('use webdav');

        dav('MKCOL', 'New album', $user)->assertCreated();
        dav('MKCOL', 'Other album', $member)->assertForbidden();

        $album = Album::where('title', 'New album')->sole();
        expect($album->owner_id)->toBe($user->id)
            ->and($album->visibility)->toBe(Visibility::Private)
            ->and($album->kind)->toBe(AlbumKind::Album)
            ->and(Album::where('title', 'Other album')->exists())->toBeFalse();
    });
});

describe('the photos', function () {
    it('stores an uploaded photo as the person\'s own', function (string $jpeg) {
        $user = webdavUser();
        $album = Album::factory()->for($user, 'owner')->create(['title' => 'Holiday']);

        dav('PUT', 'Holiday/sunset.jpg', $user, $jpeg, ['CONTENT_LENGTH' => strlen($jpeg)])->assertCreated();

        $photo = Photo::sole();
        expect($photo->uploader_id)->toBe($user->id)
            ->and($photo->album_id)->toBe($album->id)
            ->and(davListing($user, 'Holiday'))->toBe(['Holiday/sunset.jpg']);
    })->with('jpeg');

    it('refuses other file types, overwriting a photo, hidden files, empty files and uploads outside an album', function (string $jpeg) {
        $user = webdavUser();
        $album = Album::factory()->for($user, 'owner')->create(['title' => 'Holiday']);
        galleryPhoto($album, $user, 'photo.jpg');
        $length = ['CONTENT_LENGTH' => strlen($jpeg)];

        dav('PUT', 'Holiday/notes.txt', $user, 'text', ['CONTENT_LENGTH' => 4])->assertStatus(415);
        dav('PUT', 'Holiday/photo.jpg', $user, $jpeg, $length)->assertForbidden();
        dav('PUT', 'Holiday/._hidden.jpg', $user, $jpeg, $length);
        dav('PUT', 'Holiday/empty.jpg', $user, '', ['CONTENT_LENGTH' => 0]);
        dav('PUT', 'top.jpg', $user, $jpeg, $length)->assertForbidden();

        expect(Photo::count())->toBe(1);
    })->with('jpeg');

    it('moves a photo into another album of the person, but never copies it', function () {
        $user = webdavUser();
        $from = Album::factory()->for($user, 'owner')->create(['title' => 'From']);
        $to = Album::factory()->for($user, 'owner')->create(['title' => 'To']);
        $photo = galleryPhoto($from, $user, 'photo.jpg');
        $destination = ['HTTP_DESTINATION' => url('dav/To/photo.jpg')];

        dav('COPY', 'From/photo.jpg', $user, server: $destination)->assertForbidden();
        expect($photo->fresh()->album_id)->toBe($from->id);

        dav('MOVE', 'From/photo.jpg', $user, server: $destination)->assertSuccessful();
        expect($photo->fresh()->album_id)->toBe($to->id);
    });

    it('moves a photo to the trash when it is deleted, and cannot reach other people\'s photos', function () {
        $user = webdavUser();
        $album = Album::factory()->for($user, 'owner')->create(['title' => 'Holiday']);
        $photo = galleryPhoto($album, $user, 'photo.jpg');
        $stranger = galleryPhoto(Album::factory()->create(['title' => 'Stranger album']), null, 'photo.jpg');

        dav('DELETE', 'Stranger album/photo.jpg', $user)->assertNotFound();
        dav('DELETE', 'Holiday/photo.jpg', $user)->assertNoContent();

        expect($photo->fresh()->trashed())->toBeTrue()
            ->and($stranger->fresh()->trashed())->toBeFalse();
    });

    it('sends only the requested part of a photo, as Finder asks for it', function () {
        $user = webdavUser();
        $album = Album::factory()->for($user, 'owner')->create(['title' => 'Holiday']);
        galleryPhoto($album, $user, 'photo.jpg');
        $full = dav('GET', 'Holiday/photo.jpg', $user)->streamedContent();

        $part = dav('GET', 'Holiday/photo.jpg', $user, server: ['HTTP_RANGE' => 'bytes=5-14']);

        $part->assertStatus(206)->assertHeader('Content-Range', 'bytes 5-14/'.strlen($full));
        expect($part->streamedContent())->toBe(substr($full, 5, 10));
    });

    it('uploads like Windows and Finder do, and finds the photo again under the name sent', function (string $jpeg) {
        $user = webdavUser();
        Album::factory()->for($user, 'owner')->create(['title' => 'Holiday']);
        $length = ['CONTENT_LENGTH' => strlen($jpeg)];
        $lockBody = '<?xml version="1.0"?><d:lockinfo xmlns:d="DAV:"><d:lockscope><d:exclusive/></d:lockscope><d:locktype><d:write/></d:locktype></d:lockinfo>';

        // Windows: lock the new name, send the file with the lock, unlock.
        $token = dav('LOCK', 'Holiday/IMG%201234.JPG', $user, $lockBody)->assertCreated()->headers->get('Lock-Token');
        dav('PUT', 'Holiday/IMG%201234.JPG', $user, $jpeg, [...$length, 'HTTP_IF' => '('.$token.')'])->assertCreated();
        dav('UNLOCK', 'Holiday/IMG%201234.JPG', $user, '', ['HTTP_LOCK_TOKEN' => $token])->assertNoContent();

        // Finder: an empty file first, then the content.
        dav('PUT', 'Holiday/beach.jpg', $user, '', ['CONTENT_LENGTH' => 0]);
        dav('PUT', 'Holiday/beach.jpg', $user, $jpeg, $length)->assertCreated();

        expect(Photo::count())->toBe(2)
            ->and(dav('PROPFIND', 'Holiday/IMG%201234.JPG', $user, '', ['HTTP_DEPTH' => '0'])->getStatusCode())->toBe(207)
            ->and(dav('GET', 'Holiday/IMG%201234.JPG', $user)->streamedContent())->toBe($jpeg)
            ->and(dav('GET', 'Holiday/beach.jpg', $user)->streamedContent())->toBe($jpeg);
    })->with('jpeg');
});
