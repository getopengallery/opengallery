---
order: 30
---

# Data model

The tables OpenGallery creates, what each column means and how the models relate. The migrations in `database/migrations` are the source of truth; this page explains them.

## Overview

- A **user** owns **albums**, belongs to **groups** and has **roles**.
- An **album** has a parent album, owns many **photos** (`photos.album_id`), is shared with users (`album_user`) and groups (`album_group`), and can have collaborators (`album_collaborators`, `album_group_collaborators`). An album row is either an album or a **collection** (`albums.kind`): a collection owns no photos and shows photos of albums through `collection_photo`.
- A **photo** has one original file and its conversions in the **media** table, belongs to exactly one album (its files are in that album's folder) and can be shown in any number of collections.
- **Tags** are linked to albums (`album_tag`) and photos (`photo_tag`).
- A **license** (`licenses`) can be given to many photos (`photos.license_id`).
- **Pages**, **settings** and **activity events** stand on their own.

## Albums and photos

### `albums` (`App\Models\Album`, soft deletes)

| Column | Meaning |
| --- | --- |
| `kind` | `App\Enums\AlbumKind` value: `album` (default) or `collection`. A collection owns no photos and files and shows photos through `collection_photo`; everything else (visibility, share link, password, guests, collaborators, tags, cover) is the same. An album cannot sit inside a collection, a collection can sit inside an album; the admin forms only offer albums as parent. |
| `parent_id` | Parent album, or null for a top-level album. `App\Support\AlbumDeletion` moves children to the deleted album's parent first; the `nullOnDelete` key is only a safety net. |
| `owner_id` | Owner (`users.id`), nullable. Deleting the user only clears it (`nullOnDelete`); `App\Support\AccountDeletion` decides beforehand what happens to the albums (see [Deleting users](access-model.md#deleting-users)). Albums without an owner are reachable by staff only. |
| `created_by` | Who created the album (`users.id`), nullable, `nullOnDelete`, set on create and not fillable. Lets someone delete a sub-album they created through a collaborator role, because `owner_id` is the parent's owner. |
| `title`, `description` | Shown on the site |
| `place`, `starts_on`, `ends_on` | Optional place (string, 255) and date range (dates) of the photos, written in the album form and in `AlbumSettings::EDITOR_FIELDS`. `ends_on` is empty for a single day and not before `starts_on`. `Album::dateRange()` formats them in the reader's language ("12 August 2025" or "12 August 2025 – 19 August 2025"). |
| `slug` | Unique; used in URLs (`getRouteKeyName()`). Generated from the title plus six random characters on create. |
| `visibility` | `App\Enums\Visibility` value (see [Access model](access-model.md)) |
| `share_token` | 40 characters while the album is unlisted, null otherwise |
| `password` | Hashed album password, or null |
| `access_expires_at` | End of sharing, or null |
| `allow_downloads` | Whether the album's visitors may download the original files (`AlbumAccess::canDownload()`); false by default and for private albums; only effective while `SiteSettings::downloadsEnabled()` is on |
| `tags_apply_to_sub_albums` | Whether the albums below this one, at every level, and their photos get its tags; false by default. Worked out when read, never copied (see [Tags](#tags)). |
| `cover_photo_id` | Chosen cover, or null (the first photo is shown). Set to null when that photo is deleted. |
| `cover_focus` | JSON (cast to array): the spot of the cover to keep in view, `{photo, x, y}` with x and y in percent of the photo as shown upright, or null for the middle. `photo` is the cover it was set for. `Album::coverFocus()` ignores it when `cover_photo_id` is another photo, so a changed cover starts again in the middle. The photo file is never changed. Written by the album form through `App\Support\FocusPoint::forPhoto()`; `cover_focus` is in `AlbumSettings::EDITOR_FIELDS`, so Editors may change it. |
| `sort_order` | Position among its siblings |
| `photo_order` | `App\Enums\PhotoOrder` value; applied in `Album::photos()`. New albums take `SiteSettings::defaultPhotoOrder()`. |
| `tree_path` | Position in the whole tree, maintained by `Album::refreshTreePath()`; never set by hand. Only a hint for which albums above to read together (`Album::idsInTreePath()`); `parent_id` decides what the parent is |
| `deleted_at` | Trash |

Relations: `owner()`, `parent()`, `children()` (ordered by `sort_order`), `photos()`, `ownedPhotos()`, `collectedPhotos()`, `coverPhoto()`, `sharedUsers()`, `sharedGroups()`, `collaborators()`, `collaboratorGroups()`.

`Album::uploaderNames(?User $viewer, int $limit = 3)` lists, alphabetically, the members who uploaded the album's own photos; it is empty for guests, because names are for members.

Every person can have three **system albums**, created on demand by `Album::inbox(User)` ("Unsorted uploads"), `Album::pageImages(User)` ("Page images") and `Album::siteImages(User)` ("Site images", photos uploaded in a theme's settings). `system_album` (`inbox`, `page-images`, `site-images` or null) marks them, with a unique index on `owner_id` + `system_album`; a trashed system album is restored when it is needed again. Before migration `2026_11_14_215133_give_everyone_their_own_system_albums` there was one of each for the whole site (slugs `unsorted-uploads`, `page-images`); the migration moved other people's photos into their own.

### `photos` (`App\Models\Photo`, soft deletes, implements `HasMedia`)

| Column | Meaning |
| --- | --- |
| `album_id` | The album that owns the photo, NOT NULL, `restrictOnDelete`, indexed with `sort_order`. Its files are stored in that album's folder (see [Media library](../internals/media-library.md#where-files-are-stored)). Never a collection (`AddPhotoToAlbum` and `PhotoMoves` refuse them). Change it only with `Photo::moveToAlbum()` or `Album::addPhotos()`, which move the files too. |
| `sort_order` | Position in the album with manual order (`PhotoOrder::Manual`) |
| `uploader_id` | Who uploaded it; null after that user is deleted |
| `title`, `description` | Shown on the site |
| `license_id` | The photo's license (`licenses.id`), nullable; restricts deleting the license (`restrictOnDelete`) |
| `taken_at` | From the camera data, editable |
| `width`, `height` | Of the original |
| `exif` | Camera data read on upload (JSON) |
| `deleted_at` | Trash |

Relations: `album()` (the owner, trashed included; the albums it loads read the albums above them together for their `path()`, see `Album::scopeSharingPaths()`), `collections()` (trashed included), `containingAlbums()` (the album first, then the collections; one query when neither is loaded), `activeAlbums()` (`containingAlbums()` without trashed albums and without collections that are switched off), `coverOf()` (albums using it as cover), `uploader()`, `license()`. `original()` returns the file (`Photo::COLLECTION`, `original`).

### `collection_photo` (pivot `App\Models\Pivots\CollectionPhoto`)

`album_id` (the collection), `photo_id` (primary key together), `sort_order` (position in the collection with manual order), `created_at`. Both foreign keys cascade on delete, so deleting a collection or a photo only removes links. It replaces the old `album_photo` table, which the migration `2026_12_06_100000_move_photos_into_one_album_and_add_collections` converts and drops (see [Upgrade from many-to-many albums](#upgrade-from-many-to-many-albums)). The pivot gives a collection without a cover its first photo, passes the cover on when its photo leaves, puts a link added without a position last, and logs changes from the photo's side ("Collections: +Best of 2026") to the activity log.

Photos and albums:

- `Album::photos()` returns the photos shown in the album: `ownedPhotos()` (a `HasMany` on `photos.album_id`, ordered by `photos.sort_order`) for an album, `collectedPhotos()` (a `BelongsToMany` through `collection_photo`, ordered by `collection_photo.sort_order`) for a collection. `PhotoOrder::orderBy(collection: true)` picks the column.
- `Album::addPhotos()` on an album **moves** the photos into it (`App\Support\PhotoMoves::move()`, files included, no log entry; uploads are logged per batch, other callers log `photosAdded()`); on a collection it links them. `Album::detachPhotos()` only unlinks (collections); `Album::removePhotos()` unlinks from a collection and, for an album, moves the photos to their uploader's "Unsorted uploads" (the album owner's if the uploader is gone), logging once. Photos with nobody to receive them stay and are counted as kept.
- `$photo->collections()->attach()` links a photo to collections from the photo's side (logged as "Collections: +X"). `$photo->moveToAlbum($album)` changes its album.
- `Album::scopeWithPhotoCount()` adds `photos_count` for either kind (trash excluded); use it instead of `withCount('photos')`.
- Delete albums permanently only through `App\Support\AlbumDeletion::forceDelete()` (the admin's "Delete permanently" actions) and users through `App\Support\AccountDeletion`: `photos.album_id` is `restrictOnDelete`, so the database refuses to delete an album that still owns photos. The photos it owns move to "Unsorted uploads", or are deleted on request unless a page uses them (`Page::usedPhotoIds()`) or another collection shows them. Deleting a collection only removes links.

### Upgrade from many-to-many albums

Two migrations convert existing installs; both can be run again after they stopped halfway.

- `2026_12_06_100000_move_photos_into_one_album_and_add_collections` runs outside a transaction (`$withinTransaction = false`) with foreign keys off, because SQLite rebuilds `photos` when its columns change. It adds `albums.kind`, `photos.album_id` and `photos.sort_order` and `collection_photo`, then converts: the owner of a photo in several albums is the first of a real album before a system album, a live album before a trashed one, the album it was added to first, the lowest id; its other memberships in real albums become `collection_photo` rows; memberships in system albums are dropped. A photo in no album moves to its uploader's "Unsorted uploads". An album left owning nothing (and with no sub-albums) becomes a collection in place, keeping its id, slug, share link, guests, collaborators and password. An album that owns photos and also had members gets a **companion collection** inside it (title "{album} (Collection)", shares, collaborators and tags copied, cover = first photo, share token = the album's token plus `Album::COMPANION_TOKEN_SUFFIX` (`-c`)); `AlbumController::shared()` unlocks the companion when the album's link is opened. The migration refuses, and keeps `album_photo`, if any membership would be lost or a photo is left without an album.
- `2026_12_06_100100_move_media_into_album_folders` moves the files of every photo into its album's folder (`MediaFolders::moveToAlbumFolder()`, a few hundred rows at a time). Its `down()` moves them back to the dated folders. An update's backup covers the database only, so this is the migration to read before a release (see [Updates](../internals/updates.md)).

Both are tested on SQLite (`tests/Feature/System/MigrationsTest.php`, on a file database with real foreign keys); they have not been run on MySQL or MariaDB.

### `photo_favorites`

Each person's favourite photos (`App\Support\Favorites`, `User::favoritePhotos()`; `Favorites::page()` loads only the photos of the page, see [Downloads and favourites](access-model.md#downloads-and-favourites)): `id`, `user_id`, `photo_id` (both cascade on delete, unique together) and timestamps; the creation time orders Favorites, newest first. It is a table of its own, not `album_photo` and not a system album, so a like never gives rights to a photo (see [Downloads and favourites](access-model.md#downloads-and-favourites)). Trashing a photo only hides it from Favorites; deleting it for good (or the person) removes the rows.

### `media` (Spatie Media Library)

One row per original file, polymorphic to the photo (`model_type`, `model_id`). Files are on the `gallery` disk (`config('gallery.media_disk')`). Two conversions are registered in `Photo::registerMediaConversions()`, both WebP and never larger than the original:

| Conversion | Size |
| --- | --- |
| `thumb` | fits in 720 × 720 |
| `preview` | fits in 1920 × 1920 |

They are generated during the upload request unless `config('gallery.queue_conversions')` is true.

Two custom properties on a photo's original feed the disk-space statistics (see [Media library](../internals/media-library.md#file-sizes)): `original_size` (bytes before compression) and `conversion_sizes` (conversion name => bytes). The media table itself only knows the original's current size.

### Tags

`tags` (`App\Models\Tag`) holds one row per tag, shared by everyone:

| Column | Meaning |
| --- | --- |
| `name` | The spelling shown |
| `normalized` | Unique. Lower case with single spaces (`Tag::normalize()`), so "PET 1" and "pet  1" are one tag while "pet1" is another |
| `search_key` | Letters and numbers only (`Tag::searchKey()`), used by the site search |
| `created_by` | Who created it (`users.id`), nullable, `nullOnDelete` |

`album_tag` (pivot `AlbumTag`) and `photo_tag` (pivot `PhotoTag`) link tags to albums and photos; all foreign keys cascade on delete. Tag changes appear in the activity log through these pivots.

Tags from other albums are never copied into `photo_tag` or `album_tag`. A photo gets the tags of its albums, and an album with `tags_apply_to_sub_albums` passes its tags to every album below it and their photos. `App\Support\Tagging::inheritedNames()`, `Tagging::namesFromParents()` and `App\Support\AlbumSearch` (an instance per search: `albums()` and `photos()`) work them out when read, fresh every time, because they depend on what the person may open (a form works them out once, not for each field), counting only source albums the viewer may open, so a tag on a private or password-protected album never reveals anything through a photo or sub-album the viewer can see.

`Tagging` holds the rules: `suggestionsFor()`, `problemWith()` and `sync()`. Always save tags through `sync()` (or, for many records, `addToAll()` and `removeFromAll()`, which read the records' tags together and still save each link on its own), which enforces the settings and removes tags nothing uses any more. Predefined tags are a list in the `tags.predefined` setting and get a row only once they are used. The form field is `App\Filament\Forms\Components\TagPicker`, an input with a scrollable dropdown; its matching compares the same way as `Tag::searchKey()`.

### `licenses` (`App\Models\License`)

| Column | Meaning |
| --- | --- |
| `name` | Short name, such as "CC BY 4.0" |
| `title` | Full name, optional |
| `url` | Link to the license text, optional |
| `description` | What the license allows, in plain words, optional |
| `sort_order` | Position in lists, lowest first |
| `is_active` | Inactive licenses cannot be chosen; photos keep them |

The migration `2026_11_27_083351_create_licenses_table` creates the table, adds `photos.license_id` and inserts the default pack (All rights reserved, CC BY 4.0, CC BY-SA 4.0, CC BY-ND 4.0, CC BY-NC 4.0, CC BY-NC-SA 4.0, CC BY-NC-ND 4.0, CC0 1.0). It is a migration, not a seeder, so sites that update get the licenses too. `License::photos()` includes trashed photos, so a license used by a trashed photo cannot be deleted either (the foreign key restricts it). `displayName()`, `displayTitle()` and `displayDescription()` translate a text only when `Lang::has()` finds it in the language files, so the built-in texts are translated and anything an admin wrote is shown as written. Scopes: `active()` and `ordered()`. `isDefault()` compares with `SiteSettings::defaultLicenseId()`.

`App\Support\Licensing` holds the rules: `enabled()`, `default()` (the active default license), `forNewPhoto()` (the id `AddPhotoToAlbum` gives an upload; null while licensing is off), `canChoose($user)`, `choosableFor($user)`, `optionsFor($user, $photo)` (adds the photo's current license so saving never changes it unasked), `allows($user, $licenseId, $photo)`, `describe($licenseId)` (description with a "Read the license" link, for helper texts) and `displayFor($photo)` (`{name, title, url}` for visitors, null while off). People with the permission `ManageSettings` may always pick any active license; for everyone else the choice depends on the `licenses.*` settings (see [Site settings internals](site-settings.md#keys)). Always check a submitted license with `Licensing::allows()`.

## People

### `users` (`App\Models\User`)

Laravel's columns (`name`, `email`, `email_verified_at`, `password`, `remember_token`) plus:

| Column | Meaning |
| --- | --- |
| `avatar_path` | Profile picture on the `local` disk under `avatars/`, written by `App\Support\Avatars::store($path, ?CropArea)` (only the square chosen in the crop dialog is kept, at `Avatars::SIZE`; the original is not stored); hidden, so changes are logged without values. The file is deleted when the user is deleted. |
| `locale` | Chosen language, or null for the site default |
| `two_factor_secret`, `two_factor_recovery_codes` | Text, nullable: the authenticator secret and the unused recovery codes, encrypted with `APP_KEY`; hidden, not mass assignable and ignored by the activity log |
| `two_factor_confirmed_at` | Timestamp, nullable: when a first code confirmed the set-up. [Two-factor sign-in](security.md#two-factor-sign-in) is on only while this and the secret are set |
| `awaiting_approval` | True for people who signed up while "New accounts need approval" is on, until someone approves them (`App\Support\AccountApproval`). Not mass assignable. |
| `last_login_at` | Timestamp, nullable: the last login, written by `User::recordLogin()` on every login whatever the activity level, without model events or a change of `updated_at`; ignored by the activity log. Read by `MemberActivityStats`. |
| `storage_quota_bytes` | Unsigned big integer, nullable: the person's own storage limit in bytes; null = follow the site default (`SiteSettings::defaultStorageQuotaGb()`). Not mass assignable; written by `CreateUser` / `EditUser` through `UserForm::storageAttributes()`. |
| `storage_unlimited` | Boolean: no storage limit for this person. Not mass assignable. Migration `add_storage_quota_to_users_table` sets it for every account that existed before limits; new accounts start false. Both storage columns only matter while `SiteSettings::storageLimitsEnabled()`. See [Storage limits](../internals/uploads.md#storage-limits). |
| `dashboard_layout` | JSON, null = defaults: the person's arrangement of the admin dashboard (`{"v": 1, "widgets": [{"key", "hidden", "size"}]}`), read and written only by `App\Support\Dashboard\DashboardLayout`. Not mass assignable, saved quietly and ignored by the activity log (a personal preference); deleted with the account. |

`User` implements Filament's `FilamentUser` and `HasAvatar` and Laravel's `HasLocalePreference` and `MustVerifyEmail`. `User::mustConfirmEmail()` (no `email_verified_at` while `Mailing::delivers()`) and `awaiting_approval` are enforced by `App\Http\Middleware\EnsureAccountIsActive` on the site (web group) and in the admin panel: such accounts are redirected to `verification.notice` or `approval.notice`; logout, those pages and the profile stay open. `email_verified_at` is not mass assignable, so `CreateUser` / `EditUser` save it with `forceFill()`. `sendEmailVerificationNotification()` only sends while mail works and never throws. Migration `2026_11_15_120405_add_awaiting_approval_to_users_table` marked every older account as confirmed.

Relations: `roles()` (through the `UserRole` pivot), `groups()`, `albums()` (owned), `sharedAlbums()`, `collaborationAlbums()`, `socialAccounts()`.

### `groups` (`App\Models\Group`) and `group_user` (pivot `GroupUser`)

`name`, `slug` (unique), `description`. Members in `group_user` (`group_id`, `user_id`). Relations: `users()`, `albums()` (shares), `collaborationAlbums()`.

### `album_user` and `album_group` (pivots `AlbumUser`, `AlbumGroup`)

Shares of restricted albums: `album_id` plus `user_id` or `group_id`. A share only grants viewing (the former `can_upload` columns were removed).

### `album_guests` (`App\Models\AlbumGuest`)

People without an account a restricted album is shared with by e-mail (see [Album guests](access-model.md#album-guests)). Not part of the share tables, and not users.

| Column | Meaning |
| --- | --- |
| `album_id` | The album. Cascades on delete. Unique together with `email`. |
| `email` | Lower-case address |
| `token` | SHA-256 of the token in the guest's personal link; unique. Hidden. |
| `code`, `code_expires_at`, `code_attempts` | The current 6-digit code (hashed, hidden), when it expires and how many wrong tries it had; empty after use |
| `invited_by` | The user who added the guest; null after that user is deleted |
| `last_used_at` | When the guest last entered a correct code |
| `created_at`, `updated_at` | When; the guest's days (`SiteSettings::albumGuestDays()`) count from `created_at` |

### Album collaborators

People and groups who work on an album, in `album_collaborators` and `album_group_collaborators` (pivots `AlbumCollaborator`, `AlbumGroupCollaborator`). Never reuse the share tables for this: shares only grant viewing and only apply to restricted albums.

| Column | Meaning |
| --- | --- |
| `album_id` | The album; the role also applies to everything below it. Cascades on delete. |
| `user_id` / `group_id` | Who has the role. Cascades on delete. Unique together with `album_id` (primary key). |
| `role` | `App\Enums\CollaboratorRole` value |
| `added_by` | Who added them; null after that user is deleted |
| `created_at`, `updated_at` | When |

The pivots refuse rows for system albums and, for people, the album's owner. `Album` removes the new owner's direct row when `owner_id` changes. Both pivots log adding and removing through `RecordsPivotActivity`, and role changes through `ActivityLog::collaboratorRoleChanged()`. How a person's role is worked out: [Access model](access-model.md#collaboration).

### Roles and permissions

Spatie's tables `roles`, `permissions`, `model_has_roles`, `model_has_permissions` and `role_has_permissions`. `App\Models\Role` extends Spatie's role to use the logging pivots `UserRole` (a `MorphPivot`) and `RolePermission`. Permissions are only ever assigned to roles, not to users directly.

### `app_passwords` (`App\Models\AppPassword`)

Passwords for apps that cannot use the login page (WebDAV, later the API): `user_id` (cascade on delete), `name`, `token_hash` (char 64, unique: the SHA-256 of the token without dashes, lower case), `last_used_at` (nullable, written at most every 5 minutes) and timestamps. Created by `App\Support\AppPasswords::create()`, which returns the plain token once; never stored. Relation: `User::appPasswords()`. See [App passwords](../architecture/security.md#app-passwords).

### `social_accounts` (`App\Models\SocialAccount`)

Identities linked by the identity-providers plugin: `user_id`, `provider` (the provider's identifier), `provider_user_id`, `email`, `avatar`, `token`, `refresh_token`, `token_expires_at`. Unique per provider and provider user, and one per user and provider. Core keeps the table and the unlink route (`linked-accounts.destroy`); everything else is in the plugin.

## Content and state

### `pages` (`App\Models\Page`)

`title`, `slug` (unique, used in URLs), `body` (rich editor HTML, rendered only through `RichContentRenderer`), `is_published`, `members_only`, `sort_order` (position in the admin list and in the theme settings' page picker, lowest first, changed by drag and drop; `Page::booted()` puts a new page last; migration `2026_12_07_100000_add_sort_order_to_pages_table` numbers existing pages in title order), `author_id` (nullable foreign key to `users`, `nullOnDelete`: who created the page, set by `Page::booted()` from `auth()->id()` when empty; pages from before the column and pages whose author was deleted have none; `Page::author()`). No soft deletes. Photo and gallery blocks store their photo ids in the body (`data-config`), read by `Page::embeddedPhotoIds()`.

### `settings` (`App\Models\Setting`)

`key` (primary key) and `value` (JSON). Runtime settings: the active theme, theme options, enabled plugins, plugin settings and Admin → Settings. See [Site settings internals](site-settings.md).

### `activity_events` (`App\Models\ActivityEvent`, mass prunable)

| Column | Meaning |
| --- | --- |
| `type` | `App\Enums\ActivityType` value (visits: `login`, `album_view`, `photo_download`, `zip_download`) |
| `user_id` | Who did it; null for guests and the system |
| `album_id` | The album, for album views and album changes |
| `visitor` | Daily-rotating anonymous hash for guests; no IP address or user agent is ever stored |
| `subject_type`, `subject_id` | The changed record (polymorphic) |
| `properties` | Details of the change (JSON) |
| `created_at` | When |

`ActivityEvent::prunable()` removes entries older than `config('gallery.activity_retention_days')` when `model:prune` runs.

### `test_mails` (`App\Models\TestMail`, mass prunable)

E-mails kept by the test mailbox instead of being sent: `from`, `to`, `subject`, `html`, `text`, `created_at`. At most the newest 100, for 7 days. See [E-mails](../internals/emails.md#the-test-mailbox).

### `notifications` (Laravel's `DatabaseNotification`)

Notifications shown in the gallery: `id` (UUID), `type` (the notification class), `notifiable_type` / `notifiable_id`, `data` (JSON: `format`, fallback `title`, and the values of `InAppNotification::inAppData()` under `data`), `read_at`, timestamps (`created_at` indexed). Removed after 180 days by the background jobs and with the user. See [Notifications and e-mails](../internals/emails.md#notifications-in-the-gallery).

### `user_invitation_tokens`

`email` (primary key), `token` (hashed) and `created_at`, like `password_reset_tokens`, for the `invitations` password broker. See [E-mails](../internals/emails.md#invitations).

## Laravel's own tables

`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` and `failed_jobs` come with Laravel. Sessions and the cache use the database by default (`.env.example`), so no extra services are needed.

With `SESSION_DRIVER=database`, sessions are written by `App\Support\PrivateDatabaseSessionHandler` (registered as the `database` driver in `AppServiceProvider` with `Session::extend()`). It is Laravel's handler with its own `addRequestInformation()`: `sessions.ip_address` always stays empty, and `sessions.user_agent` holds only the short label from `App\Support\UserAgentLabel` ("Firefox on macOS", a small parser without dependencies), never the raw user agent. The migration `2026_11_14_213203_clear_ip_addresses_and_user_agents_from_sessions` cleared what older versions stored, so older rows have an empty label and show as "Unknown device". Do not register another session driver that records the IP address or the raw user agent.

`App\Models\UserSession` maps the `sessions` table (`scopeActive()` leaves out expired rows; `User::sessions()` is the relation), and `App\Support\UserSessions` is the one place that lists and ends sessions: `available()` (true only for `SESSION_DRIVER=database`), `for()`, `query()`, `signOut()` and `signOutAll()`. See [Security measures](security.md#sessions-and-passwords). Covered by `tests/Feature/System/SecurityTest.php` ("sessions").

## Pivots and the activity log

Every pivot that should appear in the activity log uses a pivot model with the `App\Models\Pivots\RecordsPivotActivity` trait, set with `->using()` on **both** sides of the relation: `AlbumPhoto`, `AlbumUser`, `AlbumGroup`, `AlbumCollaborator`, `AlbumGroupCollaborator`, `AlbumTag`, `PhotoTag`, `GroupUser`, `UserRole`, `RolePermission`. A new many-to-many relation that should be logged needs the same.
