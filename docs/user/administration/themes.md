---
order: 40
---

# Themes

A theme decides how the site looks. Themes are managed under **Appearance & extensions → Themes** in the admin. You need the permission "Choose and set up themes", and to [upload new themes](#installing-a-theme) also "Upload themes and plugins".

The admin area follows the active theme's colours and corner style too, including the colour of delete buttons and error messages.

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

## The bundled themes

OpenGallery comes with five themes. Each one keeps its own settings.

- **Default**: a plain, neutral look with palettes, header, footer, landing page and login layouts. See [Customizing the Default theme](#customizing-the-default-theme).
- **Default 2**: Default, refined. See [Default 2](#customizing-the-default-2-theme).
- **Scrapbook**: playful, with taped-in photos, stickers and doodles. See [Scrapbook](#customizing-the-scrapbook-theme).
- **Scrapbook 2**: a calm, modern take on the scrapbook look. See [Scrapbook 2](#customizing-the-scrapbook-2-theme).
- **Salon**: a quiet portfolio with one big featured photograph. See [Salon](#customizing-the-salon-theme).

## Customizing the Default theme

The Default theme shows what themes can do and has the settings below. Other themes may offer different ones. Click **Save** when you are done, or **View site** to check the result.

![The settings of the Default theme, starting with colours and the header](../../assets/themes-settings.webp)

### Colours

- **Palette**: a set of matching light and dark colours:
  - **Black and white**: a quiet frame that never tints your photos.
  - **Moss**: muted greens.
  - **Experimental**: an orange header in the colour of the OpenGallery logo, warm paper, orange buttons (both with dark text), rounder corners and a serif typeface. It shows that a palette can change more than colours.
- **Use my own colours**: set your own colours for light and dark mode. Colours you leave empty keep the palette's.
- **Corners**: From the palette, Square, Slightly rounded or Rounded.
- **Typeface**: From the palette, Hanken Grotesk, System or Serif. System and Serif use fonts already on the visitor's device.

Corners and Typeface start at "From the palette", so a palette like Experimental can bring its own. Pick a value to use it with every palette.

### Header

- **Layout**: Classic (logo left, links right), Centered (logo above the links) or Minimal (logo and a menu button).
- **Pages in the header**: which [pages](../content/pages.md) to link.
- **Show the light/dark switch**: lets visitors switch between light and dark mode.
- **Keep the header visible while scrolling**: the header stays at the top of the window on long pages.

### Footer

- **Layout**: One line, Columns or No footer.
- **Text**: for example a short description, a copyright line or contact details.
- **Pages in the footer**: for example your imprint and privacy policy.

### Albums

- **Album tiles**: Grid (up to four albums per row) or Large (two per row, with bigger covers).
- **Photo layout**: Justified rows (each photo keeps its shape, rows of equal height) or Square crops (a uniform grid).

### Landing page

The landing page is shown to visitors who are not logged in while public albums are turned off and the [site settings](settings.md#users--visitors) choose "A landing page".

It can also open the home page while the albums are listed there, for example when public albums are on. The landing page then fills the top of the home page, its button **View albums** leads down to the album list, and the albums follow below it. Only the first page of the album list starts with it.

- **Show above the album list**: Never (the default), To visitors who are not logged in, or To everyone.
- **Layout**: Text only, Text and image, or Full-screen image.
- **Heading**: leave empty to use the site name.
- **Text**: above the album list, an empty text is simply left out.
- **Image**: used by the two image layouts. Landscape photos work best.
- **Show "Create account"**: only shown while registration is open.

### Login and registration

- **Layout**: Centered, Form and image, or Form on an image.
- **Image**: used by the two image layouts.
- **Caption on the image**: optional, for example "Photos of the club since 1987".

### Custom CSS

Add your own CSS to fine-tune the site. It applies to the site only, not to the admin area.

## Customizing the Scrapbook theme

Scrapbook is the loud opposite of the Default theme: photos taped in at an angle like prints in a scrapbook, links on colourful stickers, bunting along the top, a scrolling ticker under the header and doodles everywhere. Use it for a playful site, or to see how differently a theme can present the same albums.

![The Scrapbook theme: albums as taped-in polaroids under a yellow header](../../assets/themes-scrapbook.webp)

It changes some wording on the site too, for example an empty album says "Nothing glued in here yet. Bring the glitter!".

### Colours and paper

- **Palette**: Bubblegum (pink, yellow header), Lemonade (greens and yellow) or Circus (red header, chunky lettering). Each one also sets the sticker, tape and doodle colours, in light and dark mode.
- **Use my own colours**: set your own page colours. Sticker colours always come from the palette.
- **Corners**: From the palette, Snipped, Rounded or Bubbly.
- **Headline lettering**: From the palette, Handwritten, Rounded or Chunky serif. These use fonts already on the visitor's device, so headlines look a little different on each device.
- **Paper**: the page background: Dotted, Grid paper, Confetti or Plain.

### Whimsy

- **Tilt photos and albums**: prints sit a little crooked and straighten up when you point at them.
- **Scatter doodles**: stars, hearts and squiggles around titles, the footer and the login page.
- **Show the scrolling ticker under the header**, with your own **Ticker text** (leave empty for the theme's).

Turn these off for a calmer site that keeps the colours.

### Header, footer and albums

- **Pages in the header**, **Show the light/dark switch** and **Keep the header visible while scrolling** work as in the Default theme.
- **Footer**: a **Text** (leave empty for the theme's own line) and **Pages in the footer**.
- **Photo layout**: Pile (each photo keeps its shape, in crowded columns) or Polaroid wall (square prints with the photo titles written underneath).

### Landing page, login and custom CSS

- **Landing page**: Heading, Text, Image (taped into a collage next to the text) and Show "Create account".
- **Note under the form**: a short line under the login and registration forms.
- **Custom CSS**: as in the Default theme.

## Customizing the Default 2 theme

Default 2 is the Default theme with a calmer finish. It has the same settings, palettes and layouts as Default (see [Customizing the Default theme](#customizing-the-default-theme)), and what is different is this:

- Borders and dividers are a softer grey.
- The header stays visible while scrolling and is frosted, so the page shows through it faintly. You can still turn **Keep the header visible while scrolling** off.
- **Album tiles** has a third choice, **Three per row**, which is the default.
- A collection (an album that contains other albums) is shown as a stack of cards instead of a single tile, with light sheets under the cover.
- The page navigation under long lists is a calm row of rounded page numbers.
- Covers zoom in slightly when you point at them.
- The home page shows a line under **Albums** that counts every listed album and its photos, for example "12 albums and 340 photos".

![Default 2: albums three per row under a frosted header](../../assets/themes-default-2.webp)

## Customizing the Scrapbook 2 theme

Scrapbook 2 is the quiet cousin of [Scrapbook](#customizing-the-scrapbook-theme): white prints with handwritten captions, strips of washi tape, a highlighter stripe under the headings and dotted paper. It uses its own lettering (Bricolage Grotesque and Caveat) that is delivered with the theme, so visitors need no fonts of their own.

![The Scrapbook 2 theme: white prints with handwritten captions on dotted paper](../../assets/themes-scrapbook-2.webp)

### Colours and paper

- **Tape colours**: Sunny, Sea or Kraft paper. They set the tape and highlighter colours, in light and dark mode.
- **Use my own colours**: set your own page colours. Tape colours always come from the palette.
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

- **Landing page**: Heading, Text, Image (taped into a collage next to the text) and Show "Create account". It works as described for the [Default theme](#landing-page).
- **Note under the form**: a short line under the login and registration forms. Leave empty for the theme's own note.
- **Custom CSS**: as in the Default theme.

## Customizing the Salon theme

Salon is a quiet portfolio: light, widely spaced lettering (Jost, delivered with the theme), your name in spaced capitals, and one photograph at a time. On the home page a full-width featured photograph fills the top of the page, with the header laid transparently over it, followed by a short introduction and a numbered index of square album cells.

The transparent header needs a reasonably recent browser. In an older one the header simply sits above the photograph.

![The Salon theme: a full-width featured photograph with the numbered album index below](../../assets/themes-salon.webp)

### Colours

- **Palette**: White or Linen (a warm, off-white page).
- **Use my own colours**: set your own page, text, secondary text and line colours.

### Home page

- **Featured photograph**: shown full width under the header on the first page of the album index. Leave empty to use the cover of the first album.
- **Caption**: a short line in the corner of the photograph, for example a place and a date.
- **Introduction**: a few sentences between the photograph and the index.
- **Columns in the album index**: Four (the default), Two, Three, Five or Six, on wide screens. Narrower screens use fewer.
- **Album titles**: Always, or On hover.
- **Line under the title**: what follows the album title in the index: Year (the default), Place and year (the album's place, when it has one, and the year), Number of photos or Nothing. The year is that of the album's **Taken from** date, or of the day it was added when that is empty.
- **Let visitors choose the columns**: on by default. On wide screens a small picker above the index lets visitors choose 2 to 6 columns, and their browser remembers the choice. Turn it off to always use **Columns in the album index**.

### Header, footer and albums

- **Pages in the header** and **Show the light/dark switch**: as in the Default theme.
- **Footer**: a **Text** next to the name, for example what you photograph, and **Pages in the footer**.
- **Photo layout**: One column (each photograph on its own), Pairs (two side by side) or Exhibition (a rhythm of large, paired and small photographs, each with its number and title).
- **Photographs in**: Colour (the default) or Black and white. Black and white applies to the featured photograph, the covers and the photographs on the site, but not to the full-size view.
- **Custom CSS**: as in the Default theme.

On an album's page, a quiet bar with the album's buttons (shown only to the people who may use them) sits above the title, and a short list of Place, Year and Photographs stands beside it. At the foot of the page, **Next series** leads to the next album. Under the album index, **Show 24 more albums** adds the next albums in place; the page navigation below remains for visitors without JavaScript.

Long lists of albums and photos use a quiet page navigation: "1 to 60 of 120" and a **Show the next 60** link. Photo numbers keep counting across pages.
