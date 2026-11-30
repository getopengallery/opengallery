<?php

namespace App\Support;

use App\Models\Album;
use stdClass;

/**
 * The albums above a list of albums, read together when the first path is
 * shown instead of one query per level and album. Only gives each album its
 * `parent` (the same one the relation would load, trash left out); the path
 * itself comes from Album::path(), which still climbs on its own from there.
 *
 * `parent_id` decides what the parent is. The tree path, which can be out of
 * date, only says which albums to read in one go: what it misses is read level
 * by level, still for the whole list.
 */
final class AlbumPaths
{
    /** Changes with every change to an album in the same request, so a renamed or moved one is read again. */
    public const MEMO = 'album-paths:';

    /** @var array<int, Album|null> null: no such album, or in the trash */
    private array $ancestors = [];

    private ?stdClass $version = null;

    /** @param  array<int, Album>  $albums */
    public function __construct(private array $albums) {}

    /**
     * Shows the paths of these albums with one reading of the albums above.
     *
     * @param  iterable<mixed>  $albums
     */
    public static function share(iterable $albums): void
    {
        $list = [];

        foreach ($albums as $album) {
            if ($album instanceof Album) {
                $list[] = $album;
            }
        }

        $paths = new self($list);

        foreach ($list as $album) {
            $album->sharePaths($paths);
        }
    }

    /** Gives $album the parents its path shows; parents it already has stay. */
    public function connect(Album $album): void
    {
        $this->forgetWhenChanged();

        for ($title = 1; $title < Album::PATH_TITLES && $album !== null; $title++) {
            if (! $album->relationLoaded('parent')) {
                $parentId = (int) $album->parent_id;

                if ($parentId < 1) {
                    return;
                }

                if (! array_key_exists($parentId, $this->ancestors)) {
                    $this->read($album);
                }

                $album->setRelation('parent', $this->ancestors[$parentId]);
            }

            $album = $album->parent;
        }
    }

    /** Reads everything above the listed albums and $album that a path can show. */
    private function read(Album $album): void
    {
        $level = [...$this->albums, $album];

        for ($above = Album::PATH_TITLES - 1; $above > 0 && $level !== []; $above--) {
            $missing = [];

            foreach ($level as $child) {
                if (! $child->relationLoaded('parent')) {
                    $hints = array_slice(Album::idsInTreePath($child->getAttributes()['tree_path'] ?? null), 0, -1);

                    foreach ([(int) $child->parent_id, ...array_slice($hints, -$above)] as $id) {
                        if ($id > 0 && ! array_key_exists($id, $this->ancestors)) {
                            $missing[$id] = $id;
                        }
                    }
                }
            }

            if ($missing !== []) {
                $found = Album::query()->whereIntegerInRaw('id', $missing)->get()->keyBy('id');

                foreach ($missing as $id) {
                    $this->ancestors[$id] = $found->get($id);
                }
            }

            $parents = [];

            foreach ($level as $child) {
                $parent = $child->relationLoaded('parent') ? $child->parent : $this->ancestors[(int) $child->parent_id] ?? null;

                if ($parent !== null) {
                    $parents[spl_object_id($parent)] = $parent;
                }
            }

            $level = $parents;
        }
    }

    private function forgetWhenChanged(): void
    {
        $version = RequestMemo::instance()->remember(self::MEMO, fn () => new stdClass);

        if ($version !== $this->version) {
            $this->ancestors = [];
            $this->version = $version;
        }
    }

    /**
     * An album that is stored (session, queue) does not bring its list along.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return [];
    }

    /** @param  array<string, mixed>  $data */
    public function __unserialize(array $data): void
    {
        $this->albums = [];
    }
}
