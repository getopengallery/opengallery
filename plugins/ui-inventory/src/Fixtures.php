<?php

namespace Plugins\UiInventory;

use App\Enums\AlbumKind;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * What the inventory shows: the gallery's own albums, photos and tags as the
 * viewer may see them, plus unsaved copies with long German text and empty
 * values. Nothing here is ever saved.
 */
final class Fixtures
{
    public const LONG_TITLE = 'Sommerfest der Freiwilligen Feuerwehr Oberkirchbach mit Kinderprogramm, Tombola und Abschlussfeuerwerk';

    public const LONG_WORD = 'Donaudampfschifffahrtsgesellschaftskapitänsmützenaufbewahrungsschrank';

    public const LONG_NAME = 'Maximiliane Theodora von Lindenberg-Schwarzenbach';

    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(public readonly ?User $viewer) {}

    /** @return Collection<int, Album> the albums on the home page, as the album list loads them */
    public function albums(int $count = 8): Collection
    {
        return $this->memo['albums'.$count] ??= Album::query()->onHome($this->viewer, AlbumKind::Album)
            ->with('coverPhoto.media')->withPhotoCount()->limit($count)->get();
    }

    public function album(): ?Album
    {
        return $this->albums()->first();
    }

    /** An unsaved copy with a long title, place and description. */
    public function longAlbum(): ?Album
    {
        $album = $this->album();

        if (! $album) {
            return null;
        }

        $long = clone $album;
        $long->title = self::LONG_TITLE;
        $long->description = 'Bilder vom '.self::LONG_WORD.' bis zum Feuerwerk über dem Marktplatz, aufgenommen von vielen Helferinnen und Helfern.';

        return $long;
    }

    /** An unsaved copy without cover and photos. */
    public function emptyAlbum(): ?Album
    {
        $album = $this->album();

        if (! $album) {
            return null;
        }

        $empty = clone $album;
        $empty->title = 'Neues Album '.self::LONG_WORD;
        $empty->setRelation('coverPhoto', null);
        $empty->setAttribute('photos_count', 0);

        return $empty;
    }

    /** @return Collection<int, Album> the albums followed by the long and the empty copy */
    public function gridAlbums(): Collection
    {
        return $this->albums(6)->concat(array_filter([$this->longAlbum(), $this->emptyAlbum()]))->values();
    }

    /** @return Collection<int, Photo> photos the viewer may see, one per aspect ratio first, then the rest */
    public function photos(int $count = 14): Collection
    {
        if (! $this->viewer) {
            return collect();
        }

        return $this->memo['photos'.$count] ??= (function () use ($count) {
            $photos = Photo::query()->visibleTo($this->viewer)->with('media')->latest('id')->limit(200)->get()
                ->filter(fn (Photo $photo) => $photo->getFirstMedia(Photo::COLLECTION) !== null);
            // Portrait, square, landscape and wide in turn, so every grid shows mixed shapes.
            $shapes = $photos->groupBy(fn (Photo $photo) => match (true) {
                $photo->aspectRatio() < 0.9 => 'portrait',
                $photo->aspectRatio() <= 1.1 => 'square',
                $photo->aspectRatio() <= 2 => 'landscape',
                default => 'wide',
            })->map->values();
            $longest = $shapes->max(fn (Collection $shape) => $shape->count()) ?? 0;

            return collect(range(0, max($longest - 1, 0)))
                ->flatMap(fn (int $index) => $shapes->map(fn (Collection $shape) => $shape->get($index))->filter())
                ->take($count)->values();
        })();
    }

    /** @return Collection<int, Tag> */
    public function tags(): Collection
    {
        $tags = $this->memo['tags'] ??= Tag::query()->orderBy('name')->limit(7)->get();

        if ($tags->isEmpty()) {
            return $tags;
        }

        $long = clone $tags->first();
        $long->setAttribute($long->getKeyName(), 0); // its own key, so choosing the first tag doesn't choose this one too
        $long->name = 'Familienzusammenführung';

        return $tags->concat([$long])->values();
    }

    /** A pager over invented items, for the pagination and "show more" blocks. */
    public function paginator(int $page, int $total = 240, int $perPage = 24): LengthAwarePaginator
    {
        return new LengthAwarePaginator(collect(range(1, $perPage)), $total, $perPage, $page, ['path' => url('/_inventory'), 'pageName' => 'p']);
    }

    /** @param Collection<int, mixed> $items */
    public function paginate(Collection $items, int $perPage = 24): LengthAwarePaginator
    {
        return new LengthAwarePaginator($items, $items->count(), $perPage, 1, ['path' => url('/_inventory')]);
    }

    /** @return Collection<int, User> the viewer and an unsaved copy with a long name and no picture */
    public function people(): Collection
    {
        if (! $this->viewer) {
            return collect();
        }

        $long = clone $this->viewer;
        $long->name = self::LONG_NAME;
        $long->avatar_path = null;

        return collect([$this->viewer, $long]);
    }

    /** The buttons the album header offers to someone who manages the album. */
    public static function managerCan(): array
    {
        return ['upload' => true, 'manage' => true, 'collaborate' => false, 'download' => true, 'shareUrl' => url('/s/example-share-link')];
    }

    /** No buttons: a visitor. */
    public static function visitorCan(): array
    {
        return ['upload' => false, 'manage' => false, 'collaborate' => false, 'download' => false, 'shareUrl' => null];
    }
}
