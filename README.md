<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/logo-dark.svg">
  <img src=".github/assets/logo-light.svg" alt="OpenGallery logo" width="88" height="88">
</picture>

# OpenGallery

A self-hosted, privacy-focused photo gallery for individuals, families, clubs and organisations. It runs on ordinary PHP web hosting: no Docker, no Redis, no Node.js and no background worker on the server.

[Website](https://getopengallery.com) · [Download](https://github.com/getopengallery/opengallery/releases) · [Documentation](docs/README.md) · [Report a bug](https://github.com/getopengallery/opengallery/issues)

> OpenGallery is in early development (version 0.x). Back up your gallery before every upgrade.

![The home page of a gallery with albums](docs/assets/site-home.webp)

## Screenshots

| Photo viewer | Admin dashboard |
| --- | --- |
| ![A photo opened large in the viewer](docs/assets/site-lightbox.webp) | ![The admin dashboard with shortcuts, site health, members and library figures](docs/assets/dashboard-admin.webp) |

| Media library | Scrapbook theme |
| --- | --- |
| ![The media library as a photo grid with filters](docs/assets/photos-media-grid.webp) | ![The gallery in the Scrapbook theme: white prints with handwritten captions on dotted paper](docs/assets/themes-scrapbook.webp) |

## Features

- **Albums and sub-albums** with five visibility levels: public, unlisted (link only), all members, specific users and groups, and private. Optional password and a "share until" date.
- **Sharing by e-mail** with people who have no account: they get a personal link and confirm it with a 6-digit code sent to them. Admins choose how many days guests keep access.
- **Photos** can be in several albums at once without copying files. Sort them by hand (drag and drop) or by date taken, upload date or name.
- **Photo viewer** with a slideshow, photo information (date taken and camera details) and downloads of single photos or whole albums, each of which admins can turn off.
- **Tags** for albums and photos, found by the site search.
- **Licenses** per photo, such as CC BY 4.0 or All rights reserved: a default for new uploads, a choice for uploaders if you allow it, and shown in the photo viewer.
- **Favorites**: members mark photos with a heart and find them again on their own page.
- **Media library** in the admin, as a list or a grid, with filters by album, uploader and date. Every photo chooser in the admin uses the same picker, with uploads included.
- **Bulk editing** of selected photos: albums, tags, licenses, titles by a pattern, uploader and a zip download.
- **Uploads** in chunks, so large photos work with small PHP upload limits. Thumbnails are made and camera data is read automatically. JPEG, PNG, WebP, GIF, HEIC and AVIF, as far as your server can process them (HEIC usually needs the `imagick` extension).
- **Image compression** (optional): limit the resolution or lower the quality of new uploads, and compress the photos already stored.
- **Storage limits** per user (optional), with a default for everyone.
- **Collaboration**: invite people to work on an album with you.
- **Notifications** in the gallery and by e-mail when an album is shared with someone. Bulk e-mails go out in portions, so a host's sending limit is respected.
- **Roles and groups**: built-in roles and your own roles with fine-grained permissions. Groups decide who sees albums shared with an audience such as "Family" or "Scout leaders".
- **Content pages** such as an imprint, a privacy policy or "About us", with photos and small galleries.
- **Dashboard and activity log** of logins, album views and changes. No IP addresses or browser details are stored, and the log can be turned off.
- **Statistics** for administrators: visits, downloads, disk space, growth, member activity and who can see what.
- **Signed-in devices**: everyone sees where they are logged in and can sign other devices out.
- **Two-factor sign-in** (optional per person) with an authenticator app and recovery codes.
- **Site settings** in the admin: name, logo, favicon, languages, e-mail, upload limits, registration, and what visitors see when public albums are off.
- **Search engines**: a site description, a sitemap and link previews, or keep search engines away altogether. AI crawlers are asked to stay away by default.
- **Installable web app** for the home screen of phones and computers.
- **Languages**: English and German included; every person can choose their own.
- **Updates from the admin** (optional): new stable or development versions are announced and can be installed in one click, with signature checks, a database backup and automatic rollback.
- **Themes and plugins**: included are the Default (plain and neutral), Scrapbook (white prints with handwritten captions) and Salon (a quiet portfolio with a featured photograph) themes and the **Identity providers** plugin for sign-in with OpenID Connect / OAuth 2.0 services such as Keycloak, Microsoft Entra ID, Google or GitHub.

## Installing

You need PHP 8.4.1 or newer with the `gd`, `exif`, `iconv`, `intl` and `zip` extensions, and a MySQL or MariaDB database.

1. Download `opengallery-<version>.zip` from the [latest release](https://github.com/getopengallery/opengallery/releases/latest). Do not use the "Source code" archive, which lacks the built styles and scripts.
2. Unpack it, upload the `opengallery` folder and point your domain's document root at its `public` folder.
3. Make `storage`, `bootstrap/cache` and the `opengallery` folder writable by the web server.
4. Create a database in your hosting panel and note its server, name, user name and password.
5. Open your gallery's address and follow the setup in your browser straight away: until it is finished, anyone who opens the address could do so.

Shared-hosting details, the command-line install and upgrading are in [Installing and upgrading](docs/user/getting-started/installation.md).

## Local development

Requirements: PHP 8.4.1+ with `gd`, `exif`, `iconv`, `intl` and `zip`; Composer; Node `^20.19` or `>=22.12` (`nvm use`).

The setup uses the database in `.env.example`: a MySQL or MariaDB server on your computer with the user `root` and no password. To use other details, or SQLite without a server, copy `.env.example` to `.env` and change the `DB_*` lines before you run it. The setup creates the database if it does not exist.

```bash
composer run setup            # composer install, .env, key, migrations, npm install and build
php artisan db:seed           # admin@example.com / password (super admin)
php artisan db:seed --class=DemoSeeder   # optional demo content
composer run dev              # PHP server, queue, logs and Vite together
```

- Site: http://localhost:8000, admin: http://localhost:8000/admin
- Tests: `php artisan test`; code style: `vendor/bin/pint`; static analysis: `GALLERY_PLUGINS=example,face-tagging,identity-providers vendor/bin/phpstan analyse --memory-limit=1G`
- Releases: see [Releases and versions](docs/dev/contributing/releases.md)

Read [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.

## Stack

PHP 8.4.1+, Laravel 13, Filament 5, Spatie Laravel Permission, Spatie Media Library, Blade + Alpine.js + Tailwind CSS, MySQL/MariaDB (SQLite for development).

## Extending

- **Themes**: a folder in `themes/` with a `theme.json`. See [Themes](docs/dev/extending/themes.md) and [Blocks](docs/dev/extending/blocks.md).
- **Plugins**: a folder in `plugins/` with a `plugin.json` and a service provider. Copy `plugins/example` to start. See [Plugins](docs/dev/extending/plugins.md).
- **Translations**: see [Languages and translations](docs/dev/extending/translations.md).

## Roadmap

Ideas for later: a marketplace for themes and plugins, comments and reactions, video support, an API, cloud storage, WebDAV and federation.

## Security

Please report security problems privately, as described in [SECURITY.md](SECURITY.md).

## Licence

OpenGallery is free software under the [GNU Affero General Public License v3.0 or later](LICENSE). You may use it commercially, change it and sell services around it. If you distribute it, or let people use a changed version over a network, you must offer them its source code under the same licence. Third-party components are listed in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).
