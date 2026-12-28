# Changelog

Notable changes to OpenGallery. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- New looks for the **Default** and **Scrapbook** themes (calmer, with three albums per row, a solid header, white prints and handwritten captions), and a new **Salon** theme, a quiet portfolio with one big featured photograph. Saved theme settings are kept where the setting still exists.
- Theme images (the landing and login images, Salon's featured photograph) are **chosen from the media library**, like album covers, or uploaded in the picker. New uploads go into a private **Site images** album. A chosen photo is shown to every visitor while the theme uses it; location data is left out for people who cannot edit it. Images uploaded in earlier versions keep showing until you choose a photo to replace them.
- The **Default** theme can show all, only chosen or no **tag chips** above the albums (settings **Tag filter** and **Tags to show**). Theme authors get a new `tags` settings field type.
- Albums can have a **place** and a **date range** ("Taken from" and "Until"), shown at the top of the album page.
- **Tag chips** on the home page filter the albums by tag, and themes can show how many albums and photos are listed.
- A page listing **every collection** at `/collections`, with a **See all** link on the home page when they fill more than one page.
- In the Salon theme, each album page links to the next album at the bottom as **Next series**.
- A link to an album ending in `#slideshow` starts the slideshow right away.
- Themes can load **more albums in place** with a "Show more" button. Salon and Scrapbook do; visitors without JavaScript still get the page numbers. When such a list is opened on a later page, **Show earlier albums** goes back.
- **App passwords** on the profile. Apps that cannot show a login page sign in with one instead of the account password. They are made with a name, shown once, listed with when they were last used and revoked one by one; changing the password or signing out other devices does not revoke them. They skip two-factor sign-in.
- **WebDAV** at `/dav`: people can open the albums they may work on as a network drive in Finder, Windows Explorer, Linux file managers and apps such as Cyberduck, upload photos, create, rename and delete albums, and move and delete photos. Off by default; turn it on under **Settings → Users & visitors**. It needs the new permission "Use WebDAV", which admins, moderators and uploaders get, and an app password.

### Changed

- On the statistics page, the period presets and the **From** and **To** dates are one bar.
- A calmer, more consistent site, most of all in the **Default** theme: steadier type sizes, a faint edge around album covers, **Favorites** shown like an album tile, and page photos never taller than the screen. In the photo viewer, a click on the background closes it, a long title no longer hides the position and a long description scrolls. Checkboxes and choices show keyboard focus, buttons show when they are pressed or busy, phones get larger tap targets, and the error pages match the site.
- A calmer, more consistent **admin**, with photos first in the media library and on album pages. Album pages open on their **Photos**, with the album's details under a **Settings** tab and one toolbar row (Change order, Select all, search, Add photos). Forms keep **Save** in view and warn before you leave with unsaved changes. Settings pages show where you are in the menu, the dashboard's quick actions are fewer, empty lists show only their empty message, and uploads report problems while they run and list them at the end. On phones, lists show fewer columns (an album's visibility and a user's e-mail move under the name) and the controls are easier to tap. The site's accent colour now fills buttons, toggles and selections only; text, links and focus rings use the text colour, and dark mode follows the theme's dark accent.
- On a theme's settings page, layouts and styles are **picked from small pictures**, typefaces show a sample in each font and palettes show their light and dark colours. Choices without pictures stay a list.
- **For theme authors:** a `select` or `layout` field shows picture buttons when its new `previews` map names an SVG in `assets/` for every option, and a palette's new `accents` lists up to four colour variables for its swatch. See **Settings** in the theme developer documentation.
- **For theme authors:** the top of the album page is now the `album-header` block, and there are new `album-next` (empty in core; Salon fills it), `album-filter` and `load-more` blocks. A theme that replaces `albums/show.blade.php` should use them. See **Blocks** in the developer documentation.
- **For theme authors:** child themes of Scrapbook lose its old views, its doodles partial and its overrides of core wording. Default's defaults changed: the header stays visible while scrolling and albums are shown three per row. Saved settings are kept where the keys match. Theme `image` fields now store a photo id instead of a file, and `max_kb` is ignored. See **Writing themes** in the developer documentation.

### Fixed

- Updating from 0.6.0 failed and was rolled back with “Class "App\Filament\Clusters\Settings\Pages\AppSettings" not found”: the admin's list of pages from the old version was kept and named a page that no longer exists.

## [0.6.0] - 2026-12-06

**This version needs PHP 8.4.1 or newer, with the `iconv` extension.** Change the PHP version in your hosting control panel before you update.

### Added

- **Two-factor sign-in** with an authenticator app, which everyone can turn on for their own account on their profile. It comes with recovery codes and is also asked for after signing in through an identity provider. People who manage users can turn it off for someone who lost their phone and codes.
- Super administrators can download the database as one `.sql.gz` file under **System → Updates**. Photos are not in it.
- A hidden spam trap on the sign-up and **Forgot password?** forms. There is no puzzle to solve.

### Changed

- PHP 8.3 is no longer supported.
- **For theme authors:** a theme that replaces the profile page needs to include the new two-factor section, and one that replaces the sign-up or forgot password page needs to add the spam trap. See **Upgrading themes** in the developer documentation.
- **For plugin authors:** sign people in with `App\Support\SignIn::user()`; logging someone in directly skips the two-factor step. Files added to the media library without naming a disk now go to the private gallery disk.
- **For developers:** release zips no longer include `php artisan tinker`.

## [0.5.0] - 2026-12-05

**This is the last version that runs on PHP 8.3.** Later versions need PHP 8.4.1 or newer, and no further fixes are made for PHP 8.3. Change the PHP version in your hosting control panel before the next update.

### Added

- **Site health** on the dashboard warns when the server's PHP is too old for the next version.
- Albums and photos can be tagged. Album tags also apply to the photos in the album and, when chosen per album, to its sub-albums. The tag field offers existing and similar tags in a dropdown while typing, and the search on the site finds albums and photos by tag. **Settings → Tags** turns tagging on or off, controls new tags and suggestions, and holds predefined tags.
- Restricted albums can be shared by e-mail with people who have no account. They get a personal link and confirm it with a 6-digit code. **Settings → Access** turns this on or off and sets how many days guests keep access.
- Photos can carry a license, which is shown in the photo viewer. **Settings → Licenses** turns licensing on, sets the default for new uploads, and holds the licenses people may choose.
- Logged-in people can mark photos as favorites and find them on their own page. The photo viewer also has a slideshow and a panel with photo information. Each can be turned off under **Settings → Photos**, where you also choose what is shown below a photo.
- The media library can edit many photos at once: add and remove tags, set the license, rename by a pattern, change the uploader, remove from all albums and download as one zip. **Select all** selects every photo that matches the filters.
- More filters in the media library, such as date taken, license, shape, resolution, file type and missing details.
- Optional image compression under **Settings → Photos**: limit the resolution, lower the quality, or both. It can also compress the photos already stored. The smaller files replace the originals for good.
- Optional storage limits per user, with a default under **Settings → Storage**. Accounts that existed before are set to unlimited.
- A statistics page (**System → Statistics**) with visits, downloads, disk space, growth, member activity and who can see what. Photo and zip downloads are now recorded in the activity log at the level **Everything**.
- Everyone sees on their profile where they are signed in and can sign out one device or all others. Administrators can do the same for the users they may edit.
- Identity providers can approve new accounts automatically, and group sync by name can remove people from groups the provider no longer lists. Both are off by default.
- Profile pictures can be moved and zoomed in a round frame before they are saved, on the profile page and in the admin's user form.
- Album covers have a focus point. After choosing a cover, a pop-up lets you click the part of the photo that matters most, and every theme keeps it in view in its own tile shape. The blurred link preview of unlisted and password-protected albums is cut around it too.
- A **Face tagging** plugin, off until you enable it under **Plugins**. Faces are found in your own browser, not on the server. Name a face under **Faces** to tag its photos; similar faces join the same person, and people can be renamed, merged, split and linked to an account, which then gets an **Images of you** album. **Settings → Face tagging** sets who may use it, whether each user or the whole gallery shares one set of people, and how strict matching is. It stores biometric data, so check the privacy notes before enabling it.
- Plugins can pin their own tile next to Favorites on **My albums**.

### Changed

- Downloads have a site-wide switch, **Albums can allow downloads** under **Settings → Photos**. It is off in new galleries; an update turns it on if an album already allows downloads.
- Admin lists show their filters as chips above the table, names in lists link to their records, and photos open on one page for viewing and editing.
- The admin changes pages without a full reload. The dashboard is shorter, and its activity calendar moved to the statistics page.
- German texts now use the informal "du".
- Photo files are now stored in folders by the year and month they were uploaded, for example `2026/12/135/` instead of `135/`. Updating moves your existing photos automatically, and the step can be run again safely if it is interrupted. The update's backup covers the database only, so back up the `storage` folder before updating, as always. Empty year and month folders are removed when photos are deleted.
- The admin menu now lists every settings page directly, in a **Settings** and a **System** group, instead of a separate menu inside Settings. The activity log's settings open with a **Log settings** button on the log.
- Admin pages are smaller: their styles and scripts are now files that browsers keep, and the choices of a filter are loaded when it is opened. If you work on the code, run `npm run build` for the admin as well.
- All documentation screenshots were retaken from the current version, the missing ones were added, and the README now shows the OpenGallery logo and new screenshots. The screenshots are stored as WebP files.
- Pages that show photos and files need fewer database queries and less memory. Photos, profile pictures and logos no longer check whether the server caches are outdated for each file, and the lists of users, albums and favorites read what they show together instead of one by one.
- Adding or removing many photos or tags at once, saving a settings page and downloading a large zip file are faster and use less memory.
- Chosen photos in forms, for example when creating an album, are shown 50 at a time, with page controls like the other photo grids, and in a smaller size. This keeps the page lighter after adding many photos, especially on phones.
- The media library and the photo picker open faster in large galleries, thanks to a new database index. With tens of thousands of photos on MySQL, searches there that find almost nothing take a little longer.
- The work that runs in the background now shares a time budget of 20 seconds for each run started from a page view (60 seconds for the server's cron job), so a run is less likely to be stopped by the web server. Work that did not fit is done first in the next run, and a run no longer waits a few seconds for nothing after sending e-mails or making thumbnails.
- The pages for a forgotten password, a new password, confirming your password and verifying your e-mail address use the same layout as the login page.
- The admin and the public pages share more of their buttons, fields and headings. On phones, the links to the previous and next page are buttons, and **No cover** is a gray label on the dashboard.
- When you delete a user and look for a new owner for their albums, type at least two characters. Up to 20 people are listed.
- The orange areas of the **Experimental** palette now carry dark text, and the **Circus** palette's header links are lighter, so both are easier to read.
- The actions for selected photos in an album are gathered in one **Actions** menu. In the list under **Faces**, each person keeps **Rename** and has the other actions in a **…** menu.
- Dialogs, filter sheets on phones and the pop-ups for pictures and covers have a close button.
- On phones, the site menu shows who is signed in, and **Create account** is its main button for visitors.
- The theme's danger colour now also colours delete buttons and error messages in the admin, and the crop and focus point dialogs on the site use the theme's button styles.
- **For theme authors:** several views that themes can replace have changed, among them the header and tile blocks, overlays, the image dialogs and the pagination texts. If you maintain a theme, read **Upgrading themes** in the developer documentation.

### Fixed

- The site header always offers **Log in**. Before, the menu on phones was empty on the landing page that visitors see while public albums are off.
- Installing on an empty MySQL database no longer stops with "Specified key was too long". An installation that stopped there can be continued by running the setup again with this version.
- New admin pages, such as **Settings → Tags**, now appear after an update. Before, the admin could keep its page list from the previous version.
- An e-mail that was being sent when the server stopped a background run is now sent in the next run. Before, it could wait until another e-mail was due.
- A daily task that the server stopped part-way (for example the check for new versions) no longer starts over at the front of every run. It is tried again after an hour, then after four and twelve hours, and then at its usual time.
- Escape closes the menus in the site header. Screen readers are told whether the account menu is open, what the dialogs on the profile page are called, and which hint or error belongs to a field.
- Keyboard focus now stays inside filter sheets on phones and the photo viewer. Closing a pop-up on the site, such as those on the profile page, returns the focus to what opened it.
- The summary below paged lists is translated as one sentence, so it reads correctly in every language.
- **Approve** for several selected accounts in the user list asks for confirmation first, as approving a single account does.
- On phones, the site menu closes when you tap outside it, and opening it moves the keyboard focus into it.
- On MySQL, **Site health** no longer reports every photo as missing its thumbnail, and photos uploaded before the small size existed now get it.
- The demo content offered during setup can be added on MySQL and MariaDB. Before, adding it stopped with an error.
- In the **Centered** header layout, a long site name no longer runs under the buttons on phones. The buttons now have their own row above the logo there.

### Security

- The album field on a photo's admin page no longer finds or shows the titles of albums the person has no access to. Before, people who could edit a photo could look up the titles of other people's private albums. Their photos were not visible.
- Filament, Laravel, Symfony components and the CSV library were updated to versions without known security problems. Update soon: some of the fixed problems concern permission checks and the editor for pages.

## [0.2.0] - 2026-11-22

First public release.

### Added

- The installed version is shown at the bottom of the admin menu for people who manage settings.
- Licence, security policy, contribution guide, third-party notices and issue templates.
- Automated tests on PHP 8.3 and 8.4.
- Optional update checks with stable and development channels, chosen during setup and under Settings → Updates.
- One-click updates for super administrators, with signed releases, a database backup and automatic rollback.

### Changed

- OpenGallery is now licensed under the GNU Affero General Public License v3.0 or later.
- Release archives no longer contain files that are only needed to build the frontend.
- Releases are created as drafts with a SHA-256 checksum.

### Fixed

- Release archives now run on PHP 8.3 as documented. Earlier archives needed PHP 8.4.1 or newer.

[Unreleased]: https://github.com/getopengallery/opengallery/compare/v0.6.0...HEAD
[0.6.0]: https://github.com/getopengallery/opengallery/releases/tag/v0.6.0
[0.5.0]: https://github.com/getopengallery/opengallery/releases/tag/v0.5.0
[0.2.0]: https://github.com/getopengallery/opengallery/releases/tag/v0.2.0
