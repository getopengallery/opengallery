---
order: 20
---

# Writing themes

A theme is a folder in `/themes/{slug}` that can change every part of the site visitors see: colours, corners and type, the layout of each section, the wording, error pages, e-mails and the settings form administrators fill in. Core never needs to be edited for this.

The Default theme (`themes/default`) is the reference: it uses every feature described here. Read it next to this page.

Default ships its own `pagination` and `album-tile` blocks and one `album-grid` variant (`three`, the default). Its `theme.json` has no `parent`: Default is the theme other themes build on (see [Child themes](#child-themes)).

The Scrapbook theme (`themes/scrapbook`) is the second example and the opposite approach: it has no parent, replaces every visible block with its own markup, does nearly all of its styling in one plain stylesheet (`assets/scrapbook.css`) and adds tokens of its own (see [Theme tokens](#theme-tokens)). Use it to check that a change to core still works for a theme that shares nothing with the Default theme. `tests/Feature/Frontend/ScrapbookThemeTest.php` covers it.

Scrapbook and Salon (`themes/salon`) are standalone themes (Scrapbook self-hosts its fonts, Salon uses core's Archivo; see [Fonts](#fonts)), tokens of their own set through `css_variable` select fields (`--og-tilt`, `--og-tape`, `--og-aged` and `--og-paper`; `--og-index-columns` and `--og-titles`) and their own stylesheet (`styles` is never inherited). Default, Scrapbook and Salon each ship their own `pagination` block (see [Blocks](blocks.md)); Salon also adds the `photo-grid/exhibition` variant, offered through its `photo_grid_layout` `layout` field, and a `photo_filter` select bound to `--og-photo-filter`. Salon and Scrapbook also override `album-header`, `album-filter`, `load-more` or the home view where they differ from core, and only Salon overrides `album-next` (see [Blocks](blocks.md#show-more-in-place)). Salon also ships its own `landing` and `auth-shell` variants, `split` and `cover` (it has no parent theme), offered through its `landing_layout` and `auth_layout` fields; see [Blocks](blocks.md#the-blocks). Salon's home page uses `:has()` to lay the header over the featured photograph (`body:has(.sl-hero)`), so the header stays above the photograph in a browser without it. Scrapbook's texts live in its own `theme-scrapbook::` namespace; it does not override core wording.

The admin panel follows the active theme's colours and corners, but its layout is not themeable.

## Folder layout

```text
themes/polaroid/
  theme.json                        manifest (required)
  views/                            Blade overrides, same paths as resources/views
    blocks/auth-shell/polaroid.blade.php
    errors/404.blade.php
    vendor/notifications/email.blade.php
    vendor/mail/html/button.blade.php
  lang/
    en.json                         overrides of core wording
    en/settings.php                 the theme's own texts: __('theme-polaroid::settings.…')
  assets/
    polaroid.css                    served at /themes/polaroid/polaroid.css
```

Everything except `theme.json` is optional. Administrators install a theme by copying its folder or uploading it as a zip file of that folder (Themes → **Upload theme**); the folder name becomes the slug. See [Installing from a zip file](plugins.md#installing-from-a-zip-file) for how uploads are checked and unpacked. The loading code is `App\Extensions\ThemeManager` (`boot()` wires views, error pages, package views, e-mail components and language files).

## theme.json

```json
{
    "name": "Polaroid",
    "version": "1.0.0",
    "description": "Shown in the themes list.",
    "author": "You",
    "parent": "default",
    "variables": { "--og-primary": "#C2410C" },
    "variables_dark": { "--og-primary": "#FB923C" },
    "palettes": {},
    "blocks": { "photo-grid": "square" },
    "styles": ["polaroid.css"],
    "admin": { "primary": "#C2410C" },
    "settings": []
}
```

| Key | Meaning |
| --- | --- |
| `name` | Required. Shown in the admin. |
| `version`, `description`, `author` | Shown in the themes list. |
| `parent` | Slug of a theme to build on. Its views, blocks, palettes, variables and settings are inherited (see [Child themes](#child-themes)). |
| `variables` / `variables_dark` | Design tokens for light and dark mode (see [Tokens](#tokens)). |
| `palettes` | Named sets of tokens an administrator can pick (see [Palettes](#palettes)). |
| `blocks` | Fixed variant per block, for example `{"photo-grid": "square"}`. A settings field bound to the block wins over this. |
| `styles` | Extra stylesheets from `assets/`, loaded after the core CSS. |
| `admin.primary` | Optional primary colour for the admin panel (defaults to the theme's `--og-primary`). |
| `settings` | The settings form shown under Themes → gear icon (see [Settings](#settings)). |
| `requires_opengallery` | Optional lowest OpenGallery version, `"X.Y"` or `"X.Y.Z"`; anything else is ignored. An incompatible theme is flagged, cannot be activated and is refused by the zip installer (see [Requiring an OpenGallery version](plugins.md#requiring-an-opengallery-version)). |

## Tokens

Tokens are CSS variables named `--og-*`. Colours are written as hex in `theme.json` and turned into RGB channels, so Tailwind opacity modifiers work. Defaults live in `resources/css/app.css` and in the Default theme; those of the tokens below that have a derived default (`--og-field`, `--og-mark`, `--og-on-mark`), of the [photo view tokens](#photo-view-tokens) and of the [overlay and shadow tokens](#overlays-and-shadows) in `resources/css/tokens.css`.

| Variable | Tailwind | Used for |
| --- | --- | --- |
| `--og-canvas` | `canvas` | Page background |
| `--og-surface` | `surface` | Cards, empty states, image placeholders |
| `--og-ink` | `ink` | Text |
| `--og-muted` | `muted` | Secondary text |
| `--og-line` | `line` | Borders and dividers |
| `--og-primary` | `primary` | Primary buttons and highlights |
| `--og-on-primary` | `on-primary` | Text on primary |
| `--og-danger` | `danger` | Errors and destructive buttons; its light value is also the admin's danger colour |
| `--og-on-danger` | `on-danger` | Text on danger |
| `--og-field` | `field` | Borders of inputs, checkboxes, radios and the off switch track, in the admin too. Default `--og-muted`. At least 3:1 against canvas and surface |
| `--og-mark` | `mark` | Only "selected, current and favourite": the ring and the filled tick of a selected photo in the admin's photo grids (the tick's icon is `--og-on-mark`; buttons, switches and checkboxes keep `--og-primary`), the current photo in the viewer strip, a filled favourite heart. Default `--og-ink`. Never for buttons, text or focus. At least 3:1 |
| `--og-on-mark` | `on-mark` | A tick or icon drawn on the mark. Default `--og-canvas`. Core sets it itself when an administrator picks a custom mark (see below) |
| `--og-radius` | `rounded-og` | Corner radius (not a colour, any CSS length) |
| `--og-font-sans` | `font-sans` | Typeface stack (not a colour) |
| `--og-font-display` | none | Face of page and section titles. Default `var(--og-font-sans)` (not a colour) |
| `--og-font-display-weight` | none | Weight of page and section titles. Default `600` (a number, not a colour) |
| `--og-font-display-stretch` | none | Width of page and section titles. Default `100%`; only has an effect with a font that has a width axis |

`variables_dark` applies when the `<html>` element has the `dark` class. Only list the tokens that change in dark mode.

Of the bundled themes only Default sets `--og-mark` and `--og-on-mark` itself, and Default and Salon set `--og-field` (Scrapbook uses the defaults); an administrator's custom `field` or `mark` still wins. There is no picker for `on-mark`: when a custom `mark` is set, `ThemeManager::resolvedVariables()` sets `--og-on-mark` to the theme's ink or canvas, whichever has the higher WCAG contrast ratio with the mark, for light and dark mode (a light-only mark also sets the dark tick, because the light mark applies in dark mode unless a dark one is set). A colour that cannot be read leaves the default `var(--og-canvas)`. These defaults are declared in `resources/css/tokens.css` under `:where(:root)`, so a value from the theme always wins. The three `--og-font-display*` tokens default in the same file. They are plain CSS values, not RGB channels, and a theme sets them in `variables` like `--og-font-sans`. Core's page titles (`h1 text-heading`) and section titles (`h2 text-title`, including `components/section-heading`) carry the `og-display` class, which sets `font-family`, `font-weight` and `font-stretch` from them. With the defaults they look as before: the sans face at weight 600. Because `og-display` is a class, it beats element selectors such as `h1 { font-weight: 300 }` in a theme stylesheet; to change the weight or face of headings, set the tokens instead.

### Admin-only tokens

These tokens only shape the admin. They are not in `tokens.css` or Tailwind; their defaults are in the `:where(:root)` block of `resources/css/admin.css`, so a value from the theme always wins. A theme sets them in `variables`, `variables_dark` or a palette, because the admin cannot load a theme stylesheet. Default sets `--og-radius-photo` (`0px`), `--og-mark-shape` and `--og-mark-tilt` (square photo corners, a hand-drawn ring); Salon sets only `--og-font-admin` (`'Archivo'`); Scrapbook sets none of them.

| Variable | Default | Used for |
| --- | --- | --- |
| `--og-font-admin` | `'Hanken Grotesk Variable'` | The admin's font: `admin.css` sets Filament's `--font-family` from it. A CSS font-family list; only fonts the admin loads work (core's `fonts.css` ships Hanken Grotesk and Archivo), so a theme font that only its own stylesheet loads has no effect here |
| `--og-radius-photo` | `var(--og-radius)` | Corners of the admin's photo tiles only: the media library, an album's photos, the picker, the thumbnails and single-photo frame of `MediaPickerField` and the face tiles. The rest of the admin keeps `--og-radius` |
| `--og-photo-mat` | `0px` | Padding of `surface` around the photo inside a tile. Compact tiles (an album's photos, faces) get half. The caption sits on the photo, inside the mat |
| `--og-mark-shape` | `var(--og-radius-photo)` | Border radius of the selection ring |
| `--og-mark-tilt` | `0deg` | Rotation of the selection ring |
| `--og-selected-photo-scale` | `0.88` | How far a selected photo steps back inside its tile (a number, not a length) |

The selection ring is a `::after` of the grid record (`.fi-ta-record:has(.og-pick.is-selected)`), 2.5px wide and 2px outside the tile, in `--og-mark`; the filled tick keeps a white edge so it reads on dark photos, and the selected photo has a 14% `--og-mark` tint behind it. The [face-tagging plugin](face-tagging.md) reads `--og-photo-mat`, `--og-selected-photo-scale` and `--og-radius-photo` for its face crops.

A derived default (`var(--og-muted)`) is resolved on `:root`: it follows the theme's values and dark mode, but not a class that swaps the page tokens further down the tree. `.og-header` therefore declares `--og-field: var(--og-header-muted)` again. A theme that sets `--og-field` explicitly sees the header use `--og-header-muted` for its field borders, not its own value.

### Header colours

The header has its own set of tokens. By default each one follows the page token of the same name, so the header looks like the page:

| Variable | Follows | Used in the header for |
| --- | --- | --- |
| `--og-header-canvas` | `--og-canvas` | Background, and the text of buttons |
| `--og-header-surface` | `--og-surface` | Hover backgrounds |
| `--og-header-ink` | `--og-ink` | Logo, active links, button backgrounds |
| `--og-header-muted` | `--og-muted` | Other links and icons |
| `--og-header-line` | `--og-line` | Borders and dividers |

Every header layout has the `og-header` class on its `<header>` element; [`<x-header-frame>`](#shared-components) puts it there. Inside it, the page tokens are replaced by the header tokens (and primary buttons use `header-ink` on `header-canvas`), so a header layout keeps using the normal classes (`text-ink`, `hover:bg-surface`, `og-btn-primary`) and still follows a coloured header. A header layout of your own should use the component, or give its `<header>` the same class.

Set all five together, because a coloured background usually needs text colours of its own. The Default theme's Experimental palette uses the logo orange with dark text:

```json
"--og-header-canvas": "#FF5C35",
"--og-header-surface": "#FF7A57",
"--og-header-ink": "#221512",
"--og-header-muted": "#3D1A10",
"--og-header-line": "#FF7A57"
```

Set them in `variables` only to use the same header in light and dark mode, or in `variables_dark` too to change it there. Menus that open from the header (the account menu, the mobile menu) use the header colours as well.

When an administrator picks custom colours (a `colors` field that lists the header tokens), `ThemeManager::resolvedVariables()` derives the rest of the header from them, so one pick is enough. If `header-canvas` is picked, `--og-header-surface` is the picked background (unless `header-surface` is picked too) and `--og-header-ink` is `--og-ink` or `--og-canvas`, whichever has the higher WCAG contrast with the picked background (unless `header-ink` is picked). If `header-canvas` or `header-ink` is picked, `--og-header-muted` follows `--og-header-ink` (unless `header-muted` is picked). This is done per mode: a dark-mode pick is compared with the dark page tokens and falls back to the light ones. Without a header pick, the theme's or palette's header tokens are untouched. It mirrors the derivation of `--og-on-mark` from a custom mark.

Salon's header (`.sl-header`) paints `background-color: rgb(var(--og-header-canvas))`, which is the page colour unless a palette or custom colour sets one. On the home page, over the featured photograph, the hero overlay rule keeps it transparent (with white text), whatever colours are picked.

In views, use these tokens and the `og-*` component classes (`og-container`, `og-btn-primary`, `og-btn-secondary`, `og-btn-danger`, `og-input` (see below), `og-link`, `og-prose`, `og-avatar`, `og-icon-btn`, `og-checkbox`, `og-radio`, `og-safe-area`, `og-viewer`, `og-spinner`). `og-icon-btn` is a square icon-only button (44px on phones, 36px from `sm` up; colours come from the classes you add). `resources/js/tooltip.js` shows the button's `aria-label` (or its `data-tooltip`, which wins) as a tooltip on mouse hover and keyboard focus, never on touch, so an `og-icon-btn` needs no `title`: a `title` would add a second, native tooltip. Use `data-tooltip` when the visible hint should differ from the accessible name. The tooltip is one `div.og-tooltip` (`aria-hidden`, z-index 60) appended to the closest `.og-viewer` when the button is in the photo view (so it takes the viewer colours there: white with black text by default) and to `body` everywhere else; restyle `.og-tooltip` to change its look. It stays while the pointer is on it, Esc hides it (and is not passed on, so an open lightbox closes on the second Esc), and a click or scrolling hides it. `og-input` has a `field` border; on focus it gets an ink border and a 1px inset ink ring; with `aria-invalid="true"` the border and the focus ring turn danger; a disabled field uses the surface background, the line border and muted text. `og-checkbox` and `og-radio` style a checkbox and a radio button: a `field` border on the canvas background, a 2px ink outline on keyboard focus, and 45% opacity when disabled. Checked, the control fills with `primary` and the tick or dot is drawn in `on-primary` (a `::before` mask), so it shows on any primary colour, in dark mode too; with forced colours (Windows high contrast) the mask is off and the browser draws the checked control. `og-viewer` is the root of the photo view: it swaps the page tokens for the [photo view tokens](#photo-view-tokens). `og-spinner` is a 28px ring that turns in the current text colour and only shows after 300 ms, so a quick load flashes nothing; with `prefers-reduced-motion: reduce` it turns slower (2.4s) instead of freezing. A busy button (`aria-busy="true"` on `og-btn`, `og-btn-primary`, `og-btn-secondary` or `og-btn-danger`) keeps its full colour and still ignores the pointer, and shows a turning ring before its label: a `::before` pseudo-element, 1em square, with a 2px border in the current text colour and a transparent end side, turning in 0.8s (2.4s with `prefers-reduced-motion: reduce`). So a theme must not use `::before` on these classes for its own decoration, or the ring replaces it; restyle the ring with `.og-btn-primary[aria-busy='true']::before` and the like. `app.js` sets busy on the submit button of a POST form while it is sent (opt out with `data-no-busy`), and the `load-more` block sets it while the next page loads. `og-safe-area` pads a full-screen overlay by the device's safe-area insets, so it stays clear of the notch and the home bar; core's layouts set `viewport-fit=cover` for this, so a theme that replaces a layout keeps that in its viewport meta tag. Use `100dvh` rather than `100vh` for full-screen covers, so they do not overflow under a mobile browser's address bar. Never use raw Tailwind colours such as `gray-*` or `red-*`, and never hard-code hex colours.

Values must be hex colours or plain CSS values (letters, digits, spaces, commas, quotes, `%`, `.`, `/`, `(`, `)`, `-`). Anything else is dropped.

### Overlays and shadows

The site and the admin share these tokens. Their defaults are in `resources/css/tokens.css`:

| Variable | Tailwind (site) | Default | Used for |
| --- | --- | --- | --- |
| `--og-scrim` | `bg-scrim` | `0 0 0 / 0.5` | Behind dialogs, sheets and drawers |
| `--og-scrim-strong` | none | `0 0 0 / 0.85` | Behind an enlarged image in the admin documentation |
| `--og-shadow-pop` | `shadow-og-pop` | `0 8px 24px rgb(0 0 0 / 0.12)`, in dark mode `0.4` | Menus and popovers |
| `--og-shadow-dialog` | `shadow-og-dialog` | `0 24px 64px -12px rgb(0 0 0 / 0.35)` | Dialogs and cards over a photo |

A theme can set them in `variables`, `variables_dark` or a palette, which reaches the site and the admin; its stylesheets and custom CSS reach the site only.

- A scrim is written as channels with alpha, `R G B / alpha`, such as `"20 10 30 / 0.6"`. A hex colour turns into channels without alpha and gives an opaque backdrop. `bg-scrim` takes no opacity modifier.
- A shadow is a whole `box-shadow` value. Write its colour as `rgb(...)`: a value with a `#` inside is dropped.
- `--og-shadow-pop` set in `variables` also replaces the darker default in dark mode, so give it a value in `variables_dark` too.

There is also the radius `rounded-og-sm` for menu items, checkboxes and thumbnails: half of `--og-radius`, at most 4px.

### Photo view tokens

The photo view (lightbox) has tokens of its own, so it can look different from the page, for example stay dark. Their defaults are in `resources/css/tokens.css` and give the black viewer:

| Variable | Default | Used for |
| --- | --- | --- |
| `--og-viewer-canvas` | `0 0 0` | Background |
| `--og-viewer-surface` | `26 26 26` | Panels and hover backgrounds |
| `--og-viewer-ink` | `255 255 255` | Text and icons |
| `--og-viewer-muted` | `179 179 179` | Secondary text |
| `--og-viewer-line` | `51 51 51` | Borders and dividers |
| `--og-viewer-mark` | `--og-viewer-ink` | The "selected, current and favourite" mark inside the viewer |

They have no Tailwind class. Write them as RGB channels, or as a reference to another token. The Default and Salon themes show the photo view on the page colours with `"--og-viewer-canvas": "var(--og-canvas)"` and the same for `surface`, `ink`, `muted`, `line` and `mark`, in `variables` only (Salon adds CSS in its stylesheet on top: the bar under the photo, round buttons, the information column from 640px, and it hides the strip and the Full screen button with the hook classes below). `var(--og-…)` values are accepted (`ThemeManager`) and resolved on `:root`, so this one declaration follows dark mode, every palette and an administrator's custom colours. A child of Default or Salon inherits this; one that wants the black viewer sets the five tokens to the core values above and `--og-viewer-mark` to `255 255 255`.

The `og-viewer` class on the root of the photo view (`resources/views/blocks/lightbox.blade.php`) applies them, as `.og-header` does for the header tokens: inside it canvas, surface, ink, muted and line are the viewer's values and `mark` is `--og-viewer-mark`. The tokens with a derived default are declared again there: `--og-field` is the viewer's muted, `--og-on-mark` and `--og-on-primary` its canvas, and `--og-primary` its ink. The viewer's own classes are therefore the normal ones (`text-ink`, `text-muted`, `bg-surface`, `bg-canvas/90`, `text-mark` for a filled favourite heart). The same goes for a view of your own inside the viewer.

Parts of the viewer carry hook classes without styles of their own, so a theme can restyle them from its stylesheet instead of overriding the `lightbox` block:

| Class | Part |
| --- | --- |
| `og-viewer-bar` | Top bar |
| `og-viewer-stage` | Photo area |
| `og-viewer-info` | Information panel |
| `og-viewer-strip` | Strip of photos below the photo |
| `og-viewer-prev`, `og-viewer-next` | Previous and Next buttons |
| `og-viewer-fullscreen` | Full screen button |
| `og-viewer-close` | Close button |

A theme can leave the Full screen button out with `.og-viewer-fullscreen { display: none; }` (`display: none` also removes it from the tab order). The same goes for the strip: `.og-viewer-strip { display: none; }`.

The strip (`og-viewer-strip`, `x-ref="strip"`) is a `role="group"` labelled with the core key "Photos". It shows only when there is more than one item and not in full screen. Its frames are buttons sized by the item's `ratio`: the open one has `aria-current="true"`, `tabindex="0"` and a `ring-mark` ring (the `--og-mark` token), the others have `tabindex="-1"` and 60% opacity, so the strip is one Tab stop and the arrow keys move focus inside it. A favourite shows a heart in `text-mark`. The pictures come from each item's `thumb`.

Layout: the main column (stage, the text below the photo and the strip) and the information panel `og-viewer-info` are siblings in a flex row. In the normal view from `sm` up the panel is a static 20rem column with `bg-surface`; on phones it is a solid bottom sheet. In full screen it is absolute over the photo with `bg-canvas/90`, and only then does the Next arrow move beside the panel.

In full screen the root also has the class `is-full`, and `.og-viewer.is-full` resets the `--og-viewer-*` set to the core black values (`0 0 0`, `26 26 26`, `255 255 255`, `179 179 179`, `51 51 51`, mark `255 255 255`). A theme's viewer colours therefore apply to the normal view only: full screen is black in every theme. The text under the photo is hidden there. A theme can style `.og-viewer.is-full` but should not undo the black.

The state lives in the `ogLightbox` Alpine component (`resources/js/lightbox.js`): `full`, `enterFull()`, `exitFull()` and `onFullscreenChange()`. Where the browser supports it, `enterFull()` also requests the browser's real full screen. The browser keeps Escape for leaving it, so the normal view comes back from the `fullscreenchange` event. Close ends the view and full screen together.

The Previous and Next arrows sit on a round backdrop (`bg-canvas/55` with a `line` ring, `bg-canvas/85` on hover). The "Couldn't save. Try again." message is a centred notice (surface background, 1px `line` ring, `rounded-og`) 24px above the bottom of the photo area; it is still a `role="status"` live region. While a photo loads, the viewer shows `og-spinner` centred in the muted colour.

### Theme tokens

A theme may add tokens of its own. Any key named `--og-{name}` in `variables`, `variables_dark` or a palette is written out like the core tokens (hex turned into RGB channels), so palettes and `css_variable` fields can change it. Use them in the theme's stylesheet; they have no Tailwind class. The Scrapbook theme adds:

| Variable | Used for |
| --- | --- |
| `--og-pop-1` to `--og-pop-4` | Sticker, tape and doodle colours |
| `--og-on-pop` | Text on a sticker colour |
| `--og-print` | Photo frames and notebook paper |
| `--og-paper` | Page background, a CSS image such as `radial-gradient(...)` |

The Default theme adds `--og-cover-ratio`, the shape of its album covers as a CSS `aspect-ratio` value (`3 / 2`; unset means `4 / 3`). Its `cover_ratio` select sets it, and the album-tile and pinned-tile views use it through `aspect-[var(--og-cover-ratio,4/3)]`. The class is in the views and not in `default.css` because a child theme does not inherit its parent's `styles`.

A select field bound to such a token lets administrators pick whole CSS values, for example Scrapbook's paper patterns:

```json
{ "key": "paper", "type": "select", "css_variable": "--og-paper", "default": "", "options": {
    "": "Dotted",
    "none": "Plain"
} }
```

Error pages are rendered without the theme's variables (see [Views](#views)). Give the theme's own tokens fallbacks in its stylesheet with zero specificity, so `theme.json` still wins everywhere else. Dark-mode fallbacks go in `:where(.dark)` the same way, so `variables_dark` still wins on normal pages:

```css
:where(:root) {
    --og-pop-1: 255 79 139;
    --og-on-pop: 43 27 61;
}

:where(.dark) {
    --og-pop-1: 255 120 170;
}
```

### Fonts

The built CSS bundles two typefaces: Hanken Grotesk (the default of `--og-font-sans` and `--og-font-admin`) and Archivo, a variable font (SIL Open Font License, Latin subset, weights 300 to 700, widths 72% to 100%). Both are declared in `resources/css/app.css` (site) and `resources/css/fonts.css` (admin), so any theme can name them in `--og-font-sans`, `--og-font-display` (with `--og-font-display-weight` and `--og-font-display-stretch`, since Archivo has a width axis) and `--og-font-admin`, without shipping a file. The font file and its licence are `resources/css/fonts/archivo-latin-wdth-wght.woff2` and `resources/css/fonts/OFL-Archivo.txt`. Salon uses it, with a narrow cut (`72%`, weight `650`) for headings. Other typefaces need either fonts already on the visitor's device (`system-ui, sans-serif`, `ui-serif, Georgia, serif`) or an `@font-face` in a theme stylesheet with the font files in `assets/`. Never load fonts from a CDN.

Scrapbook self-hosts its fonts: woff2 files in `assets/fonts/` next to the font's licence (`LICENSE-OFL.txt`), and an `@font-face` at the top of the theme's stylesheet with a path relative to that stylesheet, because assets are served at `/themes/{slug}/`:

```css
@font-face {
    font-family: 'My Font';
    font-weight: 100 900;
    font-display: swap;
    src: url('fonts/my-font-latin-wght-normal.woff2') format('woff2');
}
```

Then name the font in `--og-font-sans` (with a system fallback) in `theme.json`. Only the active theme's own `styles` are loaded; a child theme does not inherit its parent's stylesheets, so list every stylesheet it needs.

### Type scale

Views use the token scale, not Tailwind's default sizes:

| Class | Size / line height | Used for |
| --- | --- | --- |
| `text-micro` | 12px / 16px | Badges and small avatar initials |
| `text-caption` | 14px / 20px | Small text, buttons (`.og-btn`) |
| `text-body` | 16px / 25.6px | Running text |
| `text-title` | 20px / 28px | Section titles |
| `text-heading` | 32px / 38px | Page titles |
| `text-display` | `clamp(2.5rem, 1.9rem + 1.5vw, 3.25rem)` / 1.1, letter-spacing -0.025em | Large titles such as a landing page: 40px on phones, 52px at 1440px. Core's landing title (`blocks/partials/landing-copy`) uses it |

Use `text-caption` instead of `text-sm` in new theme views. Add `og-display` to a title that should follow the `--og-font-display*` tokens.

Long words do not overflow: `body` has `overflow-wrap: break-word`, and `h1`, `h2`, `h3`, `label`, `.og-btn` and the `callout` component use `overflow-wrap: anywhere`. Below 640px they also hyphenate (`hyphens: auto`), which relies on `<html lang>`; wider screens do not hyphenate.

### Tailwind classes in theme views

Built assets ship with each release, and Tailwind only compiles classes it finds in `resources/views` and `themes/**` at build time. A theme installed later may only use classes that already exist in the build. To be safe, style a theme's own markup with the tokens and `og-*` classes, or with plain CSS in a stylesheet listed in `styles`:

```css
.polaroid-frame {
    background: rgb(var(--og-canvas));
    border-radius: var(--og-radius);
    box-shadow: 0 0 0 1px rgb(var(--og-line));
}
```

The classes `text-sm`, `text-lg`, `text-xl` and `text-2xl` are safelisted in `tailwind.config.js`, so themes and plugins written against earlier releases keep them even though core no longer uses them. New views should use the [type scale](#type-scale).

## Palettes

A palette is a named set of tokens. When an administrator picks it in a `palette` field, its `variables` and `variables_dark` are applied over the theme's own. A palette may set any token, not only colours. The Default theme's "Experimental" palette also sets `--og-radius`, `--og-font-sans` and the [header colours](#header-colours):

```json
"palettes": {
    "neutral": { "label": "Black and white" },
    "exp": {
        "label": "Experimental",
        "variables": { "--og-primary": "#FF5C35", "--og-on-primary": "#221512", "--og-radius": "14px", "--og-font-sans": "ui-serif, Georgia, serif" },
        "variables_dark": { "--og-primary": "#FF7A5A", "--og-on-primary": "#181210" }
    }
}
```

The palettes of the bundled themes keep a text contrast of at least 4.5:1 (WCAG AA) in light and dark mode, for text and muted text on the page and the header, and for text on primary and danger. `tests/Feature/System/ThemePaletteContrastTest.php` checks this; hold your own palettes to the same ratio.

Fields bound to a CSS variable (`css_variable`) are applied after the palette, so an administrator's explicit choice wins. Give such a field an empty option (`"": "From the palette"`) as its default to let the palette decide until the administrator picks something.

A `select` field may also carry `css_variables`, a map from option value to the set of variables that option writes, so one choice can set several tokens:

```json
{ "key": "viewer", "type": "select", "default": "", "options": { "": "From the theme", "dark": "Dark" },
  "css_variables": { "dark": { "--og-viewer-canvas": "#000000", "--og-viewer-ink": "#FFFFFF" } } }
```

The Default theme's `photo_view` field is a real example: "Always dark" (`dark`) sets all six `--og-viewer-*` tokens to the core black values, and the empty option leaves the theme's page colours. Salon has two more: `photo_view` sets the same six tokens (its `--og-viewer-mark` is `var(--og-viewer-ink)`), and `heading_font` ("Serif") sets `--og-font-display` to `ui-serif, Georgia, 'Times New Roman', serif` and `--og-font-display-weight` to `400`, leaving `--og-font-display-stretch` alone, because serif faces have no width axis.

The chosen option's entry is applied like `css_variable`: into the light variables only (they also apply in dark mode unless `variables_dark` or a palette's dark variables set the same token), after the palette and after the field's own `css_variable`, so the map wins over both. An option without an entry sets nothing; an empty-value option may have one. Values are written like other variables (hex becomes RGB channels, `var(--og-...)` and plain CSS values pass). A field hidden by `visible_if` applies nothing.

## Views

Any view under `resources/views` can be replaced by a file with the same relative path in the theme's `views/` folder. A child theme's views win over its parent's, and both win over core.

The same folder also reaches the parts of the site that do not come from `resources/views`:

| Theme path | Replaces |
| --- | --- |
| `views/errors/{status}.blade.php` | Error pages. Core ships 403, 404, 419, 429, 500 and 503 |
| `views/offline.blade.php` | The page the installed app shows without a connection. It is kept on the device, so it must not show anything personal |
| `views/vendor/{namespace}/...` | Views of a package, the same path Laravel uses for published views, for example `vendor/notifications/email.blade.php` |
| `views/vendor/mail/html/...` and `views/vendor/mail/text/...` | E-mail layout and components (`button`, `header`, `footer`, `themes/default.css`, ...) |

An error page may be shown because the database is unavailable. Core's 403, 404, 419 and 429 pages are short views around `<x-notice>` (the guest layout with a **Go to the gallery** button), because they only happen in a working application. The 500 and 503 (maintenance) pages must stay self-contained: static markup and the theme's own CSS, with no database, site or theme settings, `route()` or DB-backed components (core's use `url('/')` and the built core stylesheet). Core's two views also carry a small inline script before `@vite` that reads `localStorage` `filament:theme:mode` (`dark`, `light` or `system`, otherwise `prefers-color-scheme`) and toggles the `dark` class on `<html>`, the key the site and the setup wizard use, so they follow the visitor's light or dark choice with core's colours. Any self-contained theme error page, meaning one not built on `<x-notice>` or the layout (a replaced `errors/500` or `errors/503`, or Scrapbook's `errors/404`), should copy the script, or it stays light in dark mode (inline scripts are allowed, the CSP sets no `script-src`). A theme can override any of them with `views/errors/{status}.blade.php`. An album that a logged-in person may not see has its own page, `albums/forbidden.blade.php`, which themes override like any other view; it gets no album data on purpose.

Album, password and page views pass search engine and link preview details to the layout (`<x-app-layout :meta="$meta">`). Keep that attribute when you override them, and include `partials.page-meta` in the `<head>` of a layout you replace (see [Search engines and link previews](../internals/search-engines.md)).

A theme that replaces `auth/register.blade.php` or `auth/forgot-password.blade.php` should put `<x-honeypot />` inside the `<form>`, next to `@csrf`. Without it the form still works, but it has no [spam trap](../architecture/security.md#spam-trap).

Prefer overriding a block (see [Blocks](blocks.md)) to overriding a whole page view: blocks are smaller and keep working when core pages change.

### Shared components

Core's pages use these Blade components. Use them in your own views, so forms and notes look and read like the rest of the site; like any view, they can be replaced under `views/components/`.

| Component | What it renders |
| --- | --- |
| `<x-field name label>` | A label, input, hint and error tied together for screen readers. Optional `hint`, `id` (default: the name) and `bag` (the error bag to read, default `default`). Other attributes such as `type` or `required` go to the input; with a slot, the `<option>` elements, it renders a select |
| `<x-choice name value label description>` | A radio shown as a card; optional `checked`. Other attributes such as `x-model` go to the radio |
| `<x-section-heading title>` | The heading of a section, with an optional line below it (`text` or the slot). Other attributes go to the heading |
| `<x-saved-note for>` | A note beside a Save button that fades after two seconds, shown when the session status is `for` (a string or a list). The slot replaces the text "Saved." |
| `<x-notice title heading>` | A whole page that only tells visitors something (the slot) and links back to the gallery, in the guest layout |
| `<x-back-link href>` | A chevron and the name of the page above (the slot), for the top of a page header |
| `<x-callout>` | A box that warns before something risky or destructive (the slot). Attributes such as `class` or `x-show` go to the box |
| `<x-cover-image photo sizes focus>` | The cover of a tile: the thumbnail of `photo` (a `Photo` or null) with its `srcset` and loading attributes, or the slot (a placeholder) when there is no photo or file. `sizes` (default `100vw`) says how wide your layout shows it, `focus` takes [`Album::coverFocusStyle()`](#album-covers). Other attributes such as `class` go to the `<img>`; pass the focus as `focus`, not as `style` |
| `<x-header-frame>` | The `<header class="og-header">` of a header layout, with the phone menu's `open` state and [behaviour](#overlays-and-actions). Add classes of your own and include `blocks.partials.menu-button` and `blocks.partials.menu-panel` inside; the focus handling finds them by `id="site-menu"` on the panel and `aria-controls="site-menu"` on the button, so keep both if you replace a partial |

```blade
<x-field name="email" type="email" :label="__('E-mail')" :value="old('email')" required />

<x-field name="locale" :label="__('Language')">
    <option value="en">English</option>
    <option value="de">Deutsch</option>
</x-field>
```

Two more components expect something from the view that uses them:

- `<x-dropdown>`: a trigger of your own, for example in an account menu, should tell screen readers whether the menu is open, with `<button type="button" aria-expanded="false" :aria-expanded="open">`.
- `<x-modal name="...">`: the dialog is named by the element with the id `{name}-title` in its slot, so give its heading that id. It draws its own close button in the top end corner, so keep the heading clear of it (core uses `class="pe-10"` on `x-section-heading`).

### Overlays and actions

Keep this behaviour when you override or add to these parts of the site:

| Overlay | Closes with | Focus |
| --- | --- | --- |
| `<x-modal>` (confirmations) | Close button, Escape, a click outside | Tab stays inside; add the `focusable` attribute so the focus moves to the first control on opening. On closing it returns to what opened the dialog |
| `<x-crop-dialog>`, `<x-focus-dialog>` | Close button, Cancel, Escape; not a click outside, because a drag may end there | Kept inside by the browser (see [Image dialogs](../internals/admin-ui.md#image-dialogs)) |
| Photo viewer (`lightbox` block) | Close button, a click on the dark background beside the photo (not after a swipe), Escape (an open "i" panel closes first) | Starts on the close button, Tab stays inside, closing returns to the clicked photo |
| `<x-dropdown>` (account menu) | Escape, a click outside or in the menu | Escape returns it to the trigger if it was in the menu |
| Phone menu of the header | The menu button, Escape, a click or tap outside the header | Moves to the first link or button on opening, not trapped; Escape returns it to the menu button if it was in the menu |

`<x-modal>` and the photo viewer are modal dialogs (`role="dialog"`, `aria-modal="true"`); give modal overlays of your own the same, a visible close button and Escape.

A replaced `lightbox` block needs `x-ref="viewer"` on its dialog root, otherwise Tab leaves the viewer (only its visible links and buttons are cycled). Keep `x-ref="close"` on the close button and `@keydown.window="onKey($event)"` on the root as well.

Actions follow a few rules:

- In a dialog footer, Cancel comes before the confirm button, both at the end; a reset action sits at the start. Use `<x-danger-button>` to confirm only when something is lost.
- A replaced `crop-dialog` or `focus-dialog` keeps `og-btn-secondary` on Cancel and `og-btn-primary` on the confirm button, next to `og-dlg-btn`, so the theme's button styles apply to them on the site.
- Ask for confirmation when data is lost or other people are affected, as the admin does for the same action.
- A page below another one shows the way back at the top of its header with `<x-back-link :href="...">` and the name of the page above as its slot.

## Stacking, spacing and photo overlays

On the site, a sticky header sits at `z-40`; dialogs, the photo viewer and dropdown menus at `z-50`.

Core's views space things by role: `mt-14` / `space-y-14` between the parts of a page, `mt-8` before a section, `mt-4` or `mt-6` between blocks. Buttons are `px-4 py-2` (`og-btn`); full-width form buttons add `py-2.5`, and the landing page's buttons use `px-5 py-2.5`.

White on photos uses opacity steps. The second landing button on a photo is `bg-white/10 ring-white/50 hover:bg-white/25`. The photo viewer does not: it uses the tokens through `og-viewer` (`text-ink`, `text-muted`, `bg-surface`; see [Photo view tokens](#photo-view-tokens)).

## Blocks

Pages are built from blocks such as `site-header`, `album-grid` or `photo-grid`. A theme changes a block by shipping its own `views/blocks/{name}.blade.php`, or adds layouts (variants) as `views/blocks/{name}/{variant}.blade.php` and picks one in `theme.json` (`blocks`) or with a settings field (`"block": "{name}"`).

The list of blocks with their props, how a variant is chosen, the variants of the Default theme and how core adds a new block are described in [Blocks](blocks.md).

### Album covers

Admins can set a focus point on a cover photo, the spot that must stay in view wherever the photo is cut (see [Media library](../internals/media-library.md#covers)). Draw the cover of a tile with [`<x-cover-image>`](#shared-components). An `album-tile` override that fills a box with the cover (`object-fit: cover`) should pass it `Album::coverFocusStyle(float $boxRatio)` as `focus`, where `$boxRatio` is the width divided by the height of the box the image fills:

```blade
<div class="overflow-hidden" style="aspect-ratio: 3 / 2">
    <x-cover-image :photo="$album->coverPhoto" :focus="$album->coverFocusStyle(3 / 2)" sizes="(min-width: 640px) 34vw, 50vw" class="h-full w-full object-cover">
        {{-- placeholder shown without a cover --}}
    </x-cover-image>
</div>
```

- The method returns `object-position: X% Y%;`, or null when there is no focus point for the current cover (or it is the middle). Keep `object-fit: cover` as the fallback, as above.
- Pass the real shape of your tile: the Default theme uses the ratio of its `cover_ratio` setting (`4 / 3` unless the administrator picks another), the Scrapbook theme's square polaroid uses `1`. Default's `album-tile` reads `Theme::option('cover_ratio')` (`w / h`, empty means `4 / 3`) and passes the matching number to `coverFocusStyle()`; a child theme that overrides `album-tile` should do the same, and size the box with `aspect-[var(--og-cover-ratio,4/3)]` so the box and the focus point agree. The photo's own ratio is read from the cover (`Photo::aspectRatio()`), so the same point works for every shape.
- The focus point is never cropped out of the file; nothing else is needed on the box.
- A theme that shows the whole cover (for example a lightbox or a hero) does not call it.

A tile marks a password album with a lock while `$album->showsPasswordLock(auth()->user())` is true: the album has a password and this person would be asked for it.

## Settings

`settings` is a list of sections, each with fields. The admin builds the form from it (`App\Filament\Pages\ThemeSettings`); core never hard-codes theme options.

```json
"settings": [
    {
        "key": "login",
        "label": "Login",
        "description": "Optional text under the section title.",
        "fields": [
            { "key": "auth_layout", "type": "layout", "label": "Layout", "block": "auth-shell", "default": "polaroid", "options": { "default": "Centered", "polaroid": "Polaroid frame" } },
            { "key": "polaroid_tilt", "type": "toggle", "label": "Tilt the frame", "default": true, "visible_if": { "auth_layout": "polaroid" } }
        ]
    }
]
```

Field types:

| Type | Stores | Notes |
| --- | --- | --- |
| `text`, `textarea` | String | |
| `toggle` | Boolean | |
| `select` | Option key | Needs `options`. Shown as picture cards when `previews` covers every option (see [Option pictures](#option-pictures)); typeface selects always are. |
| `layout` | Option key | Like `select`, shown as buttons (picture cards when `previews` covers every option). Use with `block` to choose a block variant. |
| `image` | Photo id (integer, null when empty) | A photo chosen in the same picker as album covers (`MediaPickerField`): any photo the person may see, or a new upload, which goes to their private "Site images" album (`Album::siteImages()`, upload target `site-images`). `Theme::option($key)` returns the id; `Theme::image($key)` returns a URL. `max_kb` no longer applies. |
| `pages` | List of page IDs | Read with `Theme::pages()`, which skips drafts and pages the visitor may not see. |
| `tags` | List of tag IDs | A searchable multi-select of all tags, kept in the order picked. Read with `Theme::option($key, [])` and look the ids up yourself, for example to filter the `$tags` of the home view (see `themes/default/views/albums/index.blade.php`). |
| `palette` | Palette key | Options come from `palettes`. Each option shows a swatch drawn by core (see [Palette swatches](#palette-swatches)). |
| `colors` | Light and dark hex per token | Needs `tokens`, for example `["primary", "canvas"]`. `field` and `mark` are valid tokens (labelled "Field borders" and "Marks"); Default and Scrapbook list both, Salon only `field`. The header tokens are valid too: `header-canvas`, `header-ink` and `header-line` (labelled "Header background", "Header text" and "Header lines"), and also `header-surface` and `header-muted`, which no bundled theme lists. Default lists `header-canvas`, `header-ink` and `header-line`, Salon `header-canvas` and `header-ink`, Scrapbook none |
| `css` | CSS | Added to every site page, escaped so it cannot leave its style tag |

Optional field keys: `label`, `help`, `default`, `visible_if` (`{"other_key": value}`), `block` (the field picks that block's variant), `css_variable` (the value is written to that `--og-*` variable), `css_variables` (a `select` field: per option, the variables that option writes, see [Palettes](#palettes)), `previews` (a `select` or `layout` field: a picture per option, see [Option pictures](#option-pictures)) and `accents` (a `palette` field: see [Palette swatches](#palette-swatches)).

A choice is saved as the option's string key. A submitted empty choice keeps the saved value instead of clearing it.

Give every section a `key`: child themes match sections by it. Texts (section `label` and `description`, field `label` and `help`, option and palette names, the theme's `name` and `description`) are shown as written, or translated when they are a key in the theme's namespace, such as `"label": "theme-polaroid::settings.sections.login"`. See [Languages and translations](translations.md#writing-themes).

### Option pictures

The settings page shows a `select` or `layout` field as small picture cards, 8:5 each, when the field has a `previews` map from option value to an SVG path relative to the theme's `assets/` folder. The card of the saved option has a dark ring and a bold name; clicking it again keeps it picked. The pictures show the saved settings and do not follow unsaved changes elsewhere on the page.

```json
{ "key": "footer_layout", "type": "layout", "label": "Layout", "block": "site-footer", "default": "default",
  "options": { "default": "One line", "columns": "Columns", "none": "No footer" },
  "previews": { "default": "previews/footer-layout-one-line.svg", "columns": "previews/footer-layout-columns.svg", "none": "previews/footer-layout-no-footer.svg" } }
```

The pictures are used only when there is one for every option. If one is missing, not an SVG or fails the rules below, the whole field stays a dropdown (`select`) or plain buttons (`layout`). `ThemeManager::optionPreview(string $slug, array $field, string $option): ?string` returns the SVG text or null. It looks through the theme's parent chain, child first, so a child theme can ship its own picture for an option it adds. The bundled themes keep theirs in `themes/{slug}/assets/previews/`, named `{field-key}-{option}.svg`.

The SVG is inlined into the admin page, so a file is ignored unless it:

- starts with `<svg`;
- has no `<style>`, `<script>` or `<foreignObject>`;
- has no `id=` attribute and no `on…=` event attribute.

Give it a `viewBox` (for example `viewBox="0 0 160 100"`) and no fixed width or height; the card scales it. Draw with the admin's classes instead of colours, so the picture follows light and dark mode. They are defined at the end of `resources/css/admin.css`, which also says which one fills and which one strokes:

| Class | Draws |
| --- | --- |
| `sk-paper`, `sk-surface`, `sk-ink`, `sk-text` | Fills: the page, a sheet on it, strong text and normal text |
| `sk-photo`, `sk-photo-ridge`, `sk-tile` | Fills: a photo, the hills in it and an album tile |
| `sk-shade`, `sk-shade-ridge` | Fills: a dark photo and its hills |
| `sk-line` | Fill in the border colour |
| `sk-outline` | Outline only (stroke, no fill) in the border colour |
| `sk-white`, `sk-white-soft`, `sk-black` | Fills that stay white, faded white or black, for text on a photo |
| `sk-white-outline` | White outline only |
| `sk-cursor`, `sk-tape` | Fills: a pointer and a strip of tape |
| `sk-dots`, `sk-rules` | Strokes: dotted paper and ruled lines |

Plain `fill` attributes are allowed too. Salon's colour sketch of "Photographs in" uses them, and its black and white one adds `style="filter:grayscale(1)"` to the root element.

A child theme's `previews` merge per option over its parent's, like `options` and `css_variables`.

### Typeface and palette cards

Two kinds of field get their cards from core, so they need no files and no `previews`:

- A `select` whose options write `--og-font-sans` or `--og-font-display` (through `css_variables` or `css_variable`) shows "Aa" and the sample "Summer by the lake" in each option's font.
- A `palette` field shows a swatch of each palette's light and dark colours side by side, drawn from the palette's values (the administrator's own colours are left out).

#### Palette swatches

The bottom row of a swatch shows two tiles in the line colour. To show other colours there, list up to four CSS variable names in `accents` on the `palette` field. Scrapbook shows its tape colours:

```json
{ "key": "palette", "type": "palette", "label": "Tape colours", "accents": ["--og-pop-1", "--og-pop-2", "--og-pop-3", "--og-pop-4"] }
```

### Reading settings

Values are stored per theme in the `settings` table (`theme.options.{slug}`). Read them in Blade:

```blade
@php($tilt = \App\Support\Theme::enabled('polaroid_tilt'))
<img src="{{ \App\Support\Theme::image('auth_image') }}" alt="">
{{ \App\Support\Theme::option('auth_caption', 'Welcome') }}
@foreach (\App\Support\Theme::pages('footer_pages') as $page) ... @endforeach
```

`Theme::image($key)` returns the URL of the chosen photo, or null. For a photo it is the route `theme.photo` (`/theme-photos/{photo}/{conversion?}`, served by `ThemeAssetController::photo()`), which answers every visitor, even for a photo in a private album, but only while the photo id is one of the active theme's `image` fields (`ThemeManager::imagePhotoIds()`); choosing a photo in a theme's settings therefore publishes it on the site, and only there. GPS data is stripped for people who may not edit the photo (`PhotoLocation::isHiddenFrom()`). A value saved by an older version is a path on the `local` disk: `Theme::image()` still returns its `theme.upload` URL, and the settings field says "An image uploaded earlier is still shown. Choose one here to replace it."; saving a photo id replaces the value and deletes the old file. An old image cannot be cleared without replacing it.

The core fallback blocks read a few well-known keys, so a theme that declares them gets that behaviour for free: `header_pages`, `header_mode_toggle`, `header_sticky`, `footer_text`, `footer_pages`, `landing_heading`, `landing_text` and `landing_show_register`.

## Child themes

A theme with `"parent": "{slug}"` builds on another theme (up to five levels):

- views and block variants: the child's files win, everything else comes from the parent;
- `variables`, `variables_dark` and `palettes`: merged, the child wins per key;
- `settings`: merged over the parent's form.

Settings merge like this:

- sections match by `key`, or by `label` when they have no key; fields match by `key`;
- a matching section or field takes the child's attributes over the parent's, and a field's `options` are added to the parent's; its `css_variables` and `previews` merge per option the same way (the child's entry for an option replaces the parent's entry for that option, the parent's other entries stay, and `{}` leaves an option setting nothing);
- new sections and fields are added at the end;
- `"remove": true` drops the parent's section or field.

This child of the Default theme adds a login layout with its own option, renames a section and drops the custom CSS editor:

```json
{
    "name": "Polaroid",
    "parent": "default",
    "settings": [
        {
            "key": "auth",
            "label": "Photo booth login",
            "fields": [
                { "key": "auth_layout", "default": "polaroid", "options": { "polaroid": "Polaroid frame" } },
                { "key": "polaroid_tilt", "type": "toggle", "label": "Tilt the frame", "default": true }
            ]
        },
        { "key": "custom_css", "remove": true }
    ]
}
```

Together with `views/blocks/auth-shell/polaroid.blade.php`, the login layout buttons now show Centered, Form and image, Form on an image and Polaroid frame.

Saved values belong to one theme: a child theme starts from the field defaults, not from the values saved for its parent.

## Wording

`lang/{locale}.json` overrides any text core writes with `__()`, keyed by the English text, in any language core ships:

```json
{
    "Albums": "Galleries",
    "My albums": "My galleries",
    "This album has no photos yet.": "Nothing here yet."
}
```

Theme files win over core, and a child theme over its parent. Use this instead of copying a view just to change its words. New user-facing text in core is always written with `__()` so themes can change it this way.

The theme's own texts (its settings form, words in its own views) belong in `lang/{locale}/{group}.php` under the namespace `theme-{slug}`, not in the JSON file. A child theme changes its parent's texts with `lang/vendor/theme-{parent}/{locale}/{group}.php`. Details: [Languages and translations](translations.md).

## Upgrading themes

Recent changes that affect existing themes:

- **Salon** has two new settings sections, `landing` (label "Landing page") and `auth` ("Login and registration"), with the `layout` fields `landing_layout` and `auth_layout` and the fields `landing_heading`, `landing_text`, `landing_image`, `landing_show_register`, `auth_image` and `auth_caption`. They come with the block variants `views/blocks/landing/{split,cover}.blade.php` and `views/blocks/auth-shell/{split,cover}.blade.php`; the landing variants include core's `blocks.partials.landing-copy`. The new classes in `salon.css` are `.sl-landing-split`, `.sl-landing-hero`, `.sl-landing-copy`, `.sl-auth-split`, `.sl-auth-figure`, `.sl-auth-cover`, `.sl-auth-panel` and `.sl-print` (a photograph shown whole, with the photo filter like `.sl-hero-img`). The landing `cover` variant uses `.sl-hero`, so the transparent header rule (`body:has(.sl-hero)`) applies to it. Nothing changes for a site that keeps the default layouts. A child theme of Salon that overrides `landing` or `auth-shell` should check these variants. The German label of Salon's `home` section changed from "Startseite" to "Albenübersicht", because "Startseite" now names the landing page, as in core and the Default theme; a child theme that overrides Salon's `lang/de/settings.php` should check its labels. Salon also has the fields `heading_font` (in `colours`, `--og-font-display`) and `photo_view` (in `albums`, `--og-viewer-*`), both `select` fields with `css_variables`; Serif and Always dark are the only options that set variables, so a site that keeps the defaults looks as before. A child theme that restyles Salon's headings should set the display tokens rather than a font in its stylesheet, or Serif is overridden.
- A `select` field may carry `css_variables`, a map from option value to the variables that option sets (see [Palettes](#palettes)). Default uses it for its `photo_view` field; existing themes need no change.
- The `colors` field accepts the header tokens (`header-canvas`, `header-ink`, `header-line`, `header-surface`, `header-muted`), and a picked header background derives the other header tokens (see [Header colours](#header-colours)). Default lists three of them and Salon two; Salon's `.sl-header` now has the background `rgb(var(--og-header-canvas))`. A child theme that restyles the header needs no change; a theme that wants the pickers adds the tokens to `tokens`.
- **Salon** is restyled (grey wall, square corners, Archivo, covers shown whole and centred in square cells without a mat, a photo view in the page colours with the bar under the photo). Core now ships Archivo (see [Fonts](#fonts)), and Salon no longer ships Jost: `themes/salon/assets/fonts` is gone. A child theme of Salon that named `'Jost'` in `--og-font-sans` must ship its own font file and `@font-face`, or it falls back to the system font. The palette key `white` now means the grey wall (label "Grey wall", the default; a white option is no longer offered) and `linen` is a warm stone wall (canvas `#DCD8CF`) that keeps the dark grey wall in dark mode. A saved `white` simply shows the grey wall, and no setting migrates. A child theme that sets its own canvas for `white` or `linen` should check its colours, and one that restyled Salon's lightbox should check the new layout (see [Photo view tokens](#photo-view-tokens)).
- The Default theme now has the "contact sheet" look: grey `--og-canvas`, white `--og-surface`, its own `--og-field`, `--og-mark` (red), `--og-on-mark` and `--og-danger`, `--og-radius-photo: 0px`, `--og-mark-shape` and `--og-mark-tilt`, and a light photo view through `--og-viewer-*` set to `var(--og-*)` (see [Photo view tokens](#photo-view-tokens)); Moss and Experimental set field borders and a mark in their own colours. Its stylesheet adds white fields, a white viewer bar and arrows, and a hand-drawn ring on the strip's `aria-current` frame. A child theme of Default inherits all of this; to keep the old black photo view, set the `--og-viewer-*` tokens to the core values. Full screen stays black.
- A theme whose `colors` field lists `mark` in its `tokens` gets `--og-on-mark` picked automatically for a custom mark; nothing to change. Add `field` and `mark` to `tokens` to let administrators pick them.
- The admin's selection mark (ring and tick of a selected photo in the media library, an album's photos, the picker and the face grid) now uses `--og-mark` and `--og-on-mark` instead of ink and the accent, and the admin's field outlines and off switch track use `--og-field` (a little darker than before: at least 3:1). Themes with an ink accent look the same; a theme with a coloured accent now sees the tick in `--og-mark` (ink by default). New admin-only tokens `--og-font-admin`, `--og-radius-photo`, `--og-photo-mat`, `--og-mark-shape`, `--og-mark-tilt` and `--og-selected-photo-scale`, all with defaults (see [Admin-only tokens](#admin-only-tokens)), so no theme has to change.
- The landing title in `blocks/partials/landing-copy` now uses `text-display og-display` instead of arbitrary sizes (same size as before: 40px on phones, 52px at 1440px), so it follows the `--og-font-display*` tokens, and the lead under it uses `text-title leading-relaxed` instead of `text-lg` (20px instead of 18px). The partial is used by core's `landing` block, Scrapbook's landing and the Default theme's `landing/split` and `landing/cover`. A theme that replaces `blocks/partials/landing-copy` should copy the change. The 500 and 503 error views now follow dark mode through an inline script (see [Views](#views)); a theme that replaces them should copy it.
- The photo view (`lightbox` block) now has the root class `og-viewer`, which swaps the page tokens for the `--og-viewer-*` tokens (see [Photo view tokens](#photo-view-tokens)). It no longer uses `bg-black`, `text-white`, `text-white/85|70|50`, `bg-white/10`, `bg-black/90`, `decoration-white/40` or `focus-visible:outline-white`, but `text-ink`, `text-muted`, `bg-surface`, `bg-canvas/90` and `decoration-muted`; the faint labels are now muted (179 179 179) and a filled favourite heart is `text-mark`. A theme whose CSS restyled the lightbox through `.bg-black` or `.text-white` selectors should set the viewer tokens or use the new hook classes (`og-viewer-bar`, `og-viewer-stage`, `og-viewer-info`, `og-viewer-prev`, `og-viewer-next`, `og-viewer-close`). Previous and Next sit on a round backdrop without a drop shadow, the save error is a centred notice, a loading photo shows the new `og-spinner`, and the tooltip of a button in the viewer is appended inside `.og-viewer` and takes its colours. A theme that replaces the `lightbox` block should add `og-viewer` to its root.
- The photo view has a **Full screen** button (hook class `og-viewer-fullscreen`, new core key "Full screen") and a root class `is-full` while it is on; `.og-viewer.is-full` resets the `--og-viewer-*` tokens to black, so full screen is black in every theme (see [Photo view tokens](#photo-view-tokens)). A theme can hide the button with `.og-viewer-fullscreen { display: none; }`. A theme that replaces the `lightbox` block should keep the button and the `is-full` binding (`full`, `enterFull()`, `exitFull()` and `onFullscreenChange()` in `resources/js/lightbox.js`). With the information panel open in full screen, the Next arrow now sits beside the panel, not under it.
- The photo view has a strip of photos below the photo (hook class `og-viewer-strip`, see [Photo view tokens](#photo-view-tokens)). The lightbox items from `App\Support\PhotoGridItems`, the `albums.photos` route and `App\Filament\RichEditor\GalleryBlock` now carry `thumb` and `ratio`; a theme or plugin that passes its own items with more than one photo to `ogLightbox(...)` should include `thumb` (and `ratio`, default 1). The information panel `og-viewer-info` is now a sibling of the main column in a flex row: a static `bg-surface` column of 20rem from `sm` up in the normal view, still absolute over the photo (`bg-canvas/90`) in full screen. A theme that replaces the `lightbox` block should add the strip or leave it out on purpose, and a theme that styled `og-viewer-info` as an overlay should check the new column layout.
- Icon-only buttons (`og-icon-btn`) now show a tooltip from `aria-label` or `data-tooltip` (`resources/js/tooltip.js`, styled by `.og-tooltip`), and core's icon buttons no longer have a `title`. Remove `title` from your own `og-icon-btn` buttons, or the browser shows a second tooltip (see [Tokens](#tokens) for the classes). The site name next to the logo now uses `og-display text-body`, so a theme that sets `--og-font-display` (Scrapbook does) also changes its face. In core's `pagination` block the current page is filled with `primary` and `on-primary` and set semibold, and the shadow under the page numbers is gone; the bundled themes have their own pagination views and are unchanged. `<x-back-link>` has a 20px chevron aligned to the first line of the label and is at least 24px tall (44px on phones).
- Core's `album-header` block no longer wraps the title block and the actions in a `flex-wrap items-end justify-between` row: the title block takes the full width, and the visibility pill (shown when the album is not public) and the buttons (`albums.partials.actions`) follow in one `mt-3 flex flex-wrap items-center gap-3` row under the description, rendered only when there is a pill or a button. A long unbreakable word in the description no longer widens the header past a phone screen. A theme that overrides `album-header` and kept the old wrapper keeps working; Salon and Scrapbook are unchanged. Core's `album-tile` and `pinned-tile` now show the Heroicons outline "photo" icon (`h-10 w-10 text-muted`) as the empty cover of an album without photos or of Favorites without photos yet, in place of the faint rectangle; the Default theme's own tiles are unchanged.
- `.og-checkbox` and the new `.og-radio` draw the checked mark as a `::before` mask in `--og-on-primary` over a `--og-primary` fill, and checked, both have `background-image: none`. Theme CSS that restyled a checked checkbox through `background-image` no longer shows; set `--og-primary` and `--og-on-primary` instead. `.og-input` now has the `field` border, an ink focus ring and a disabled look (see [Tokens](#tokens)). `<x-choice>` radios carry `og-radio`; a theme that replaces `components/choice` should add it.
- New tokens `--og-field`, `--og-mark` and `--og-on-mark` (Tailwind `field`, `mark`, `on-mark`) and the photo view tokens `--og-viewer-*`, all with defaults in `resources/css/tokens.css`, so no theme has to change (see [Tokens](#tokens) and [Photo view tokens](#photo-view-tokens)). The `text-caption` step is now 14px with a 20px line height (it was 13px). The Default theme already used 14px and its override was removed; Salon, Scrapbook and any theme without its own `.text-caption` rule get the 1px larger caption.
- New font sizes `text-micro` and `text-display`, new tokens `--og-font-display`, `--og-font-display-weight` and `--og-font-display-stretch` and the class `og-display` (see [Type scale](#type-scale) and [Tokens](#tokens)). Core views, the bundled themes and the face-tagging plugin now use `text-caption` instead of `text-sm`; small avatar initials and the notification badge are 12px (`text-micro`). A theme that already sets `--og-font-display` (Scrapbook does) now also changes core's page and section titles. A stylesheet rule such as `h1 { font-weight: 300 }` still does not change core headings (`font-semibold` won before, `og-display` wins now): set `--og-font-display-weight` instead. Long words now wrap, and hyphenate on phones. The classes `text-sm`, `text-lg`, `text-xl` and `text-2xl` stay in the shipped CSS through a safelist, so existing views keep working.
- Core now has error views for 404, 419, 429, 500 and 503 next to 403 (see [Views](#views)); a theme without its own `views/errors/` gets them. `app.js` adds a submit guard to every POST form: while it is sent, `aria-busy="true"` is set on its submit button, which keeps its colour and shows a turning ring (see the `og-*` classes under [Tokens](#tokens) above). Forms that already cancel the submit, have a `target` or carry `data-no-busy` are skipped. `.og-input` shows the danger border when `aria-invalid="true"`. The global `tnum` was removed from `html`: use `tabular-nums` where digits must line up. The `empty-state` block keeps its props, and core now passes an action in its slot (a **Browse albums** button). Busy buttons no longer fade to 60% opacity and `load-more` no longer adds `opacity-40`: a busy `og-btn*` keeps its colour and shows a ring drawn with `::before`, so do not use `::before` on those classes. The core `empty-state` block now shows a 40px `rectangle-stack` Heroicon (`text-muted`, `aria-hidden`) above the message, and the message is `text-ink`; a theme that replaces `empty-state` is not affected.
- **Default 3.0.0 and Scrapbook 2.0.0** are the former "Default 2" and "Scrapbook 2" looks; the `-2` folders no longer exist. A child theme of `scrapbook` loses its old views, the `scrapbook-doodles` partial and the core-copy overrides in `lang/{en,de}.json`, so it must use the new views and the `theme-scrapbook::` texts. Default's defaults changed (`header_sticky` on, `album_grid_layout` `three`, `--og-line` `#E8E8E8`). Saved settings are kept where the keys still match, others fall back to the defaults.
- **`image` fields store a photo id** instead of a path (see [Settings](#settings)): read it with `Theme::option()` (an integer) or `Theme::image()` (a URL), and do not read the file yourself. `max_kb` is ignored.
- [Two-factor sign-in](../architecture/security.md#two-factor-sign-in): a theme that replaces `profile/edit.blade.php` should include `profile.partials.two-factor`, or people cannot set it up. The code page is the new view `auth/two-factor-challenge.blade.php`, which uses the guest layout.
- Sign-up and "Forgot password?" have a [spam trap](../architecture/security.md#spam-trap). A theme that replaces `auth/register.blade.php` or `auth/forgot-password.blade.php` should add `<x-honeypot />` inside the form; until then that form works as before, without the trap.
- New [shared components](#shared-components) `<x-cover-image>` and `<x-header-frame>` and the method `Album::showsPasswordLock()` (see [Album covers](#album-covers)); core's and the bundled themes' `album-tile`, `pinned-tile` and `site-header` views use them. Overrides of these blocks that work this out themselves keep working, but do not follow later changes in core until they use them too.
- The footer buttons of `components/crop-dialog` and `components/focus-dialog` now carry `og-btn-secondary` (Cancel) and `og-btn-primary` (confirm). A theme that replaces one of them should add these classes: `.og-dlg-btn.is-primary` is now styled in the admin only, so without `og-btn-primary` the confirm button looks like a plain one on the site.
- A theme's `--og-danger` (light value) now also sets the admin's danger colour (`App\Support\AdminTheme::danger()`).
- The admin's grey palette (`App\Support\AdminTheme::gray()`) takes only the hue and chroma of the theme's light `--og-muted`; every shade keeps Filament's neutral lightness, so grey labels in the admin stay at 4.5:1 whatever the lightness of your muted colour. The darkest shades still come from the dark canvas, surface and line.
- Core's overlays use the [overlay and shadow tokens](#overlays-and-shadows), `rounded-og-sm` and new white opacity steps. A theme that replaces `components/modal`, `components/dropdown`, `components/dropdown-link`, the `photo-grid`, `page-gallery` or `lightbox` block, `blocks/partials/landing-copy` or the Default theme's `auth-shell/cover` should copy the change. Until then it does not follow the tokens, and old classes that core no longer uses (such as `bg-black/50`, `shadow-xl` or `rounded-[4px]`) are missing from the shipped CSS.
- The new `pinned-tile` block draws the Favorites entry and plugin tiles on "My albums" (see [Blocks](blocks.md#the-blocks)). A theme that only overrides `favorites-tile` keeps working; override `pinned-tile` to restyle Favorites and plugin entries together, as the Default and Scrapbook themes do.
- A theme that replaces the `lightbox` block needs `x-ref="viewer"` on its dialog root, so Tab stays inside the viewer. `x-modal`, `x-crop-dialog` and `x-focus-dialog` now have a close button; a theme that replaces one of these components should add it (see [Overlays and actions](#overlays-and-actions)).
- The pagination summary is one translatable sentence, `Showing :first to :last of :total results` (or `Showing :count of :total results`); core no longer translates `Showing`, `to`, `of` and `results` on their own. A theme that overrides the `pagination` block should use the sentences.
- The Default theme has a new `home` section (label "Home page") that holds the `landing_on_home` field, moved out of `landing`; a child theme that matched that field or placed it in the `landing` section should use `home`. New Default fields: `heading_font` (`--og-font-display`), `cover_ratio` (`--og-cover-ratio`, used by `album-tile` and `pinned-tile`) and `photo_view` (`css_variables` for `--og-viewer-*`). A child theme that overrides `album-tile` should read `cover_ratio` as described under [Album covers](#album-covers).
- Multilingual support: the Default theme's sections now have keys (`colours`, `header`, `footer`, `albums`, `landing`, `auth`, `custom_css`) and its labels are translation keys. A child theme that matched a Default section by its English `label` must use the `key` instead.
- A theme's `lang/{locale}/{group}.php` files are now its own namespaced texts (`theme-{slug}::group.key`); they no longer override core's group files such as `validation.php`. Core wording is still changed with `lang/{locale}.json`.

- The extra header, footer, landing, login and photo layouts moved from core into the Default theme. A theme that used them through `blocks` or a `layout` field needs `"parent": "default"` or its own copies.
- A child theme's `settings` are now merged over the parent's instead of replacing them. A child that copied its parent's whole form keeps working, but can be shortened to its differences.
- The Default theme's Slate, Harbour and Plum palettes were removed. Sites that chose one fall back to Black and white.
- New tokens `--og-danger` and `--og-on-danger`, and the header tokens `--og-header-*`. Custom header layouts should add the `og-header` class to their `<header>` element.
- The album list (`albums/index.blade.php`) now also receives `$search` (the current search, or an empty string) and shows the `album-search` block. A theme that replaces this view should render the block and include `albums.partials.list`, which prints the search result line; see core's view.
- The lightbox items carry more keys (`id`, `description`, `taken`, `download`, `favorite`, `info`, `license`, `footer`, `position`, `total`, `page`, `previousPage`, `nextPage`, `previousItems`, `nextItems`). Layouts that pass `$items->pluck('lightbox')` to `ogLightbox()` get them without changes. `license` is `{name, title, url}` or null (only filled while licensing and the photo information are on, see `App\Support\Licensing::displayFor()`); a theme that replaces the `lightbox` block should print it in its "i" panel, as core's `resources/views/blocks/lightbox.blade.php` does, and count it when deciding whether the "i" button shows. `footer` is what shows below the photo (`null` or `{text, note, license}`, chosen in Settings → Photos); a theme that replaces the `lightbox` block should render `current.footer` there instead of `description` and `taken`, which stay for the "i" panel.
- Text props of `<x-block>` are no longer escaped twice. A block that printed one with `{!! !!}` to undo the double escaping must use `{{ }}` now.
- The `album-grid` block now prints its slot (extra leading `<li>` items) before the albums, and the new `favorites-tile` block is the Favorites entry on "My albums". A theme that overrides `album-grid` should print `{{ $slot ?? '' }}` at the start of its list; the Default theme's `large` variant and the Scrapbook theme already do.
- New classes `og-icon-btn`, `og-checkbox` and `og-safe-area`; core's layouts now set `viewport-fit=cover`. A theme with its own layout should do the same, and header or lightbox icon buttons should be at least 44px on phones (`og-icon-btn`).
- Core ships `errors/403.blade.php` and `albums/forbidden.blade.php`; themes can replace both.
- New partials `albums/partials/list` and `blocks/partials/header-tools` (see [Blocks](blocks.md)) and [shared components](#shared-components). Views that copied the older markup can include the partials instead; a theme with its own `x-dropdown` trigger or `x-modal` content should add the attributes described there.
- Core's album page now renders its top through the `album-header` block, its end through `album-next` (empty in core; call the `$next` closure it gets to show the next album), and the home page's tag chips through `album-filter` (see [Blocks](blocks.md#the-blocks)). A theme that overrides `albums/show.blade.php` can use them, or override a block to restyle it. A theme's `albums/index.blade.php` that includes `albums.partials.list` gets the tag chips and the "Show N more" option (`loadMore`, `hideFilter`) from there; the home view also passes `$photoTotal`, `$tags` and `$tag`. Albums have `place`, `starts_on` and `ends_on`: print `$album->place` and `$album->dateRange()` where the theme shows when and where.
- Albums have a focus point on the cover (`albums.cover_focus`). A theme that overrides `album-tile` and shows the cover cut to a box should add `style="{{ $album->coverFocusStyle($boxRatio) }}"` to the image when it is not null; see [Album covers](#album-covers). Without it, the tile keeps showing the middle of the cover.
