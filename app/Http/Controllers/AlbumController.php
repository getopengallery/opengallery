<?php

namespace App\Http\Controllers;

use App\Enums\AlbumKind;
use App\Extensions\PinnedTiles;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Tag;
use App\Support\ActivityLog;
use App\Support\AlbumAccess;
use App\Support\AlbumCollaboration;
use App\Support\AlbumGuests;
use App\Support\AlbumPreviewImage;
use App\Support\AlbumSearch;
use App\Support\Favorites;
use App\Support\PageMeta;
use App\Support\PhotoFileResponse;
use App\Support\PhotoGridItems;
use App\Support\PhotoLocation;
use App\Support\PhotoZip;
use App\Support\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Spatie\MediaLibrary\Support\MediaStream;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AlbumController extends Controller
{
    /** Photos per page on an album's page (and per batch the lightbox loads). */
    public const PHOTOS_PER_PAGE = 60;

    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->user() && ! SiteSettings::publicAlbumsEnabled()) {
            return SiteSettings::guestHome() === 'login'
                ? redirect()->route('login')
                : view('landing');
        }

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        if ($search !== '') {
            $results = new AlbumSearch($request->user(), $search);
            $found = $results->albums();
            [$collections, $albums] = $found->getCollection()->partition(fn (Album $album): bool => $album->isCollection());

            return view('albums.index', [
                'albums' => $found->setCollection($albums->values()),
                'collections' => $collections->values(),
                'photos' => $results->photos(),
                'search' => $search,
            ]);
        }

        [$tags, $tag, $tagged] = $this->homeTags($request);

        $listed = fn (AlbumKind $kind) => Album::query()->onHome($request->user(), $kind)
            ->when($tag, fn ($query) => $query->whereIntegerInRaw('albums.id', $tagged));

        return view('albums.index', [
            'albums' => $listed(AlbumKind::Album)->with('coverPhoto.media')->withPhotoCount()->paginate(24)->withQueryString(),
            'collections' => $listed(AlbumKind::Collection)->with('coverPhoto.media')->withPhotoCount()->paginate(24, pageName: 'collections')->withQueryString(),
            // Every listed album's photos, not only this page's (collections show photos that already sit in albums).
            'photoTotal' => (int) DB::query()->fromSub($listed(AlbumKind::Album)->withPhotoCount()->reorder(), 'listed')->sum('photos_count'),
            'tags' => $tags,
            'tag' => $tag,
            'search' => '',
        ]);
    }

    /** Every collection the home page lists, on pages of their own ("See all" next to Collections). */
    public function collections(Request $request): View|RedirectResponse
    {
        abort_unless(SiteSettings::collectionsEnabled(), 404);

        if (! $request->user() && ! SiteSettings::publicAlbumsEnabled()) {
            return redirect()->route('home');
        }

        return view('albums.collections', [
            'collections' => Album::query()->onHome($request->user(), AlbumKind::Collection)
                ->with('coverPhoto.media')->withPhotoCount()->paginate(24)->withQueryString(),
        ]);
    }

    /**
     * The tags of the albums and collections on the home page, the one chosen
     * with ?tag= (ignored when unknown or tagging is off) and the IDs it keeps.
     * A tag is part of an album's content, so, as in search, an album behind a
     * password the visitor has not entered adds no tag and is never matched.
     *
     * @return array{0: Collection<int, Tag>, 1: ?Tag, 2: list<int>}
     */
    private function homeTags(Request $request): array
    {
        if (! SiteSettings::taggingEnabled()) {
            return [collect(), null, []];
        }

        $user = $request->user();
        // shortcut: loads every home album to check passwords; fine for hundreds, move the check into SQL for thousands.
        $openIds = collect(AlbumKind::cases())
            ->flatMap(fn (AlbumKind $kind) => Album::query()->onHome($user, $kind)->get())
            ->filter(fn (Album $album) => AlbumSearch::canOpen($album, $user))
            ->map(fn (Album $album) => $album->id)
            ->values()
            ->all();

        $tags = Tag::query()
            ->whereHas('albums', fn ($albums) => $albums->whereIntegerInRaw('albums.id', $openIds))
            ->orderBy('name')
            ->get();

        $wanted = is_string($request->query('tag')) ? Tag::normalize($request->query('tag')) : '';
        $tag = $wanted === '' ? null : $tags->firstWhere('normalized', $wanted);

        $tagged = $tag
            ? $tag->albums()->whereIntegerInRaw('albums.id', $openIds)->pluck('albums.id')->all()
            : [];

        return [$tags, $tag, $tagged];
    }

    /** Albums the user owns, and albums shared with them or that they work on as a collaborator. */
    public function mine(Request $request): View
    {
        $user = $request->user();
        $query = fn () => Album::query()->with('coverPhoto.media')->withPhotoCount()->latest('updated_at');

        $ownedBy = fn (AlbumKind $kind, string $page) => $query()->whereBelongsTo($user, 'owner')->where('albums.kind', $kind->value)
            ->where(fn ($notInbox) => $notInbox->whereNull('system_album')->orWhere('system_album', '!=', Album::INBOX))
            ->paginate(24, pageName: $page)->withQueryString();
        // "Unsorted uploads" is pinned next to Favorites instead, and only while it holds photos.
        $inbox = $query()->whereBelongsTo($user, 'owner')->where('system_album', Album::INBOX)->first();
        $sharedWith = fn (AlbumKind $kind, string $page) => $query()
            ->where('albums.kind', $kind->value)
            ->where(fn ($notOwn) => $notOwn->whereNull('owner_id')->orWhere('owner_id', '!=', $user->id))
            ->where(fn ($q) => $q
                ->whereHas('sharedUsers', fn ($u) => $u->whereKey($user->id))
                ->orWhereHas('sharedGroups.users', fn ($u) => $u->whereKey($user->id))
                ->orWhereIntegerInRaw('albums.id', AlbumCollaboration::albumIdsFor($user)))
            ->paginate(24, pageName: $page)->withQueryString();

        // Their private Favorites, once they liked a photo they can still see.
        $favorites = Favorites::enabledFor($user) ? Favorites::page($user, 1) : null;

        return view('albums.mine', [
            'own' => $ownedBy(AlbumKind::Album, 'own'),
            'ownCollections' => $ownedBy(AlbumKind::Collection, 'own-collections'),
            'shared' => $sharedWith(AlbumKind::Album, 'shared'),
            'sharedCollections' => $sharedWith(AlbumKind::Collection, 'shared-collections'),
            'favorites' => $favorites?->total() ? $favorites : null,
            'inbox' => $inbox?->photos_count ? $inbox : null,
            'tiles' => app(PinnedTiles::class)->for($user),
        ]);
    }

    public function show(Request $request, Album $album, ?string $shareToken = null): View|Response
    {
        if (AlbumAccess::requiresPassword($request->user(), $album)) {
            return response()->view('albums.password', ['album' => $album, 'meta' => PageMeta::protectedAlbum($album, $shareToken)], 401);
        }

        if (! AlbumAccess::canView($request->user(), $album)) {
            // Guests never learn that the album exists; members get a page that explains what to do.
            abort_unless($request->user(), 404);

            return response()->view('albums.forbidden', status: 403);
        }

        ActivityLog::albumView($album, $request);

        $album->load(['owner', 'parent']);

        // Unlisted ones inside it are listed too once their share link was opened in this session.
        $unlocked = $album->children()->whereIn('albums.id', AlbumAccess::unlockedIds())->get()
            ->filter(fn (Album $child) => AlbumAccess::canView($request->user(), $child))->modelKeys();
        $inside = fn (AlbumKind $kind, string $page) => $album->children()
            ->where(fn ($query) => $query->listableFor($request->user())->orWhereIn('albums.id', $unlocked))
            ->where('albums.kind', $kind->value)
            ->orderBy('albums.id')
            ->withPhotoCount()->with('coverPhoto.media')->paginate(24, pageName: $page)->withQueryString();
        $children = $inside(AlbumKind::Album, 'albums');
        $collectionChildren = $inside(AlbumKind::Collection, 'collections');
        $photos = $album->photos()->with('media')->paginate(self::PHOTOS_PER_PAGE)->withQueryString();

        $meta = PageMeta::album($album, $photos->total(), $shareToken);

        // Only looked up when the theme's album-next block asks for it (core shows nothing there).
        $next = fn (): ?Album => $this->nextAlbum($request, $album);

        return view('albums.show', compact('album', 'children', 'collectionChildren', 'photos', 'meta', 'next'));
    }

    /**
     * The album after this one in the list it sits in (the home page, or its
     * parent's page), with the same filters and order, or null at the end or
     * when the album is not in that list (opened through a share link).
     */
    private function nextAlbum(Request $request, Album $album): ?Album
    {
        $user = $request->user();

        if ($album->parent) {
            $unlocked = $album->parent->children()->whereIn('albums.id', AlbumAccess::unlockedIds())->get()
                ->filter(fn (Album $child) => AlbumAccess::canView($user, $child))->modelKeys();
            $siblings = $album->parent->children()
                ->where(fn ($query) => $query->listableFor($user)->orWhereIn('albums.id', $unlocked))
                ->where('albums.kind', $album->kind->value)
                ->orderBy('albums.id');
        } else {
            $siblings = Album::query()->onHome($user, $album->kind);
        }

        $ids = $siblings->pluck('albums.id');
        $position = $ids->search($album->id);

        if ($position === false || ! $ids->has($position + 1)) {
            return null;
        }

        return Album::query()->with('coverPhoto.media')->withPhotoCount()->find($ids[$position + 1]);
    }

    /**
     * One page of the album's photos as lightbox items, so the lightbox can
     * go on to the neighbouring page without reloading. Same access as the
     * album's page; not logged as an album view (the visitor is already on it).
     */
    public function photos(Request $request, Album $album): JsonResponse
    {
        abort_unless(AlbumAccess::canView($request->user(), $album), 404);

        $photos = $album->photos()->with('media')->paginate(self::PHOTOS_PER_PAGE)
            ->withPath(route('albums.show', $album));

        return response()->json(['items' => PhotoGridItems::from($photos)->pluck('lightbox')]);
    }

    /**
     * All photos of the album as one zip, while downloads are on (Settings →
     * Photos), for visitors of albums that allow them (and for people who may
     * edit the album).
     */
    public function download(Request $request, Album $album): MediaStream|RedirectResponse
    {
        if (AlbumAccess::requiresPassword($request->user(), $album)) {
            return redirect()->route('albums.show', $album);
        }

        abort_unless(AlbumAccess::canView($request->user(), $album), 404);
        abort_unless(SiteSettings::downloadsEnabled() && ($album->allow_downloads || $request->user()?->can('update', $album)), 404);

        $ids = $album->photos()->pluck('photos.id');
        abort_if($ids->isEmpty(), 404);

        ActivityLog::zipDownload($album, $ids->count(), $request);

        return PhotoZip::make($album->title, PhotoZip::photos($ids), withoutLocation: fn (Photo $photo) => PhotoLocation::isHiddenFrom($request->user(), $photo));
    }

    /** Password form submitted for a password-protected album. */
    public function unlock(Request $request, Album $album): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);

        abort_unless($album->hasPassword(), 404);

        if (! Hash::check($request->input('password'), $album->password)) {
            ActivityLog::albumPasswordFailed($album, $request);

            return back()->withErrors(['password' => __('That password is not right. Check it and try again.')]);
        }

        AlbumAccess::rememberPassword($album);

        return redirect()->route('albums.show', $album);
    }

    /**
     * Personal link of someone without an account the album is shared with by
     * e-mail (AlbumGuests). Sends them a code unless one is still waiting to
     * be entered, then asks for it. Once they entered it, the link opens the album.
     */
    public function guest(Request $request, Album $album, string $token): View|Response|RedirectResponse
    {
        $guest = AlbumGuests::findByToken($album, $token);
        abort_unless($guest, 404);
        $guest->setRelation('album', $album);

        if ($album->accessExpired()) {
            return response()->view('albums.expired', compact('album'), 410);
        }

        if (! AlbumGuests::isActive($guest)) {
            return response()->view('albums.guest-expired', compact('album'), 410);
        }

        if (AlbumAccess::canView($request->user(), $album) || AlbumAccess::requiresPassword($request->user(), $album)) {
            return redirect()->route('albums.show', $album);
        }

        $failed = false;

        if (! AlbumGuests::hasActiveCode($guest)) {
            $failed = ! AlbumGuests::sendCode($guest);
        }

        return response()->view('albums.guest-code', [
            'album' => $album,
            'token' => $token,
            'email' => AlbumGuests::maskedEmail($guest),
            'failed' => $failed,
        ]);
    }

    /** The code form on a guest's link. */
    public function verifyGuest(Request $request, Album $album, string $token): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $guest = AlbumGuests::findByToken($album, $token);
        abort_unless($guest, 404);
        $guest->setRelation('album', $album);
        abort_unless(AlbumGuests::isActive($guest), 404);

        if (! AlbumGuests::hasActiveCode($guest)) {
            return back()->withErrors(['code' => __('This code is no longer valid. Ask for a new one.')]);
        }

        if (! AlbumGuests::verify($guest, preg_replace('/\s+/', '', (string) $request->input('code')))) {
            ActivityLog::albumGuestCodeFailed($album, $request);

            return back()->withErrors(['code' => AlbumGuests::hasActiveCode($guest)
                ? __('That code is not right. Check it and try again.')
                : __('That code is not right, and it can no longer be used. Ask for a new one.')]);
        }

        $request->session()->regenerate();
        AlbumAccess::rememberGuest($guest);

        return redirect()->route('albums.show', $album);
    }

    /** "Send a new code" on a guest's link. */
    public function resendGuestCode(Request $request, Album $album, string $token): RedirectResponse
    {
        $guest = AlbumGuests::findByToken($album, $token);
        abort_unless($guest, 404);
        $guest->setRelation('album', $album);
        abort_unless(AlbumGuests::isActive($guest), 404);

        if (! AlbumGuests::sendCode($guest)) {
            return back()->withErrors(['code' => __('The code could not be sent. Try again later.')]);
        }

        return back()->with('status', __('We sent you a new code.'));
    }

    /**
     * Entry point for unlisted albums: /s/{token}. Unlocks the album for the
     * session and shows it at this address, so the link still works when
     * copied from the address bar, and link previews (fetched without
     * cookies) see the album's title and cover.
     */
    public function shared(Request $request, string $token): View|Response
    {
        $album = Album::where('share_token', $token)->firstOrFail();
        abort_if($album->isSwitchedOff(), 404);

        if ($album->accessExpired()) {
            return response()->view('albums.expired', compact('album'), 410);
        }

        AlbumAccess::unlock($album);

        // Photos an album only referenced before collections existed moved to a companion collection inside it.
        $companion = Album::where('share_token', $token.Album::COMPANION_TOKEN_SUFFIX)->where('parent_id', $album->id)->first();

        if ($companion !== null) {
            AlbumAccess::unlock($companion);
        }

        return $this->show($request, $album, $token);
    }

    /**
     * Link preview image of an unlisted album's share link: the blurred cover
     * with a link badge, or with a lock if the album has a password
     * (AlbumPreviewImage). Apps that build previews fetch it without the
     * session the share link unlocked; holding the link is the key.
     */
    public function sharedCover(Request $request, string $token): SymfonyResponse
    {
        $album = Album::where('share_token', $token)->firstOrFail();
        abort_if($album->isSwitchedOff(), 404);

        abort_if($album->accessExpired(), 404);

        return $this->previewCard($request, $album, AlbumPreviewImage::badgeFor($album) ?? AlbumPreviewImage::LINK);
    }

    /**
     * Link preview image of a password-protected album that guests could
     * open with the password: the cover, blurred beyond recognition, with a
     * lock badge. Nothing for any other album.
     */
    public function protectedCover(Request $request, Album $album): SymfonyResponse
    {
        abort_unless($album->hasPassword() && $album->isVisibleTo(null), 404);

        return $this->previewCard($request, $album, AlbumPreviewImage::LOCK);
    }

    private function previewCard(Request $request, Album $album, string $badge): SymfonyResponse
    {
        $path = AlbumPreviewImage::path($album, $badge);
        abort_unless($path !== null, 404);

        return PhotoFileResponse::make($request, Storage::disk(AlbumPreviewImage::DISK), $path, contentType: AlbumPreviewImage::MIME_TYPE);
    }
}
