<?php

namespace Plugins\FaceTagging\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person in the face library. Two people may have the same name: they are
 * separate records, and `label` (the tag their photos get) tells them apart.
 */
class Persona extends Model
{
    protected $table = 'face_tagging_personas';

    protected $guarded = [];

    /** @return HasMany<Face, $this> */
    public function faces(): HasMany
    {
        return $this->hasMany(Face::class);
    }

    /** @return BelongsTo<User, $this> the account linked to this person */
    public function linkedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
