---
order: 40
---

# Themes

A theme decides how the site looks. Themes are managed under **Appearance & extensions → Themes** in the admin. You need the permission "Choose and set up themes", and to [upload new themes](#installing-a-theme) also "Upload themes and plugins".

The admin area follows the active theme's colours and corner style too, including the colour of delete buttons and error messages. The theme's accent colour fills buttons, switches and checkboxes in the admin, while text, links and focus outlines use the text colour. A selected photo in the admin's photo grids is marked with the theme's mark colour (the text colour unless the theme sets its own), not the accent. In dark mode the admin uses the theme's dark accent.

## Choosing a theme

The installed themes are listed like plugins, with their name and description, a preview of their colours, version and author (on a phone only the name and description). Exactly one theme is in use at a time: it is listed first and marked **Active**. Click **Activate** in another theme's row and confirm to use that one instead. Visitors see the new look right away; the theme that was active before is switched off and the page reloads, so the admin takes on the new colours too. Each theme keeps its own settings, so you can switch back at any time.

A theme can say which OpenGallery version it needs. The **Requires** column then shows "OpenGallery 1.2 or later". When this site runs an older version, it shows a red "Needs OpenGallery 1.2" badge instead (hover over it to see which version the site runs), and the theme cannot be activated. Use the **Compatibility** filter above the list to show only compatible or only not compatible themes. A copy of OpenGallery that is a development build (its version ends in `-dev`) accepts every theme.

A theme with settings has a gear icon in its row. Click the row (or the gear) to customize the theme. This works for inactive themes too, so you can prepare a theme before switching to it.

![The themes list with the colour previews, the Active mark, the Activate buttons and the gear icons](../../assets/themes-list.webp)

## Installing a theme

Click **Upload theme** at the top of the list and choose the theme's zip file. The zip holds the theme folder with its `theme.json`, or the contents of that folder. Click **Install**: the theme is added to the list, but the active theme stays in use until you activate the new one.

- The folder name in the zip is the name the theme is installed under. If the zip has no folder, the name of the zip file is used.
- To update a theme, upload the new version and turn on **Replace the installed version**. Its settings are kept.
- A theme that needs a newer OpenGallery than this site runs is refused with "This extension needs OpenGallery :version or later. This site runs :current." (with the real version numbers).
- Themes can contain code that runs on the server: only upload themes from sources you trust. Uploading needs the permission "Upload themes and plugins". The button is not there without it, or when uploads are turned off in the [server configuration](../getting-started/installation.md#the-server-configuration-file).
- The zip may be at most 50 MB (less if your server limits uploads further) and must not hold more than 5,000 files. Zips with links or with files that would land outside the theme folder are refused.

![The Upload theme dialog with the zip file field and the Replace switch](../../assets/themes-upload.webp)

Instead of uploading, you (or your host) can also copy the theme folder into the `themes` folder of your installation.

## What a theme can change

A theme is more than a set of colours. Besides colours, corners and typeface, it can bring its own layouts for the header, footer, landing page, login page, album lists and photo grids, its own settings, different wording, and its own look for error pages ("Page not found") and the e-mails the gallery sends.

Each theme decides which of these it offers, so the settings page looks different from theme to theme. Settings you save belong to one theme: switching to another theme and back keeps them.

Many choices are picked from small pictures instead of a list. Layouts and styles show a sketch of each option, typefaces show a sample line in each font, and palettes show their light and dark colours side by side. Click a picture to pick it: the picked one has a dark frame and a bold name, and clicking it again keeps it picked. The pictures show your saved settings, so they do not change until you click **Save**. A choice a theme has no pictures for is shown as a normal list or row of buttons.

## The bundled themes

OpenGallery comes with three themes. Each one keeps its own settings.

- **Default**: a plain, neutral look like a contact sheet, with palettes, header, footer, landing page and login layouts. See [Customizing the Default theme](#customizing-the-default-theme).
- **Scrapbook**: a calm, modern take on a scrapbook, with white prints and handwritten captions. See [Customizing the Scrapbook theme](#customizing-the-scrapbook-theme).
- **Salon**: a quiet portfolio with one big featured photograph. See [Customizing the Salon theme](#customizing-the-salon-theme).

Settings you saved for Default or Scrapbook before they got their current look are kept where the setting still exists. Settings that no longer exist are dropped, and new ones start with their defaults.

## Customizing the Default theme

The Default theme shows what themes can do and has the settings below. Other themes may offer different ones. Click **Save** when you are done (it stays in view at the bottom while you scroll, and you are warned before leaving with unsaved changes), or **View site** to check the result.

Default looks like a contact sheet: the photos lie on a cool grey page, and the header, cards, panels and fields are white sheets on it (dark grey in dark mode). A red pen marks what is selected, current or a favourite. Photos in the admin's media library have square corners, and an album without a cover shows a photo icon. It has a calm finish: soft grey borders and dividers, a solid header, in the header colour of the palette, that stays visible while scrolling, covers that zoom in slightly when you point at them or move the keyboard focus to them, and a collection (an album that contains other albums) drawn as a small stack of sheets behind the cover. On the dark photo at the top of the landing page, the keyboard focus shows as a white ring. The page navigation under long lists is a row of rounded page numbers. The home page shows a line under **Albums** that counts every listed album and its photos, for example "12 albums and 340 photos", and, while tagging is on, tag chips that filter the albums.

![The settings of the Default theme, starting with the colours](../../assets/themes-settings.webp)

### Colours

- **Palette**: a set of matching light and dark colours:
  - **Black and white**: the contact-sheet look, a quiet frame that never tints your photos. Selected photos and favourites are marked in red.
  - **Moss**: muted greens, on a white page. Its green is also the mark.
  - **Experimental**: an orange header in the colour of the OpenGallery logo, warm paper, orange buttons (both with dark text), rounder corners and a serif typeface. It shows that a palette can change more than colours. Its mark is the dark text colour, because its orange is too pale to be seen on its page.
- **Use my own colours**: set your own colours for light and dark mode. Colours you leave empty keep the palette's.
  - **Field borders**: the outlines of inputs, checkboxes and radio buttons and the track of a switch that is off, on the site and in the admin.
  - **Marks**: only for "selected, current and favourite": the ring and tick of a selected photo in the admin's photo grids, the current photo in the strip under a photo, and a filled favourite heart. The tick takes the text or the background colour, whichever stands out more against your mark, in light and dark mode. If you set a light mark only, dark mode uses it too.
  - **Header background**, **Header text** and **Header lines**: the colours of the bar at the top of every page, its menus and the phone menu. Colours you leave empty keep the palette's header colours, for example Experimental's orange. A header background alone is enough: the header text then becomes the page's text colour or the page's background colour, whichever stands out more against it, and the hover colour and the secondary links and icons follow. A header text you pick wins, and the secondary links and icons use it too. This works separately for light and dark mode. If you set a light colour only, dark mode uses it too, as with the other colours.
  - Field borders and marks need at least 3:1 contrast against the background to be seen: a pale yellow mark on white makes a faint ring.
- **Corners**: From the palette, Square, Slightly rounded or Rounded.
- **Typeface**: From the palette, Hanken Grotesk, System or Serif. System and Serif use fonts already on the visitor's device.
- **Heading typeface**: Same as the text (the default), Hanken Grotesk, System or Serif. It changes page and section titles only; the text keeps the **Typeface** above.

Corners and Typeface start at "From the palette", so a palette like Experimental can bring its own. Pick a value to use it with every palette.

In every palette the photo view uses the colours of the page: a light table in light mode and a dark page in dark mode, with the top bar, arrows and information panel as sheets and a red ring around the current photo in the strip. Full screen stays black. Text meets 4.5:1 contrast and field borders and marks 3:1 on the page and on the sheets. Colours you set under **Use my own colours** still replace the palette's, and the photo view follows them.

After updating to a version with this look, a site on the Default theme looks different: a grey page, a light photo view and red marks instead of black ones. Moss and Experimental keep their own white pages. Settings and custom colours are kept.

### Header

![The header layouts as picture cards](../../assets/themes-settings-layouts.webp)

- **Layout**: Classic (logo left, links right), Centered (logo above the links) or Minimal (logo and a menu button).
- **Pages in the header**: which [pages](../content/pages.md) to link.
- **Show the light/dark switch**: lets visitors switch between light and dark mode.
- **Keep the header visible while scrolling**: on by default. The header stays at the top of the window on long pages.

### Footer

- **Layout**: One line, Columns or No footer.
- **Text**: for example a short description, a copyright line or contact details.
- **Pages in the footer**: for example your imprint and privacy policy.

### Albums

- **Album tiles**: Three per row (the default), Grid (up to four albums per row) or Large (two per row, with bigger covers).
- **Cover shape**: Landscape (4:3, the default), Wide (3:2), Square or Portrait (3:4). Covers are still cut around the album's cover focus point, now in the new shape.
- **Photo layout**: Justified rows (each photo keeps its shape, rows of equal height) or Square crops (a uniform grid).
- **Photo view**: Page colours (the default) follows light and dark mode, as described under [Colours](#colours). Always dark shows photos on black, as in full screen.
- **Tag filter**: the tag chips above the albums on the home page, while tagging is on. **All tags** (the default) shows every tag of the listed albums, **Only chosen tags** shows just the tags you pick, and **Hidden** shows no chips.
- **Tags to show**: shown with **Only chosen tags**. Search and pick the tags; they appear in the order you pick them. A chosen tag that none of the listed albums has is left out.

### Home page

The album list the site opens with.

- **Show the landing page above the albums**: Never (the default), To visitors who are not logged in, or To everyone. The [landing page](#landing-page) then fills the top of the home page, its button **View albums** leads down to the album list, and the albums follow below it. Only the first page of the album list starts with it.

### Landing page

The landing page is shown to visitors who are not logged in while public albums are turned off and the [site settings](settings.md#users--visitors) choose "A landing page". You can also show it above the albums under [Home page](#home-page), for example when public albums are on.

- **Layout**: Text only, Text and image, or Full-screen image.
- **Heading**: leave empty to use the site name.
- **Text**: above the album list, an empty text is simply left out.
- **Image**: used by the two image layouts. Landscape photos work best. Chosen as described under [Choosing an image](#choosing-an-image).
- **Show "Create account"**: only shown while registration is open.

### Login and registration

- **Layout**: Centered, Form and image, or Form on an image.
- **Image**: used by the two image layouts. See [Choosing an image](#choosing-an-image).
- **Caption on the image**: optional, for example "Photos of the club since 1987".

### Custom CSS

Add your own CSS to fine-tune the site. It applies to the site only, not to the admin area.

## Customizing the Scrapbook theme

Scrapbook looks like a scrapbook kept calm and modern: white prints with handwritten captions, strips of washi tape, a highlighter stripe under the headings and dotted paper. It uses its own lettering (Bricolage Grotesque and Caveat) that is delivered with the theme, so visitors need no fonts of their own. The logo sits on a light paper sticker in the header and on the login page. The sticker stays light in dark mode, so Scrapbook keeps showing your normal logo there and ignores the [logo for dark mode](settings.md#identity).

![The Scrapbook theme: white prints with handwritten captions on dotted paper](../../assets/themes-scrapbook.webp)

### Colours and paper

- **Tape colours**: Sunny, Sea or Kraft paper. They set the tape and highlighter colours, in light and dark mode.
- **Use my own colours**: set your own page colours, including **Field borders** and **Marks**, which work as described for the [Default theme](#colours). Tape colours always come from the palette.
- **Paper**: the page background: Dotted, Grid paper or Plain.

### Look

- **Tilt**: Natural, Straight, Gentle or Playful. Prints straighten up when you point at them. Straight and untaped is the calmest.
- **Washi tape**: Taped or No tape.
- **Age of the photos**: Fresh, Faded or Old. Faded and Old warm the photos with a touch of sepia.

### Header, footer and albums

- **Pages in the header**, **Show the light/dark switch** and **Keep the header visible while scrolling** (off by default) work as in the Default theme.
- **Footer**: a **Text** (leave empty for the theme's own line) and **Pages in the footer**.
- **Show the newest album first**: on by default. See [The newest album](#the-newest-album) below.
- **Photo layout**: Pile (each photo keeps its shape, in crowded columns) or Polaroid wall (prints with the photo titles underneath).
- **Captions**: the album titles on the prints are Handwritten (the default) or in the Regular font.

### The newest album

The home page opens with the newest album laid out like an open scrapbook: a label (**Added this week** when the album was added in the last 7 days, otherwise **Newest album**), its title and description, up to three of its photos and an **Open the album** button. An **All albums** heading follows, then the usual prints. Albums that contain other albums are drawn as folders, while single albums stay polaroids, and the page numbers under long lists are round.

The spread also names who added the photos (up to three people, only for visitors who are logged in), and offers **Start the slideshow** when the slideshow is on and the album has more than one photo. Under **All albums** the line counts every listed album and its photos, tag chips filter the list while tagging is on, and **Show 24 more albums** adds the next albums in place. On an album's page, its place and dates appear as a tilted stamp under the title.

The newest album is shown only on the first page of the home page, only when no search or tag filter is active, and only when the visitor is allowed to open that album. Turn **Show the newest album first** off to go straight to the list of albums.

### Landing page, login and custom CSS

- **Landing page**: Heading, Text, Image (chosen as described under [Choosing an image](#choosing-an-image), taped into a collage next to the text) and Show "Create account". It works as described for the [Default theme](#landing-page).
- **Note under the form**: a short line under the login and registration forms. Leave empty for the theme's own note.
- **Custom CSS**: as in the Default theme.

## Customizing the Salon theme

Salon is a quiet portfolio on a grey wall: square corners, narrow Archivo lettering for headings, and one photograph at a time. On the home page a full-width featured photograph fills the top of the page, with the header laid transparently over it, followed by a short introduction and a numbered index of square album cells, each cover shown whole, at its own proportions, in its square (an album without a cover shows a plain square).

The transparent header needs a reasonably recent browser. In an older one the header simply sits above the photograph.

![The Salon theme: a full-width featured photograph with the numbered album index below](../../assets/themes-salon.webp)

### Colours

- **Palette**: Grey wall (the default, a cool grey page) or Linen (a warm, stone-coloured page that keeps the dark grey wall in dark mode). Sites that had the former White palette selected now show the grey wall; nothing needs to be changed.
- **Use my own colours**: set your own page, text, secondary text, line, field border, header background and header text colours. Field borders are the outlines of inputs, checkboxes and radio buttons and the track of a switch that is off; they need at least 3:1 contrast against the background to be seen. Salon has no mark colour. The header colours work as described for the [Default theme](#colours), but Salon has no header lines. On the home page the header stays transparent with white text over the featured photograph, whatever colours you pick; they apply on every other page and while the phone menu is open.
- **Heading typeface**: Archivo (the default, narrow lettering) or Serif, a serif font already on the visitor's device. It changes the site name, the page and album titles and the titles of the landing and login pages; the menu links and the text stay in narrow Archivo. Serif is set in regular weight and normal width, because serif faces have no narrow cut.

### Home page

- **Featured photograph**: shown full width under the header on the first page of the album index. Leave empty to use the cover of the first album. Chosen as described under [Choosing an image](#choosing-an-image).
- **Caption**: a short line in the corner of the photograph, for example a place and a date.
- **Introduction**: a few sentences between the photograph and the index.
- **Columns in the album index**: Four (the default), Two, Three, Five or Six, on wide screens. Narrower screens use fewer.
- **Album titles**: Always, or On hover.
- **Line under the title**: what follows the album title in the index: Year (the default), Place and year (the album's place, when it has one, and the year), Number of photos or Nothing. The year is that of the album's **Taken from** date, or of the day it was added when that is empty.
- **Let visitors choose the columns**: on by default. On wide screens a small picker above the index lets visitors choose 2 to 6 columns, and their browser remembers the choice. Turn it off to always use **Columns in the album index**.

### Landing page

Shown to visitors who are not logged in while public albums are turned off in [Settings → Access](settings.md#users--visitors).

- **Layout**: Text only (the default), Text and image or Full-screen image.
- **Heading**: leave empty to use the site name.
- **Text**: a few sentences under the heading.
- **Photograph**: used by the two image layouts. Chosen as described under [Choosing an image](#choosing-an-image). Text and image shows the whole photograph beside the text (below it on phones), never cropped. Full-screen image fills the window like the featured photograph: the header turns transparent over it, the **Photographs in** setting applies, and the text sits at the bottom left. Without a photograph it shows a dark wall.
- **Show "Create account" (when registration is open)**: off by default, because the header already links to it.

### Login and registration

- **Layout**: Centered (the default), Beside a photograph or On a photograph.
- **Photograph**: used by the two photograph layouts. See [Choosing an image](#choosing-an-image).
- **Caption**: optional, for example a place and a date. It is shown only together with the photograph.

Beside a photograph shows the form on the wall and the whole photograph next to it, with the caption underneath; the photograph is hidden on screens narrower than 1024 pixels. On a photograph fills the window with the photograph and puts the form on a panel in the wall colour, with the caption in the corner.

### Header, footer and albums

- **Pages in the header** and **Show the light/dark switch**: as in the Default theme.
- **Footer**: a **Text** next to the name, for example what you photograph, and **Pages in the footer**.
- **Photo layout**: One column (each photograph on its own), Pairs (two side by side) or Exhibition (a rhythm of large, paired and small photographs, each with its number and title).
- **Photographs in**: Colour (the default) or Black and white. Black and white applies to the featured photograph, the covers and the photographs on the site, but not to the full-size view.
- **Photo view**: The wall (the default) shows each photograph on the page colour, as in the album. Always dark shows it on black, as in full screen, in light and dark mode and with every palette. **Photographs in** applies to the site only, not to the photo view.
- **Custom CSS**: as in the Default theme.

Unless **Photo view** is set to Always dark, the photo view uses the page colours, with its bar under the photo (see [Albums and photos](../members-and-visitors/the-site.md#albums-and-photos)). The admin area uses Archivo too.

On an album's page, a quiet bar with the album's buttons (shown only to the people who may use them) sits above the title, and a short list of Place, Year and Photographs stands beside it. At the foot of the page, **Next series** leads to the next album. Under the album index, **Show 24 more albums** adds the next albums in place; the page navigation below remains for visitors without JavaScript.

Long lists of albums and photos use a quiet page navigation: "1 to 60 of 120" and a **Show the next 60** link. Photo numbers keep counting across pages.

## Choosing an image

Settings that ask for an image (the landing page and login images of Default, the landing page image of Scrapbook, and the featured photograph and the landing page and login photographs of Salon) use the same photo picker as album covers. Click the button next to the setting to choose any photo from the media library that you may see, or upload a new one in the picker. Photos you upload there go into your private system album "Site images" (see [System albums](../content/albums.md#system-albums)).

A photo you choose is shown to every visitor, even when it is in a private album, but only while the active theme uses it. Remove it from the setting, or switch to another theme, and it is private again. Location (GPS) data is not sent to people who may not edit the photo.

An image uploaded in an older version keeps showing, and the setting says "An image uploaded earlier is still shown. Choose one here to replace it." Choosing a photo replaces it and deletes the old file. An old image cannot be removed without replacing it.
