<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Extensions\PluginSettings;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Plugins\FaceTagging\Embedding;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;

/** @param  array<string, mixed>  $settings  the plugin's settings to change */
function faceTaggingSettings(array $settings): void
{
    foreach ($settings as $key => $value) {
        PluginSettings::put('face-tagging', $key, $value);
    }
}

/** A new uploader whose role may use face tagging; they see only what their albums allow. */
function faceTaggingUploader(array $attributes = []): User
{
    faceTaggingSettings(['roles' => [Role::Uploader->value]]);

    return userWithRole(Role::Uploader, $attributes);
}

/**
 * A descriptor as the browser sends it. Different $person numbers have nothing
 * in common (similarity 0); two of the same one are $similarity alike when the
 * other has similarity 1.
 */
function faceTaggingDescriptor(int $person = 0, float $similarity = 1.0, float $length = 1.0): string
{
    $values = array_fill(0, Embedding::DIMENSIONS, 0.0);
    $values[$person * 2] = $similarity * $length;
    $values[$person * 2 + 1] = sqrt(1 - $similarity ** 2) * $length;

    return base64_encode(pack('g*', ...$values));
}

/**
 * A photo (without files) uploaded by $uploader into a new album of theirs.
 *
 * @param  array<string, mixed>  $attributes
 */
function faceTaggingPhoto(User $uploader, Visibility $visibility = Visibility::Private, array $attributes = []): Photo
{
    return Photo::factory()
        ->inAlbum(Album::factory()->visibility($visibility)->for($uploader, 'owner')->create())
        ->create(['uploader_id' => $uploader->id, ...$attributes]);
}

/** A person in $owner's library, tagged with their name. */
function faceTaggingPersona(User $owner, string $name = 'Anna', ?User $account = null): Persona
{
    return Persona::create(['owner_id' => $owner->id, 'user_id' => $account?->id, 'name' => $name, 'label' => $name, 'label_key' => Tag::normalize($name)]);
}

/**
 * A face on $photo; in $persona (as if someone put it there) when one is given.
 *
 * @param  array<string, mixed>  $attributes
 */
function faceTaggingFace(Photo $photo, ?Persona $persona = null, ?string $descriptor = null, array $attributes = []): Face
{
    return Face::create([
        'photo_id' => $photo->id, 'persona_id' => $persona?->id, 'confirmed' => $persona !== null,
        'x' => 10, 'y' => 10, 'width' => 40, 'height' => 40, 'image_width' => 240, 'image_height' => 160,
        'score' => 0.9, 'embedding' => $descriptor,
        ...$attributes,
    ]);
}

/**
 * One face as the scanning browser reports it.
 *
 * @param  list<int|float>  $box
 * @return array{box: list<int|float>, score: float, embedding: string}
 */
function faceTaggingDetection(?string $descriptor = null, array $box = [10, 10, 40, 40]): array
{
    return ['box' => $box, 'score' => 0.9, 'embedding' => $descriptor ?? faceTaggingDescriptor()];
}

/** Posts what the browser found on $photo (a 240 × 160 preview), as whoever is signed in. */
function faceTaggingScan(Photo $photo, array ...$faces): TestResponse
{
    return test()->postJson(route('face-tagging.scan.store', $photo), ['width' => 240, 'height' => 160, 'faces' => $faces]);
}

/** @return list<array{string, string}> the plugin's recorded changes as [action, details], oldest first */
function faceTaggingChanges(): array
{
    return DB::table('face_tagging_audit')->orderBy('id')->get()->map(fn (object $row) => [$row->action, $row->details])->all();
}
