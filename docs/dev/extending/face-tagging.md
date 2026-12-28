---
order: 50
---

# Face tagging plugin

`plugins/face-tagging` finds faces in the browser, groups them into people and writes their names as photo tags. What administrators see is described in the [user guide](../../user/administration/face-tagging.md).

## Why detection runs in the browser

OpenGallery has to run on plain shared PHP hosting: no Node at runtime and no required queue worker. So a web worker on the Faces page does the detection, and PHP only stores results and compares descriptors. Photos are not sent to any other server.

## Layout

| Path | Contents |
| --- | --- |
| `src/FaceTagging.php` | Settings, who may use it (`allows()`), library scope (`photosFor()`, `facesFor()`, `personasFor()`), asset list, `setUp()` / `removeData()` |
| `src/Scanner.php` | Waiting list and storing scan results |
| `src/Matcher.php`, `src/Embedding.php` | Comparing descriptors |
| `src/FaceLibrary.php` | Everything people do with faces and persons, each method for an actor, plus the audit trail |
| `src/PersonaTags.php` | Keeps photo tags in line with the faces |
| `src/ImagesOfYou.php` | Photos of the people linked to an account, as that account may see them |
| `src/Filament` | The Faces page (`/admin/faces`) and the settings page |
| `src/Http` | Asset, scan and "Images of you" controllers |
| `src/Models` | `Persona`, `Face` |
| `resources/js/worker.js` | The scanning web worker |
| `resources/human` | The bundled library, models and license |
| `routes`, `database/migrations`, `resources/views`, `lang`, `tests` | As usual |

The service provider adds the Faces page with `Panel::configureUsing()`, pins the "Images of you" tile through [PinnedTiles](plugins.md#pinned-tiles-on-my-albums) and listens to `User::deleting`. Settings are stored in `plugin.face-tagging`: `roles`, `groups`, `scope` (`per_user` or `global`), `match` (percent, clamped to 30-95, default 60) and `confidence` (clamped to 20-95, default 50).

## Faces page UI

- The face grid is `App\Filament\Tables\MediaGrid` with the plugin's own tile (`face-tile`) and crop (`face`) views.
- Unnamed faces have no toolbar bulk actions, so no selection. Their tile buttons call `mountAction()` for the page actions `nameFace` and `ignoreFace` (`Faces`), which resolve only an unnamed face in the actor's library; a stale tile does nothing.
- A person's faces are selectable and handled by the "Actions" bulk actions (move, remove from the person, ignore).
- The Unnamed / People switch is the `tab-switch` view. The service provider puts it into the toolbar with a `TablesRenderHook::TOOLBAR_END` render hook scoped to `Faces`, and it calls `Faces::setTab()`, so the page is not reloaded.
- The few extra styles are a `<style>` block in `faces.blade.php`. They depend on core admin classes (`og-pick`, `og-pick-open`, `og-segmented`, `og-uploader-bar`) and on Filament's toolbar markup, and on the admin tokens `--og-photo-mat`, `--og-selected-photo-scale`, `--og-radius-photo`, `--og-mark` and `--og-on-mark` (see [Admin-only tokens](themes.md#admin-only-tokens)): the face crop follows the mat, the selected scale and the photo corners of the theme. Check the page when those change.

## Data flow

```mermaid
flowchart TD
    A[Upload] --> B[Waiting: photo has a preview and no row in face_tagging_scans]
    B --> C[GET face-tagging/scan: up to 5 preview URLs]
    C --> D[Web worker on the Faces page: detection and descriptors]
    D --> E["POST face-tagging/scan/{photo}"]
    E --> F[Scanner::store]
    F --> G[Matcher]
    G --> H[PersonaTags]
    H --> I[Photo tags and search]
    F --> J[Images of you, through persona links]
```

## Database

All five tables belong to the plugin; no core table is changed.

| Table | Contents |
| --- | --- |
| `face_tagging_personas` | `owner_id`, `user_id` (linked account), both nulled when the account goes; `name`; `label` (the tag) and unique `label_key` |
| `face_tagging_faces` | `photo_id` and `persona_id` (both cascade); box `x`, `y`, `width`, `height` in pixels of the scanned preview, `image_width`, `image_height`, `score`; `embedding` (base64 of 1024 L2-normalised little-endian float32, null once dismissed); `confirmed`, `locked`, `dismissed` |
| `face_tagging_scans` | `photo_id` (primary key), `faces`, `error` |
| `face_tagging_tag_links` | `photo_id`, `persona_id`, `tag`: the tags the plugin added, the only ones it ever removes |
| `face_tagging_audit` | `actor_id`, `action`, `details`, `created_at` |

The provider calls `loadMigrationsFrom()`, so installs and updates (`gallery:install`) migrate these tables while the plugin is on. Turning it on does not migrate; the **Set up database** button calls `FaceTagging::setUp()`. `isSetUp()` checks for `face_tagging_audit`, and until it exists only the settings page does anything.

## Access rules

- `FaceTagging::allows()`: the user `opensAdmin()` and has `Permission::ManagePlugins` or one of the configured roles or groups.
- Library scope: with `per_user`, faces on the user's own uploads and personas with their `owner_id`; with `global`, faces on `Photo::visibleTo()` photos and all personas.
- Scan endpoints: 403 without access or before set-up, 404 for a photo outside the library, 422 for invalid data. Guests are stopped by `auth`.
- `FaceLibrary` methods abort with 403 without access, for a persona outside the library, or when none of the given faces is in it.
- `/admin/faces?person=` returns 404 for a persona outside the library. `/images-of-you` returns 404 for an account without a linked persona and lists only photos that account may see.
- A photo gets a tag only if the actor may `update` it. Renames, merges and removals of tags the plugin added before do not ask again.
- Known limit: `Photo::visibleTo()` (the media library's scope) is wider than what `MediaController` serves, for example for password-protected albums or albums in the trash. Scanning allows for this (see [Scanning](#scanning)), but in the shared library a face someone else scanned can be listed with a blank preview, and the photo's title, for a person who cannot open the photo.

## Scanning

- The waiting list is the database (`Scanner::pending()`), so scanning can stop and resume at any time. The worker takes batches of 5 until the list is empty, then ends. No server worker or queue is involved in detection; the preview conversion has to exist first.
- In the shared library `Scanner::onlyLoadable()` narrows the waiting list to the user's own uploads and photos in albums not in the trash: all of them with `Permission::ViewAnyAlbum`, otherwise listable ones (without collaborator roles) that have no password. Other photos stay waiting for someone who can load them instead of being recorded as failed.
- A failure on one photo is posted as `error` and stored in `face_tagging_scans`, so the list moves on. "Scan all photos again" (`Scanner::rescanAll()`) empties that table.
- Storing is idempotent: a detection overlapping a known face (intersection over union above 0.5, relative to image size) updates that row and keeps its person or dismissal. Faces no longer found are deleted only if they are unnamed, not locked and not dismissed. At most 50 faces per photo.
- Only confirmed faces (named or moved by a person), the 10 newest per persona, are compared against, so automatic matches do not spread. Naming faces also pulls in similar unnamed faces that are not locked. Locked faces ("Not this person") are never assigned automatically.

## Model assets

The library and models are in `plugins/face-tagging/resources/human` (about 11 MB) and ship with releases. Only the files listed in `FaceTagging::ASSETS` are served, by the route `face-tagging.asset` (`face-tagging/assets/{version}/{file}`, middleware group `static`, no session or login). The address holds `LIBRARY_VERSION` and the modification time of `worker.js`, and responses are `Cache-Control: public, max-age=31536000, immutable`. The version segment only busts caches; it is not checked.

The first run in a browser downloads these files:

| File | Bytes |
| --- | --- |
| `worker.js` | 4,292 |
| `human.esm.js` (library with TensorFlow.js) | 2,067,875 |
| `models/blazeface.json` + `.bin` (detector) | 79,038 + 538,928 |
| `models/facemesh.json` + `.bin` | 95,845 + 1,477,958 |
| `models/faceres.json` + `.bin` (descriptor) | 71,432 + 6,978,814 |

### Detection profile

`settings()` in `resources/js/worker.js` configures `human`: detector with rotation (`minConfidence` and `maxDetected` from the server), mesh and description on; iris, emotion, antispoof, liveness, body, hand, object, gesture and segmentation off; `filter` off and `cacheSensitivity: 0`. The age and gender estimates that come with the descriptor are not sent. The backend is WebGL, then CPU. WASM is deliberately not used because it would load files from another server.

### Upgrading the library

The bundled release is `@vladmandic/human` 3.3.6, taken from the npm tarball with this sha512 (base64):

```text
Nr5mPfq1gQ+uKeXY5uM3Fj8UxvF5CEh2s6txM5wRThqaW0mF9huooOuZSrT8hhGho0hGaXLFdAwfD/2+teCv6A==
```

1. Replace the files in `resources/human` with those of the new release (keep its `LICENSE` current, and update `FaceTagging::ASSETS` if file names change).
2. Bump `FaceTagging::LIBRARY_VERSION`.
3. Update the version in `THIRD_PARTY_NOTICES.md` in the repository root, and the version and tarball sha512 in this section.
4. If the descriptor model changed, choose **Scan all photos again** (`Scanner::rescanAll()`): old and new descriptors cannot be compared, and confirmed faces serve as references. The rescan replaces the descriptors of faces found again at the same place; faces not found again keep their old one.

## Measurements

Apple M3 with 16 GB, headless Chromium, 16 photos of about 400 to 2700 px with 17 faces, all found:

| | WebGL | CPU |
| --- | --- | --- |
| Time per photo | about 0.12-0.27 s (first photo up to about 6.7 s cold) | about 1.8 s |
| Peak memory of all browser processes | about 680 MB | about 550 MB (about 460 MB for a single photo) |

Descriptors were identical between the two backends.

### Default strictness

Cosine similarity of L2-normalised descriptors, from about 20 public portraits:

- Same person: 0.973, 0.970, 0.913, 0.768, 0.649, 0.635, 0.619, 0.614, 0.585
- Highest between different people: 0.555, 0.549, 0.547, 0.527 (lowest 0.244)

The default of 0.60 lies above every different-person value and misses the weakest same-person pair. The sample is small, so treat it as a starting point.

## Known limits

- Server-side matching compares descriptors one by one in PHP; its time and memory for very large libraries have not been measured.
- "Images of you" loads every photo of the linked people on each request, including the tile on My albums.
- Verified only in headless Chromium; Firefox and Safari have not been tested.
- The Unnamed / People switch, the tile buttons and tile selection have server-side tests and static screenshots in headless Chromium, not a click-through against a running app.
- Tests have run on SQLite, and the plugin's tests on MySQL 8.4. Not tested on MariaDB.
- The browser scanner (`worker.js` and the Faces page script) has no automated test. The PHP side is covered by `plugins/face-tagging/tests` (see [Testing](../contributing/testing.md#plugin-tests)).

## Rollback

Turning the plugin off keeps its data. While it is off, its `User::deleting` listener does not run, so deleting an account leaves its personas (with `owner_id` null) and faces behind. "Remove face data" rolls back the plugin's migrations, dropping its five tables, optionally removing the tags it added first. While the plugin stays on, the next migration run creates the empty tables again.
