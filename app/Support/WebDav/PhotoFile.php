<?php

namespace App\Support\WebDav;

use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoLocation;
use Illuminate\Support\Facades\Storage;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\File;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** A photo's original file in WebDAV. It cannot be overwritten or renamed; deleting moves it to the trash. */
class PhotoFile extends File
{
    public function __construct(private User $user, private Photo $photo, private Media $media, private string $name) {}

    public function getName(): string
    {
        return $this->name;
    }

    /** @return resource */
    public function get()
    {
        $stream = Storage::disk($this->media->disk)->readStream($this->media->getPathRelativeToRoot());

        if (! $stream) {
            throw new NotFound;
        }

        return PhotoLocation::isHiddenFrom($this->user, $this->photo) ? PhotoLocation::withoutLocation($stream) : $stream;
    }

    public function getSize(): int
    {
        return (int) $this->media->size;
    }

    public function getContentType(): ?string
    {
        return $this->media->mime_type;
    }

    public function getETag(): string
    {
        return '"'.md5($this->media->id.'-'.$this->media->updated_at?->getTimestamp()).'"';
    }

    public function getLastModified(): ?int
    {
        return $this->media->updated_at?->getTimestamp();
    }

    public function delete(): void
    {
        if (! $this->user->can('delete', $this->photo)) {
            throw new Forbidden(__('You cannot delete this photo.'));
        }

        $this->photo->delete();
    }

    /** Into $album, when the person may upload there and take the photo out of its album. */
    public function moveTo(Album $album): void
    {
        if (! $this->user->can('upload', $album) || ! $this->user->can('removePhotos', [$this->photo->album, $this->photo])) {
            throw new Forbidden(__('You cannot move this photo there.'));
        }

        $album->addPhotos($this->photo);
    }
}
