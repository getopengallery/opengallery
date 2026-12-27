---
order: 55
---

# UI inventory

The `ui-inventory` plugin ("UI inventory (development only)") shows every site component and block in every theme and state on one page. Use it for design work and for before and after screenshots of a change. It never runs in production and is not part of a release.

## Turning it on

The pages open only when all three hold:

- `APP_ENV=local`
- `APP_DEBUG=true`
- the plugin is enabled, for example `GALLERY_PLUGINS=ui-inventory` in `.env`, or under **Admin → Plugins**

In any other case every route answers 404. The plugin's tests in `plugins/ui-inventory/tests` cover this. It is `export-ignore` in `.gitattributes`, so `/plugins/ui-inventory` is never in a release zip. CI adds it to `GALLERY_PLUGINS` (and so does the pull request template) so that [static analysis](testing.md#static-analysis) covers it.

## Pages

| URL | Shows |
| --- | --- |
| `/_inventory` | The site page with the sections tokens, base, buttons, forms, navigation, albums, photos and feedback. Each specimen names the view file it was drawn from. |
| `/_inventory/frame/{name}` | A whole-page state that needs its own page: menu, account, modal, crop, focus, the lightbox states, landing, the login and registration pages, two-factor, album password, guest code, expired and forbidden pages, and the error pages 403, 404, 419, 429, 500 and 503. The names are in `InventoryController::FRAMES`. |
| `/admin/ui-inventory` | A Filament page, not in the menu: buttons, text fields, choices, the gallery's own form fields, tabs and sections. Tables, widgets and the media library are judged on their real pages. |

## Query parameters

- `?theme=core|default|salon|scrapbook` renders with that theme. `core` means no theme at all, and any installed theme slug works. The stored theme setting is never changed.
- `?set[option]=value` tries a theme option, for example a block layout. Only keys the theme already has are accepted.
- `?locale=de` shows the page in another language. German has the longest words.

Light and dark follow the browser's colour scheme. Hover, focus and pressed states carry a `data-inv-force` attribute on the page, so a screenshot tool can force the real pseudo-class through the browser DevTools protocol (`CSS.forcePseudoState`, for example from Playwright over CDP).

## Content

The specimens use the real data of the database (albums, photos and tags) plus long German titles and words, empty albums and mixed aspect ratios. Nothing is written to the database.

## Adding a component

- Add a specimen to the matching section view in `plugins/ui-inventory/resources/views/sections/`. Use only classes that already exist in the core views: Tailwind does not scan `plugins/`, so a new class would have no CSS. The plugin's own chrome uses inline `.inv-*` CSS.
- For a whole-page state, add its name to `InventoryController::FRAMES` and what it shows to `InventoryController::frame()` (a real page) or the plugin's `resources/views/frame.blade.php` (an overlay opened on load).
