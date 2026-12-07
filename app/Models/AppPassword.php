<?php

namespace App\Models;

use Database\Factories\AppPasswordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A password for one app (WebDAV, later the API), made and revoked on the
 * profile. Only the SHA-256 of the random token is stored; see App\Support\AppPasswords.
 */
#[Fillable(['name', 'token_hash'])]
#[Hidden(['token_hash'])]
class AppPassword extends Model
{
    /** @use HasFactory<AppPasswordFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
