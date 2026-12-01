# Changelog

Notable changes to OpenGallery. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Albums and photos can be tagged. Album tags also apply to the photos in the album and, when chosen per album, to its sub-albums. The tag field offers existing and similar tags in a dropdown while typing, and the search on the site finds albums and photos by tag. **Settings → Tags** turns tagging on or off, controls new tags and suggestions, and holds predefined tags.

### Changed

- The admin menu now lists every settings page directly, in a **Settings** and a **System** group, instead of a separate menu inside Settings. The activity log's settings open with a **Log settings** button on the log.
- Admin pages are smaller: their styles and scripts are now files that browsers keep, and the choices of a filter are loaded when it is opened. If you work on the code, run `npm run build` for the admin as well.
- All documentation screenshots were retaken from the current version, the missing ones were added, and the README now shows the OpenGallery logo and new screenshots.
- Pages that show photos and files need fewer database queries and less memory. Photos, profile pictures and logos no longer check whether the server caches are outdated for each file, and the lists of users, albums and favorites read what they show together instead of one by one.
- Adding or removing many photos or tags at once, saving a settings page and downloading a large zip file are faster and use less memory.
- The media library and the photo picker open faster in large galleries, thanks to a new database index. With tens of thousands of photos on MySQL, searches there that find almost nothing take a little longer.
- The work that runs in the background now shares a time budget of 20 seconds for each run started from a page view (60 seconds for the server's cron job), so a run is less likely to be stopped by the web server. Work that did not fit is done first in the next run, and a run no longer waits a few seconds for nothing after sending e-mails or making thumbnails.

### Fixed

- Installing on an empty MySQL database no longer stops with "Specified key was too long". An installation that stopped there can be continued by running the setup again with this version.
- New admin pages, such as **Settings → Tags**, now appear after an update. Before, the admin could keep its page list from the previous version.
- An e-mail that was being sent when the server stopped a background run is now sent in the next run. Before, it could wait until another e-mail was due.
- A daily task that the server stopped part-way (for example the check for new versions) no longer starts over at the front of every run. It is tried again after an hour, then after four and twelve hours, and then at its usual time.

### Security

- The album field on a photo's admin page no longer finds or shows the titles of albums the person has no access to. Before, people who could edit a photo could look up the titles of other people's private albums. Their photos were not visible.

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

[Unreleased]: https://github.com/getopengallery/opengallery/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/getopengallery/opengallery/releases/tag/v0.2.0
