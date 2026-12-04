<?php

namespace Plugins\FaceTagging\Http;

use App\Http\Controllers\Controller;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Plugins\FaceTagging\Embedding;
use Plugins\FaceTagging\FaceTagging;
use Plugins\FaceTagging\Scanner;

/** The two requests of the scanning browser: what waits, and what it found. */
class ScanController extends Controller
{
    private const BATCH = 5;

    public function index(Request $request): JsonResponse
    {
        $pending = Scanner::pending($this->user($request));

        return response()->json([
            'remaining' => $pending->clone()->count(),
            'photos' => $pending->with('media')->oldest('photos.id')->limit(self::BATCH)->get()
                ->map(fn (Photo $photo) => ['id' => $photo->id, 'url' => $photo->mediaUrl('preview')]),
        ]);
    }

    public function store(Request $request, Photo $photo): JsonResponse
    {
        $user = $this->user($request);
        abort_unless(FaceTagging::photosFor($user)->whereKey($photo->id)->exists(), 404);

        $data = $request->validate([
            'error' => ['nullable', 'string', 'max:500'],
            'width' => ['required_without:error', 'integer', 'between:1,10000'],
            'height' => ['required_without:error', 'integer', 'between:1,10000'],
            'faces' => ['exclude_with:error', 'present', 'array', 'max:'.Scanner::MAX_FACES],
            'faces.*.box' => ['required', 'array', 'size:4'],
            'faces.*.box.*' => ['required', 'numeric', 'between:-10000,20000'],
            'faces.*.score' => ['required', 'numeric', 'between:0,1'],
            'faces.*.embedding' => ['required', 'string', 'size:'.Embedding::ENCODED_LENGTH],
        ]);

        if (filled($data['error'] ?? null)) {
            Scanner::fail($photo, $data['error']);

            return response()->json(['faces' => 0]);
        }

        $detections = [];

        foreach ($data['faces'] as $index => $face) {
            // The box may reach past the edges; keep the part on the image.
            [$x, $y, $width, $height] = array_map(floatval(...), array_values($face['box']));
            $left = (int) max(0, min($data['width'] - 1, $x));
            $top = (int) max(0, min($data['height'] - 1, $y));
            $width = (int) min($data['width'] - $left, $x + $width - $left);
            $height = (int) min($data['height'] - $top, $y + $height - $top);
            $embedding = Embedding::normalize($face['embedding'])
                ?? throw ValidationException::withMessages(["faces.{$index}.embedding" => __('validation.string', ['attribute' => 'embedding'])]);

            if ($width > 0 && $height > 0) {
                $detections[] = ['box' => [$left, $top, $width, $height], 'score' => (float) $face['score'], 'embedding' => $embedding];
            }
        }

        return response()->json(['faces' => Scanner::store($user, $photo, (int) $data['width'], (int) $data['height'], $detections)]);
    }

    private function user(Request $request): User
    {
        abort_unless(FaceTagging::allows($request->user()) && FaceTagging::isSetUp(), 403);

        return $request->user();
    }
}
