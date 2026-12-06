<?php

use App\Models\Album;
use App\Models\Photo;
use App\Support\AlbumCollaboration;
use Illuminate\Support\Facades\DB;

/*
 * Album::path() is "Summer camp › Day 3": the titles of the albums above, up to
 * six in all. Lists read the albums above all of theirs together. climbedPath()
 * says what each path has to be.
 */
it('shows the same paths in a list as climbing from each album', function (Closure $change) {
    $chain = albumChain(9);
    $other = albumChain(3);
    $sibling = Album::factory()->create(['title' => 'Sibling', 'parent_id' => $chain[4]->id]);
    $top = Album::factory()->create(['title' => 'On its own']);
    $change($chain, $other, $sibling, $top);

    $albums = photoInEveryAlbum()->containingAlbums();

    expect($albums)->not->toBeEmpty()
        ->and($albums->map(fn (Album $album) => $album->path())->all())->toBe($albums->map(climbedPath(...))->all());
})->with([
    'nothing special' => function () {},
    'an album in the trash with the albums inside it' => fn (array $chain) => $chain[3]->delete(),
    'an album restored while the one above stays in the trash' => function (array $chain) {
        $chain[2]->delete();
        $chain[3]->fresh()->restore();
    },
    'only an album in the middle in the trash' => fn (array $chain) => DB::table('albums')->where('id', $chain[4]->id)->update(['deleted_at' => now()]),
    'a moved album' => fn (array $chain, array $other) => $chain[3]->update(['parent_id' => $other[2]->id]),
    'a move without a new tree path' => fn (array $chain, array $other) => DB::table('albums')->where('id', $chain[3]->id)->update(['parent_id' => $other[2]->id]),
    'albums without a tree path' => fn () => DB::table('albums')->update(['tree_path' => null]),
    'some albums without a tree path' => fn (array $chain) => DB::table('albums')->whereIn('id', [$chain[5]->id, $chain[8]->id])->update(['tree_path' => null]),
    'tree paths that make no sense' => fn () => DB::table('albums')->update(['tree_path' => 'x/0/9999999999999999999999/']),
    'the tree path of another album' => fn (array $chain, array $other) => DB::table('albums')->whereIn('id', array_column($chain, 'id'))->update(['tree_path' => $other[2]->fresh()->tree_path]),
    'a top-level album whose tree path names a parent' => fn (array $chain) => DB::table('albums')->where('id', $chain[5]->id)->update(['parent_id' => null]),
    'a permanently deleted album above' => fn (array $chain) => $chain[3]->forceDelete(),
    'albums inside each other' => fn (array $chain) => DB::table('albums')->where('id', $chain[0]->id)->update(['parent_id' => $chain[2]->id]),
    'an album inside itself' => fn (array $chain) => DB::table('albums')->where('id', $chain[0]->id)->update(['parent_id' => $chain[0]->id]),
    'titles that look like separators' => fn (array $chain) => $chain[4]->update(['title' => 'A/B › 0012/']),
    'titles without letters' => fn (array $chain) => $chain[4]->update(['title' => '夏のキャンプ']),
]);

it('shows at most six titles, nearest albums first', function () {
    [,, $third,,, $sixth, $seventh, $eighth] = albumChain(8);

    expect($third->fresh()->path())->toBe('Level 1 › Level 2 › Level 3')
        ->and($sixth->fresh()->path())->toBe('Level 1 › Level 2 › Level 3 › Level 4 › Level 5 › Level 6')
        ->and($seventh->fresh()->path())->toBe('Level 2 › Level 3 › Level 4 › Level 5 › Level 6 › Level 7')
        ->and($eighth->fresh()->path())->toBe('Level 3 › Level 4 › Level 5 › Level 6 › Level 7 › Level 8');
});

it('ends the path below an album in the trash, but not at the album itself', function () {
    [, $second, $third, $fourth] = albumChain(4);
    $second->delete();
    $fourth->fresh()->restore();

    expect($fourth->fresh()->path())->toBe('Level 4')
        ->and($second->fresh()->path())->toBe('Level 1 › Level 2');

    $third->fresh()->restore();
    expect($fourth->fresh()->path())->toBe('Level 3 › Level 4');
});

it('follows changes to other albums made in the same request', function (Closure $change) {
    $chain = albumChain(4);
    $other = Album::factory()->create(['title' => 'Other']);
    $albums = photoInEveryAlbum()->containingAlbums()->keyBy('id');

    expect($albums[$chain[2]->id]->path())->toBe('Level 1 › Level 2 › Level 3');
    $change($chain, $other);

    expect($albums[$chain[3]->id]->path())->toBe(climbedPath($chain[3]))
        ->and($chain[3]->fresh()->path())->toBe(climbedPath($chain[3]));
})->with([
    'renamed' => fn (array $chain) => $chain[0]->update(['title' => 'New name']),
    'moved' => fn (array $chain, Album $other) => $chain[1]->update(['parent_id' => $other->id]),
    'moved to the top' => fn (array $chain) => $chain[2]->update(['parent_id' => null]),
    'moved to the trash' => fn (array $chain) => $chain[0]->delete(),
    'deleted permanently' => fn (array $chain) => $chain[1]->forceDelete(),
    'created above' => fn (array $chain) => $chain[0]->update(['parent_id' => Album::factory()->create(['title' => 'Level 0'])->id]),
]);

it('follows a change that is rolled back', function () {
    $chain = albumChain(3);
    $albums = photoInEveryAlbum()->containingAlbums()->keyBy('id');

    DB::beginTransaction();
    $chain[0]->update(['title' => 'Never saved']);
    expect($albums[$chain[1]->id]->path())->toBe('Never saved › Level 2');
    DB::rollBack();

    expect($albums[$chain[2]->id]->path())->toBe('Level 1 › Level 2 › Level 3');
});

it('follows an album brought back from the trash', function () {
    $chain = albumChain(3);
    $chain[0]->delete();
    $albums = photoInEveryAlbum()->containingAlbums()->keyBy('id');
    $albums[$chain[1]->id]->path();

    $chain[0]->restore();

    expect($albums[$chain[2]->id]->path())->toBe('Level 1 › Level 2 › Level 3');
});

it('keeps parents that are already loaded', function () {
    $chain = albumChain(4);
    $inMemory = (new Album)->forceFill(['title' => 'In memory', 'parent_id' => $chain[0]->id]);
    $albums = photoInEveryAlbum()->containingAlbums()->keyBy('id');

    $albums[$chain[3]->id]->setRelation('parent', $inMemory);
    $albums[$chain[2]->id]->setRelation('parent', null);

    expect($albums[$chain[3]->id]->path())->toBe('Level 1 › In memory › Level 4')
        ->and($albums[$chain[2]->id]->path())->toBe('Level 3')
        ->and($albums[$chain[1]->id]->path())->toBe('Level 1 › Level 2');
});

it('loads the parents it shows, for whoever reads them next', function () {
    $chain = albumChain(3);
    $album = $chain[2]->fresh();
    $album->path();

    expect($album->relationLoaded('parent'))->toBeTrue()
        ->and($album->parent->is($chain[1]))->toBeTrue()
        ->and($album->parent->getAttributes())->toBe($chain[1]->fresh()->getAttributes())
        ->and($album->parent->parent->is($chain[0]))->toBeTrue();
});

it('works for albums that are not saved, not saved yet or only partly read', function () {
    [, $second, $third] = albumChain(3);
    $listed = photoInEveryAlbum()->containingAlbums()->firstWhere('id', $third->id);
    $listed->parent_id = null;
    $moving = Album::find($third->id);
    $moving->parent_id = Album::factory()->create(['title' => 'Other'])->id;

    expect((new Album(['title' => 'New', 'parent_id' => $second->id]))->path())->toBe('Level 1 › Level 2 › New')
        ->and((new Album(['title' => 'New', 'parent_id' => 999999]))->path())->toBe('New')
        ->and((new Album(['title' => 'New']))->path())->toBe('New')
        ->and((new Album)->path())->toBe('')
        ->and($listed->path())->toBe('Level 3')
        ->and($moving->path())->toBe('Other › Level 3')
        ->and(Album::select('id', 'title')->find($third->id)->path())->toBe('Level 3')
        ->and(Album::select('id', 'title', 'parent_id')->find($third->id)->path())->toBe('Level 1 › Level 2 › Level 3');
});

it('is the same for a listed album that was copied, stored or changed since', function () {
    $chain = albumChain(3);
    $other = Album::factory()->create(['title' => 'Other']);
    $listed = fn (): Album => photoInEveryAlbum()->containingAlbums()->firstWhere('id', $chain[2]->id);
    $moved = $listed();
    $moved->parent_id = $other->id;

    expect((clone $listed())->path())->toBe('Level 1 › Level 2 › Level 3')
        ->and(unserialize(serialize($listed()))->path())->toBe('Level 1 › Level 2 › Level 3')
        ->and($listed()->replicate()->path())->toBe('Level 1 › Level 2 › Level 3')
        ->and($moved->path())->toBe('Other › Level 3');
});

it('names the owner album of a photo first, then its collections', function () {
    [$first, $second] = albumChain(2);
    $photo = Photo::factory()->inAlbum($second)->create();
    $photo->collections()->attach($first);

    expect($photo->fresh()->albumPaths())->toBe($photo->fresh()->containingAlbums()->map(climbedPath(...))->all())
        ->and($photo->fresh()->albumPaths())->toBe(['Level 1 › Level 2', 'Level 1']);
});

it('reads the albums above a list in one go, however many albums and however deep', function () {
    [, $second] = albumChain(2);
    $paths = fn (Photo $photo): int => countQueries(fn () => $photo->containingAlbums()->map(fn (Album $album) => $album->path()));
    $photo = Photo::factory()->inAlbum($second)->create();

    expect(countQueries(fn () => Album::find($second->id)->path()))->toBe(2)
        ->and($paths($photo->fresh()))->toBe(2);

    $deep = collect(range(1, 5))->map(fn () => albumChain(9))->last()[8];

    expect(countQueries(fn () => Album::find($deep->id)->path()))->toBe(2)
        ->and($paths(photoInEveryAlbum()))->toBe(2);
});

it('reads level by level for the whole list where the tree paths cannot help', function () {
    collect(range(1, 5))->each(fn () => albumChain(9));
    DB::table('albums')->update(['tree_path' => null]);
    $photo = photoInEveryAlbum();

    // The albums, then at most one level after the other.
    expect(countQueries(fn () => $photo->containingAlbums()->map(fn (Album $album) => $album->path())))->toBeLessThanOrEqual(6);
});

it('names the albums above an album by their parents, whatever the tree path says', function (Closure $change) {
    $chain = albumChain(6);
    $other = albumChain(3);
    $change($chain, $other);

    foreach (Album::withTrashed()->get() as $album) {
        // Climbing one parent at a time, to the top or to an album that was already there.
        $expected = [$album->id];
        $parentId = $album->parent_id;

        while ($parentId !== null && ! in_array($parentId, $expected, true)) {
            $expected[] = $parentId;
            $parentId = DB::table('albums')->where('id', $parentId)->value('parent_id');
        }

        expect(AlbumCollaboration::selfAndAncestorIds($album))->toBe($expected);
    }
})->with([
    'nothing special' => function () {},
    'albums in the trash' => fn (array $chain) => $chain[2]->delete(),
    'albums in the trash without a tree path' => function (array $chain) {
        $chain[2]->delete();
        DB::table('albums')->update(['tree_path' => null]);
    },
    'a move without a new tree path' => fn (array $chain, array $other) => DB::table('albums')->where('id', $chain[3]->id)->update(['parent_id' => $other[2]->id]),
    'albums without a tree path' => fn () => DB::table('albums')->update(['tree_path' => null]),
    'tree paths that make no sense' => fn () => DB::table('albums')->update(['tree_path' => 'x/0/9999999999999999999999/']),
    'the tree path of another album' => fn (array $chain, array $other) => DB::table('albums')->whereIn('id', array_column($chain, 'id'))->update(['tree_path' => $other[2]->fresh()->tree_path]),
    'a top-level album whose tree path names a parent' => fn (array $chain) => DB::table('albums')->where('id', $chain[4]->id)->update(['parent_id' => null]),
    'albums inside each other' => fn (array $chain) => DB::table('albums')->where('id', $chain[0]->id)->update(['parent_id' => $chain[2]->id]),
    'an album inside itself' => fn (array $chain) => DB::table('albums')->where('id', $chain[0]->id)->update(['parent_id' => $chain[0]->id]),
]);

it('names the albums above an album that is not saved yet or only partly read', function () {
    [$top, $middle, $deep] = albumChain(3);

    expect(AlbumCollaboration::selfAndAncestorIds(Album::query()->select(['id', 'parent_id'])->find($deep->id)))->toBe([$deep->id, $middle->id, $top->id])
        ->and(AlbumCollaboration::selfAndAncestorIds(new Album(['parent_id' => $middle->id])))->toBe([null, $middle->id, $top->id]);
});

it('reads the albums above an album in one go, however deep it is', function (int $levels, int $queries) {
    $album = last(albumChain($levels))->fresh();

    expect(countQueries(fn () => AlbumCollaboration::selfAndAncestorIds($album)))->toBe($queries);
})->with([[1, 0], [2, 1], [4, 1], [9, 1]]);

it('reads albums in the trash along with the others', function () {
    $chain = albumChain(4);
    $chain[1]->delete();

    expect(countQueries(fn () => AlbumCollaboration::selfAndAncestorIds(Album::withTrashed()->find($chain[3]->id))))->toBe(2);
});
