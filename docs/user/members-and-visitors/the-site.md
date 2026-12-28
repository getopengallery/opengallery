---
order: 10
---

# The site for visitors and members

This page describes what people see on the site, the part of OpenGallery outside the admin: the home page, albums and photos, signing up and logging in, "My albums" and installing the site as an app. How it looks depends on the active [theme](../administration/themes.md); the parts and their names stay the same.

## The header

The header shows the site name or logo, which leads back to the home page, and these links:

- **Albums**: the home page. Shown to everyone while public albums are on, otherwise only after logging in.
- **My albums**: shown after logging in. It stays the current link on **Favorites** too.
- The [pages](../content/pages.md) chosen for the header in the theme settings.

The link of the page you are on is underlined.
- **Log in** and, while sign-up is open, **Create account**. After logging in, these are replaced by your picture and name, which open a menu with **Profile**, **Admin** (only for people who may open the admin area) and **Log out**.
- After logging in, a bell that opens your [notifications](notifications.md), with the number of new ones.
- A light/dark switch, if the theme settings turn it on.

On small screens the links are collected behind a menu button. In that menu, your picture and name stand above **Profile**, **Admin** and **Log out**; visitors who are not logged in see **Create account** (while sign-up is open) as the main button. Opening the menu puts the keyboard focus on its first entry. The menu button closes it again, as does a tap or click outside the header, or the Escape key, which takes you back to the menu button. The header's icon buttons (bell, light/dark switch and menu) are large enough to tap comfortably on a phone.

## The home page

The home page lists the top-level albums the visitor may see, 24 per page, with their cover and number of photos. Top-level [collections](../content/albums.md#collections) follow in their own **Collections** section below, with their own page controls. Albums and collections inside other albums are listed on their parent album's page instead. An empty "Unsorted uploads" is not listed. While collections are switched off in the [site settings](../administration/settings.md#albums), no collections are shown anywhere.

When collections fill more than one page (24), a **See all** link next to **Collections** opens `/collections`, a page that lists every collection. It exists only while collections are on, and, while public albums are off, visitors who are not logged in are sent to the home page.

While tagging is on, a row of tag chips (**All** and the tags of the listed albums and collections; on a phone one row that scrolls sideways) filters the home page: choose a tag to see only the albums with it, **All** to see everything again. Tags of albums behind a password the visitor has not entered are not offered. The Default theme can show only chosen tags or none (see [Customizing the Default theme](../administration/themes.md#customizing-the-default-theme)).

Some themes add more to the home page. Scrapbook and Default show a line such as "12 albums and 340 photos" counting every listed album, not only the current page. Salon and Scrapbook show **Show 24 more albums** under the albums, which adds the next albums to the page instead of opening a new one (without JavaScript the usual page numbers remain). When someone opens such a list on a later page, for example from a link, **Show earlier albums** above the albums goes back to the previous page. See [Themes](../administration/themes.md).

The search field at the top finds albums and collections by title, description or [tag](../content/tags.md), also albums inside other albums. While tagging is on it also finds photos by tag, shown below the albums. It only finds what the visitor could also reach by clicking through the lists: an album inside an album they may not see stays out of the results. **Show all albums** goes back to the full list.

What visitors who are not logged in see depends on the [site settings](../administration/settings.md#users--visitors):

- With **Show public albums to visitors who are not logged in** turned on, they see the public albums.
- With it turned off, they see a landing page or the login page, as chosen in **What visitors who are not logged in see**. The landing page shows a heading, a text, an optional image and buttons to log in and, while sign-up is open, to create an account. Its content and layout are set in the theme settings.

![The home page with the album list](../../assets/site-home.webp)

## Albums and photos

An album's page shows its title, with its place, dates and number of photos in one line under it (see [Place and dates](../content/albums.md#place-and-dates)), its description, the albums and, in a separate **Collections in ...** section, the collections inside it that the visitor may see (24 per page each), and its photos in the album's photo order, 60 per page.

When downloads are turned on for the site and an album lets visitors download photos, everyone who may open it also sees **Download all**, which downloads all its photos as one zip file. People who manage the album also see buttons at the top of its page: **Add photos** (with the permission "Upload photos") opens the album in the admin with the photo picker already open, **Edit album** opens its settings, and for unlisted albums **Copy link** copies the link to send. Visitors never see these buttons.

In the Salon theme, **Next series** at the foot of an album's page leads to the next album, or collection, in the same order as the list it sits in: the home page, or the page of the album it is inside. It is missing on the last one. The other themes show nothing there.

Adding `#slideshow` to an album's address opens the photo viewer on the first photo and starts the slideshow, while the slideshow is turned on. Scrapbook uses it for **Start the slideshow** in the newest-album spread, shown when the album has more than one photo.

Click a photo to view it large, on a dark background (the Default and Salon themes use their page colours instead: light grey in light mode, dark grey in dark mode; full screen is always black) with its title and its position in the album (for example "62 / 140", counted across all pages). Below the photo, the viewer shows its description and the date it was taken, when there are any; an administrator can choose another detail, such as the image name, the license or the camera settings, or nothing (see [Photo information](../administration/settings.md#photo-information)). A long description scrolls below the photo, and a long title never hides the position. Photos and galleries placed in a page show nothing below the photo. In this view:

- the arrows on the sides, the left and right arrow keys, or swiping left and right on a phone or tablet move to the next or previous photo;
- tapping or clicking the photo shows the next one;
- after the last photo of a page, the view goes on with the photos of the album's next page (and the other way round at the first photo); closing the view on a photo from another page opens that page of the album;
- the cross, a click on the background around the photo, or the Escape key closes it; the Tab key moves between the buttons and links of the view without leaving it;
- the download button saves the original file, if downloads are turned on for the site and the album lets visitors download photos (see [Sharing albums](../content/sharing.md#letting-visitors-download-photos));
- the heart, for people who are logged in, adds the photo to your private **Favorites** or takes it out again (see [Favorites](#favorites)); if saving fails, the viewer says "Couldn't save. Try again.";
- the strip of photos below the photo shows small pictures of the photos, each in its real shape. The open photo has a ring around it, and a photo you have favorited shows a small heart. Click or tap a picture to open that photo. On an album with several pages the strip shows the photos of the current page, and the neighbouring pages once you have stepped into them. It only shows when there is more than one photo, and it is hidden in full screen. With the keyboard, the strip is one stop for the Tab key (it lands on the open photo), and the left and right arrow keys change the photo and move the focus along in the strip;
- the **i** button shows or hides a panel with the photo's title, description, the date it was taken and the camera details saved in the file. On a wide screen the panel is a column beside the photo, and the photo and the strip make room for it; on a phone it is a sheet that slides up from the bottom, with its own close button. The camera details are camera make and model, lens, focal length, aperture, exposure time and ISO. While licenses are in use, the panel also shows the photo's license, linked to its text (see [Licenses](../content/licenses.md)). It never shows the location, and the button is missing for photos that have none of these details or a license;
- the **Full screen** button, between the download button and the cross, shows only the photo on a black background, without the text an administrator chose to show below it (see [Photo information](../administration/settings.md#photo-information)). The slideshow, **i**, heart, download and close buttons stay in the top bar, and the arrows, arrow keys, swiping and tapping still move between photos. **i** shows the information over the photo, in full screen only. Where the browser allows it, the view also fills the whole screen without the browser's bars; on an iPhone it only fills the window. On phones the photo goes edge to edge. There is no separate button to leave it: press Escape (or use the browser's own way out of full screen) to return to the normal view, or on an iPhone use the cross. While the information is open, the first Escape closes the information. The cross closes the photo view and full screen together, and the next photo you open starts in the normal view;
- the play button starts a slideshow that moves on by itself after the number of seconds set by an administrator. Using the arrows or swiping starts the timer again, the space bar plays and pauses, and closing the view stops it.

Administrators can turn the heart, the **i** button and the slideshow off in the photo settings, under [Favorites](../administration/settings.md#favorites), [Photo information](../administration/settings.md#photo-information) and [Slideshow](../administration/settings.md#slideshow).

While a photo is open, the address in the browser points to that photo. Copy it to send someone a link that opens the album at this photo; reloading the page keeps it open too.

The buttons are large enough to tap on a phone, and the photo view keeps clear of the notch and the home bar. Full-screen cover layouts of the start and login pages fit the visible screen, so they do not run under the browser's address bar.

In the Salon theme the photo view has its own layout. The bar with the title, the position and the buttons sits under the photo: the previous and next buttons are round buttons at its start, and the slideshow, **i**, heart, download and close buttons are round buttons at its end. On a phone the bar has the title above and the buttons below, the close button moves to the top right corner and the previous and next buttons sit at the bottom left. From 640 pixels wide, the photo information opens as a column beside the photo; on a phone it stays a sheet from the bottom. Salon has no strip of photos and no **Full screen** button.

![A photo opened large on the site](../../assets/site-lightbox.webp)

If an album asks for a password, visitors enter it once per browser session. If a share link has expired, they see "This link has expired". People who are logged in but may not see an album get a page that says it has not been shared with them, with a way back to the gallery; visitors who are not logged in are told the page does not exist, so they do not learn that the album exists. See [Sharing albums](../content/sharing.md).

## Creating an account

While **Allow people to create accounts** is on in the site settings, the **Create account** link leads to a form for name, e-mail address and password (at least 12 characters, as a hint under the field says, entered twice). New accounts get the role "user": they see public albums, albums for registered users, and albums shared with them or their groups.

When e-mail is set up, the form then asks people to check their inbox, and new members get an e-mail with a link to confirm their address. They open it and log in. If the address already has an account, the form looks the same and the account's owner gets an e-mail about the attempt, so nobody can find out who has an account. Until new members click the link, they only see a page asking them to do so, with a button to send the link again. If the site asks for approval, they then see "Your account is waiting for approval" until an administrator approves them; they get an e-mail when that happens.

While sign-up is closed, the form is not available and only administrators can add people.

People an administrator adds usually get an invitation by e-mail. Its link opens a page to choose a password; after saving it they are logged in (someone who already uses [two-factor sign-in](#logging-in) enters a code first). The link works for 7 days; after that, ask an administrator for a new one.

## Logging in

The login page asks for the e-mail address and password. **Keep me logged in** keeps the person logged in on this device. **Forgot password?** sends a link to set a new password to the e-mail address, which needs working [e-mail settings](../administration/settings.md#e-mail). The page gives the same answer whether or not the address has an account. Repeated attempts at logging in, resetting a password or creating accounts are slowed down for a while.

The sign-up and **Forgot password?** forms also have a hidden trap for programs that send spam; there is no puzzle to solve and nothing to set up. If a form is sent within a second or looks filled in by a program, it comes back with "The form could not be sent. Please wait a moment and try again." Waiting a moment and sending it again usually helps; the password has to be entered again.

If the gallery offers sign-in with other accounts, the login page also shows a button for each of them, for example "Log in with Keycloak". If one of them is the default login, **Log in** goes straight to that provider; the password form stays available at `/login?local=1`. See [Plugins and sign-in](../administration/plugins.md#single-sign-on).

![The login page](../../assets/site-login.webp)

People who turned on [two-factor sign-in](profile.md#two-factor-sign-in) then see **Enter your code**. They type the code their authenticator app shows, or one of their recovery codes, under **Code or recovery code** and click **Log in**. The same happens after logging in with another account and after setting a password from an invitation or password link. With **Keep me logged in**, that browser is not asked again while it is remembered.

![The page asking for the two-factor code](../../assets/site-two-factor.webp)

- Each code from the app and each recovery code works only once.
- The code has to be entered within 10 minutes. After that, or if the password was changed in the meantime, the login page says "Please log in again."
- Only a limited number of codes can be tried for an account: 5 a minute, 30 an hour and 100 a day. Beyond that the login page says "Too many codes were tried. Wait a while, then log in again.", and the account's owner is [notified](notifications.md). Because only someone who got past the first step can try codes, an unexpected notice means someone else may know the password: choose a new one with **Forgot password?**. That stops them, but does not lift a block that is already running, which can last up to a day.

After logging in, people land on **My albums**, or on the page they were trying to open.

## My albums

**My albums** shows the albums you own and, under **Shared with you**, albums that were shared with you or one of your groups, and albums you [work on as a collaborator](../content/sharing.md#working-on-an-album-together), with your role. Your [collections](../content/albums.md#collections) follow under **Your collections** and the ones shared with you under **Collections shared with you**. Each part shows 24 per page.

Your private [system albums](../content/albums.md#system-albums) are treated differently. "Page images" and "Site images" are listed among your own albums. "Unsorted uploads" is not: it sits in the first row next to the [Favorites](#favorites) tile, and, like Favorites, is only shown while it holds photos, so an empty one is hidden.

People who may create albums and open the admin area also see a **New album** button here, which opens the album form in the admin, and while collections are on a **New collection** button. The same button appears on the home page while it lists no albums.

People who cannot create albums only see the albums shared with them. Until there are any, the page explains that shared albums will appear there and offers a **Browse albums** button. Empty **Favorites** and **Collections** pages offer the same button.

![My albums with the albums shared with you](../../assets/site-my-albums.webp)

### Favorites

Once you have liked a photo with the heart in the photo viewer, a **Favorites** tile appears on **My albums**. It opens your favorite photos, the most recently liked first, in the same viewer. Only you can see them. A photo leaves your Favorites when you take the heart off, when it goes to the trash or is deleted for good (for example by its owner), or when you can no longer see it through any album, for example because the album is no longer shared with you.

Liking a photo gives you no extra rights to it: you cannot edit or download it because it is a favorite. Favorites are not an album and cannot be shared.

### Images of you

With the [Face tagging](../administration/face-tagging.md) plugin, your account can be linked to a person on the photos. An **Images of you** tile then appears next to Favorites on **My albums**, as soon as there is a photo of you that you may see. It shows those photos, newest first. Only you see this album, and it gives you no access to anything you could not already see.

![The Images of you tile next to Favorites on My albums](../../assets/face-tagging-images-of-you.webp)

## Installing the site as an app

Unless an administrator has turned it off (see [Site settings](../administration/settings.md#app)), the site can be installed like an app. It then opens from the home screen or the app list in its own window, without the browser's address bar.

- **iPhone and iPad (Safari)**: tap the share button, then **Add to Home Screen**.
- **Android (Chrome)**: open the menu (three dots) and tap **Add to Home screen** or **Install app**.
- **Computer (Chrome, Edge)**: click the install icon at the right of the address bar, or choose **Install** in the browser menu.

The app shows the same albums as the site and you stay logged in as in the browser. It needs a connection: without one, it shows a short "You are offline" page with a **Try again** button. Photos are not stored on the device, so uninstalling the app removes nothing from the gallery.

## Error pages

A page that does not exist (404), a page that expired because the form stayed open too long (419) and too many requests (429) are shown in the site's own look with a **Go to the gallery** button. Server errors and maintenance mode show a plain page with the same button, which still works when the database is down. That page follows the light or dark mode chosen on the site. Themes may style these pages (see [Themes](../../dev/extending/themes.md#views)).

## Forms

A form can only be sent once: after you click its button, a turning ring shows in it until the next page has loaded.

## Pages

Published [pages](../content/pages.md), such as an imprint, are at `/pages/` followed by their address. They can be opened even while public albums are off, unless they are for members only. Members-only pages show "not found" to visitors who are not logged in.
