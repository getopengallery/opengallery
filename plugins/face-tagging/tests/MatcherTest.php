<?php

use App\Enums\Role;
use Plugins\FaceTagging\FaceLibrary;
use Plugins\FaceTagging\FaceTagging;

beforeEach(fn () => $this->user = actingAsRole(Role::Admin));

it('assigns a scanned face only from the similarity the slider asks for', function (array $settings, float $similarity, bool $matches) {
    faceTaggingSettings($settings);
    $anna = faceTaggingPersona($this->user);
    faceTaggingFace(faceTaggingPhoto($this->user), $anna, faceTaggingDescriptor());
    $photo = faceTaggingPhoto($this->user);

    faceTaggingScan($photo, faceTaggingDetection(faceTaggingDescriptor(similarity: $similarity)))->assertOk();

    expect($anna->faces()->where('photo_id', $photo->id)->exists())->toBe($matches);
})->with([
    'just above the default of 60' => [[], 0.61, true],
    'just below the default of 60' => [[], 0.59, false],
    'just above a lowered 45' => [['match' => 45], 0.46, true],
    'just below a lowered 45' => [['match' => 45], 0.44, false],
    'just above a raised 80' => [['match' => 80], 0.81, true],
    'just below a raised 80' => [['match' => 80], 0.79, false],
]);

it('applies a changed slider to the next photo', function () {
    $anna = faceTaggingPersona($this->user);
    faceTaggingFace(faceTaggingPhoto($this->user), $anna, faceTaggingDescriptor());
    $detection = faceTaggingDetection(faceTaggingDescriptor(similarity: 0.65));
    [$before, $stricter, $looser] = [faceTaggingPhoto($this->user), faceTaggingPhoto($this->user), faceTaggingPhoto($this->user)];

    faceTaggingScan($before, $detection);
    faceTaggingSettings(['match' => 70]);
    faceTaggingScan($stricter, $detection);
    faceTaggingSettings(['match' => 60]);
    faceTaggingScan($looser, $detection);

    expect($anna->faces()->whereIn('photo_id', [$before->id, $stricter->id, $looser->id])->orderBy('photo_id')->pluck('photo_id')->all())
        ->toBe([$before->id, $looser->id]);
});

it('uses the same threshold when naming a face looks for more', function (float $similarity, bool $matches) {
    $named = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor());
    $other = faceTaggingFace(faceTaggingPhoto($this->user), descriptor: faceTaggingDescriptor(similarity: $similarity));

    $anna = FaceLibrary::createPersona($this->user, [$named->id], 'Anna');

    expect($other->fresh()->persona_id)->toBe($matches ? $anna->id : null);
})->with(['just above' => [0.61, true], 'just below' => [0.59, false]]);

it('keeps the thresholds within the range of the sliders', function (int $stored, float $match, float $confidence) {
    faceTaggingSettings(['match' => $stored, 'confidence' => $stored]);

    expect(FaceTagging::matchThreshold())->toBe($match)
        ->and(FaceTagging::minConfidence())->toBe($confidence);
})->with(['far too low' => [0, 0.3, 0.2], 'far too high' => [100, 0.95, 0.95]]);

it('gives a face to the person it resembles most', function () {
    [$first, $closer] = [faceTaggingPersona($this->user, 'Anna'), faceTaggingPersona($this->user, 'Ben')];
    faceTaggingFace(faceTaggingPhoto($this->user), $first, faceTaggingDescriptor());
    faceTaggingFace(faceTaggingPhoto($this->user), $closer, faceTaggingDescriptor(similarity: cos(deg2rad(60))));
    $photo = faceTaggingPhoto($this->user);

    // 40° from Anna (0.77) and 20° from Ben (0.94): both are above the threshold.
    faceTaggingScan($photo, faceTaggingDetection(faceTaggingDescriptor(similarity: cos(deg2rad(40)))));

    expect($closer->faces()->where('photo_id', $photo->id)->exists())->toBeTrue();
});

it('compares only against faces someone confirmed, so a wrong match does not spread', function () {
    $anna = faceTaggingPersona($this->user);
    faceTaggingFace(faceTaggingPhoto($this->user), $anna, faceTaggingDescriptor());
    [$near, $far] = [faceTaggingPhoto($this->user), faceTaggingPhoto($this->user)];

    // Each is 0.7 like the one before; the last has nothing in common with the confirmed face.
    faceTaggingScan($near, faceTaggingDetection(faceTaggingDescriptor(similarity: cos(deg2rad(45.5)))));
    faceTaggingScan($far, faceTaggingDetection(faceTaggingDescriptor(similarity: cos(deg2rad(91)))));

    expect($anna->faces()->where('photo_id', $near->id)->value('confirmed'))->toBeFalse()
        ->and($anna->faces()->where('photo_id', $far->id)->exists())->toBeFalse();
});
