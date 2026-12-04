<?php

namespace Plugins\FaceTagging\Models;

use App\Models\Photo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One face on one photo. */
class Face extends Model
{
    protected $table = 'face_tagging_faces';

    protected $guarded = [];

    protected $hidden = ['embedding'];

    protected function casts(): array
    {
        return ['confirmed' => 'boolean', 'locked' => 'boolean', 'dismissed' => 'boolean', 'score' => 'float'];
    }

    /** @return BelongsTo<Photo, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }

    /** @return BelongsTo<Persona, $this> */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }
}
