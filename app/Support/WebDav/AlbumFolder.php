<?php

namespace App\Support\WebDav;

use App\Actions\AddPhotoToAlbum;
use App\Actions\StorePhotoUploads;
use App\Enums\AlbumKind;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\PhotoUploads;
use Illuminate\Support\Str;
use Sabre\DAV\Collection;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\Exception\UnsupportedMediaType;
use Sabre\DAV\IMoveTarget;
use Sabre\DAV\INode;

/**
 * A folder in WebDAV: the top (no $album) or one album. It holds the albums
 * below it that the person may work on (Album::workableBy(), never collections
 * or system albums) and the photos stored in the album. Every change goes
 * through AlbumPolicy / PhotoPolicy.
 */
class AlbumFolder extends Collection implements IMoveTarget
{
    public function __construct(private User $user, private ?Album $album = null, private string $name = '') {}

    public function getName(): string
    {
        return $this->name;
    }

    public function getLastModified(): ?int
    {
        return $this->album?->updated_at?->getTimestamp();
    }

    /** @return list<INode> */
    public function getChildren(): array
    {
        $albums = Album::query()->workableBy($this->user)
            ->where('kind', AlbumKind::Album)
            ->whereNull('system_album')
            ->when($this->album, fn ($query) => $query->where('parent_id', $this->album->id))
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        if (! $this->album) {
            // At the top: albums whose parent this person cannot open.
            $ids = $albums->modelKeys();
            $albums = $albums->reject(fn (Album $album) => in_array($album->parent_id, $ids, true));
        }

        $taken = [];
        $children = [];

        foreach ($albums as $album) {
            $children[] = new self($this->user, $album, self::uniqueName($taken, $album->title, '', $album->id));
        }

        foreach ($this->album?->ownedPhotos()->with('media')->get() ?? [] as $photo) {
            if ($media = $photo->original()) {
                $name = self::uniqueName($taken, pathinfo($media->file_name, PATHINFO_FILENAME), pathinfo($media->file_name, PATHINFO_EXTENSION), $photo->id);
                $children[] = new PhotoFile($this->user, $photo, $media, $name);
            }
        }

        return $children;
    }

    /** Also finds an upload under the name the client sent, which is stored cleaned up (AddPhotoToAlbum::safeFileName()). */
    public function getChild($name): INode
    {
        $children = collect($this->getChildren());

        return $children->first(fn (INode $node) => $node->getName() === $name)
            ?? $children->first(fn (INode $node) => $node instanceof PhotoFile && $node->getName() === AddPhotoToAlbum::safeFileName($name))
            ?? throw new NotFound;
    }

    /** A new photo, uploaded like any other (StorePhotoUploads: size, storage limit, compression, log). */
    public function createFile($name, $data = null): ?string
    {
        if (! $this->album || ! $this->user->can('upload', $this->album)) {
            throw new Forbidden(__('You cannot upload photos here.'));
        }

        if (! PhotoUploads::hasAcceptedExtension($name)) {
            throw new UnsupportedMediaType(__('Not a supported image.'));
        }

        $path = PhotoUploads::partPath($this->user, 'webdav-'.Str::random(20));
        $file = fopen($path, 'wb');
        $bytes = is_resource($data) ? 0 : fwrite($file, (string) $data);

        while (is_resource($data) && ! feof($data)) {
            $bytes += fwrite($file, (string) fread($data, 1024 * 1024));

            if ($bytes > PhotoUploads::maxBytes()) {
                break;
            }
        }

        fclose($file);

        if ($bytes > PhotoUploads::maxBytes()) {
            @unlink($path);

            throw new Forbidden(__('The file is too large.'));
        }

        $result = app(StorePhotoUploads::class)->handleFiles(
            $this->album,
            [['path' => $path, 'name' => $name]],
            'webdav-'.$this->user->id.'-'.$this->album->id.'-'.now()->format('YmdH'),
        );

        if ($result['failed'] !== []) {
            throw new Forbidden($result['errors'][$name] ?? __('Not a supported image.'));
        }

        return null;
    }

    /** A new album: at the top it belongs to this person, inside an album to that album's owner (like CreateAlbum). */
    public function createDirectory($name): void
    {
        $allowed = $this->album
            ? $this->user->can('createSubAlbum', $this->album)
            : $this->user->can('create', Album::class);

        if (! $allowed) {
            throw new Forbidden(__('You cannot create albums here.'));
        }

        Album::create([
            'kind' => AlbumKind::Album,
            'title' => $name,
            'parent_id' => $this->album?->id,
            'owner_id' => $this->album->owner_id ?? $this->user->id,
            'visibility' => Visibility::Private,
        ]);
    }

    /** Renaming the folder renames the album. */
    public function setName($name): void
    {
        if (! $this->album || ! $this->user->can('editSettings', $this->album)) {
            throw new Forbidden(__('You cannot rename this album.'));
        }

        $this->album->update(['title' => $name]);
    }

    /** Moves the album to the trash, with its sub-albums. */
    public function delete(): void
    {
        if (! $this->album || ! $this->user->can('delete', $this->album)) {
            throw new Forbidden(__('You cannot delete this album.'));
        }

        $this->album->delete();
    }

    /** Photos can move into another album; anything else would be copied and deleted, so it is refused. */
    public function moveInto($targetName, $sourcePath, INode $sourceNode): bool
    {
        if (! $this->album || ! $sourceNode instanceof PhotoFile) {
            throw new Forbidden(__('Only photos can be moved, and only into an album.'));
        }

        $sourceNode->moveTo($this->album);
        ActivityLog::photosAdded($this->album, 1);

        return true;
    }

    /** "$base.$extension", or "$base ($id).$extension" when the name is already taken here (ignoring case). */
    private static function uniqueName(array &$taken, string $base, string $extension, int $id): string
    {
        $base = trim(str_replace(['/', '\\'], '-', $base)) ?: (string) $id;
        $name = $base.($extension !== '' ? '.'.$extension : '');

        if (isset($taken[mb_strtolower($name)])) {
            $name = $base.' ('.$id.')'.($extension !== '' ? '.'.$extension : '');
        }

        $taken[mb_strtolower($name)] = true;

        return $name;
    }
}
