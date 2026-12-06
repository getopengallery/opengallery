<?php

namespace Plugins\FaceTagging\Http;

use App\Http\Controllers\AlbumController;
use App\Http\Controllers\Controller;
use App\Models\Photo;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Plugins\FaceTagging\ImagesOfYou;

class ImagesOfYouController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless(ImagesOfYou::isLinked($request->user()), 404);

        $ids = ImagesOfYou::ids($request->user());
        $page = Paginator::resolveCurrentPage();
        $pageIds = array_slice($ids, ($page - 1) * AlbumController::PHOTOS_PER_PAGE, AlbumController::PHOTOS_PER_PAGE);

        $photos = $pageIds === [] ? new Collection : Photo::query()
            ->with(['media', 'album', 'collections'])
            ->whereKey($pageIds)
            ->get()
            ->sortBy(fn (Photo $photo): int => array_search($photo->id, $pageIds, true))
            ->values();

        return view('face-tagging::images-of-you', [
            'photos' => new LengthAwarePaginator($photos, count($ids), AlbumController::PHOTOS_PER_PAGE, $page, ['path' => Paginator::resolveCurrentPath()]),
        ]);
    }
}
