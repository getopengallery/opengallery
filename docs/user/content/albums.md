---
order: 10
---

# Albums

Albums hold your photos. They can be nested, so an album can contain other albums. Every photo belongs to exactly one album, the album that stores its files. To show the same photo in more places without copying it, use [collections](#collections).

Albums are managed under **Gallery → Albums** in the admin. To create albums you need the permission "Create albums". You can always edit, share and delete albums you own, and invite others to [work on them with you](sharing.md#working-on-an-album-together).

## Collections

A collection looks and works like an album for visitors: it has a title, a cover, visibility, a share link, a password, guests and collaborators, and it shows photos. The difference is that a collection stores no photos of its own. It only shows photos that belong to albums, so one photo can appear in any number of collections while its files stay in one place. Use a collection for a "best of", a theme across years or a selection for a client.

- Collections have their own entry in the admin menu, **Collections**, next to **Albums**, with the same list, trash and edit page. **New collection** in the Collections list, in Media (see [Working with several photos](photos.md#working-with-several-photos)) or on your "My albums" page on the site creates one.
- You cannot upload photos into a collection. Upload them to an album and add them to the collection from there; in the collection's **Photos** tab, **Add photos** only offers photos that already exist.
- A collection can be inside an album ("Collections in ..." on the album's page), but an album cannot be inside a collection, and nothing can be created inside a collection.
- Adding a photo to a collection does not move it. Removing it from a collection only takes it off the list; the photo stays in its album and in its other collections. Deleting a collection never deletes photos.
- Anyone who can see a photo's album, or one of the collections that show it, can see the photo (see [Sharing albums](sharing.md)).
- Collections can be switched off for the whole site: see [Site settings](../administration/settings.md#albums). While off, collections disappear from the admin, the site and the media library, and their links, share links and guest links stop working. Nothing is deleted; switching them on again brings everything back.

## The albums list

This list shows albums only; collections are in their own list under **Collections**. People with the permission "See every album", "Edit every album" or "Delete every album" see every album here. Everyone else sees the albums they own and the albums they work on as a [collaborator](sharing.md#working-on-an-album-together); albums only shared with them are opened on the site.

The list shows albums as a tree: albums inside another album appear indented below it, with the number of photos and albums they contain. Sorting by another column or searching switches to a flat list that shows each album's full path.

![The albums list](../../assets/albums-list.webp)

Click a row to open the album and edit it. On a phone the list shows each album's visibility under its name and leaves out the owner and the date of the last change. Each row also has:

- **View on site**: view the album as visitors see it.
- **Add album inside**: create a new album inside this one (in the row's menu).
- **Move to trash** (in the row's menu).

At the top of an album's own page in the admin, **View on site** shows it as visitors see it (not while the album is in the trash). The rarer actions are in the **More actions** menu next to it: **Add album inside**, **Leave album** (removes your own role, see [Sharing albums](sharing.md)) and **Move to trash**.

The toolbar of the list has **Select all**, the search field and, at its right end, **Change order** (see [Album order](#album-order)). Search the list by title, or filter it by **Visibility**, **Owner** (only shown to people who see every album) and **Last changed**, a date range. More filters, under **+ More filters**:

- **Password**: **Needs a password** or **No password**.
- **Sharing end**: albums that **Have an end date**, whose sharing has **ended**, or that have **No end date**.
- **Without photos**: switch on to list only albums that hold no photos (collections count the photos they show).
- **Created**: a date range.

See [Searching and filtering lists](../getting-started/admin-area.md#searching-and-filtering-lists). Albums in the trash are not in this list; see [Deleting and restoring albums](#deleting-and-restoring-albums).

## The album's page

An album's page in the admin has two tabs. It opens on **Photos**, where you add, order and remove photos (see [Adding photos](#adding-photos) and [Managing the photos of an album](#managing-the-photos-of-an-album)). The **Settings** tab beside it holds the album's form: title, description, visibility and sharing, cover, collaborators and the rest, described under [Creating an album](#creating-an-album). Changes in **Settings** are kept with **Save**, which stays in view at the bottom while you scroll; if you leave the page with unsaved changes, you are asked first.

The same applies to a collection. People who may not see the **Photos** tab open on **Settings**.

## Creating an album

Click **New album** in the albums list or **New album** on your "My albums" page on the site. The page has the same cards as the **Settings** tab of an album, and the same applies to a collection (**New collection**), except where noted below. Fill in:

- **Title** and an optional **Description**, both shown on the site.
- **Place**, **Taken from** and **Until**: optional, for where and when the photos were taken. Leave **Until** empty for a single day; it cannot be before **Taken from**. The site shows them in the album's header, in the theme's own style (see [Place and dates](#place-and-dates)).
- **Tags**: labels that help people find the album and its photos. With **Also apply these tags to albums inside**, the albums inside it get them too. See [Tags](tags.md).
- **Inside album**: choose a parent album, or leave it at "None (top level)". You can choose your own albums; with "Edit every album", any album. Collections are never offered: nothing sits inside a collection.
- **Owner**: the person the album belongs to. Only shown to people with "Edit every album", who can give an album to someone else; everyone else always creates albums as themselves.
- **Visibility & sharing**: who may see the album. See [Sharing albums](sharing.md).
- **Photos**: choose the first photos from Media or upload new ones (for a collection, only from the library). Photos that belong to another album move into a new album; a collection only shows them. You can add more later. The chosen photos are listed here; the cross on a photo removes it. With more than 10, page controls like those of the other photo grids appear below the list: 50 photos per page unless you choose 10, 25 or 100, and where there is little room, such as on a phone, just **Previous**, **Next** and the number per page. All photos stay chosen, whichever page you are on.
- **Sort photos by**: see [Photo order](#photo-order).
- **Cover**: the photo shown on the album's tile, and the part of it to show (see [The cover](#the-cover)). Without a cover, the first photo is used.
- **Collaborators**: people and groups who work on the album with you, with their role (see [Working on an album together](sharing.md#working-on-an-album-together)).

## Place and dates

The optional **Place**, **Taken from** and **Until** fields, below the description, say where and when an album's photos were taken. They are shown at the top of the album's page: the Default theme prints them under the title as "place · date range · number of photos", Scrapbook as a tilted stamp, and Salon in a short list with Place, Year and Photographs (the year is that of **Taken from**, or of the day the album was added when it is empty). Salon can also show place and year under the album titles on the home page (see [Themes](../administration/themes.md#home-page)). Editors of an album can change them. They are among the settings a collaborator can fill in when creating an album inside a shared album (see [Working on an album together](sharing.md#working-on-an-album-together)). Changes appear in the [activity log](../administration/activity.md).

![The top of an album's page in the Default theme: title, then place, dates and photo count](../../assets/site-album-header.webp)

## Adding photos

Open the album; it opens on the **Photos** tab. Click **Add photos** at the end of the toolbar to open the media picker. On the site, people who may add photos to an album see an **Add photos** button at the top of the album's page, which opens the album here with the picker already open. In the picker you can:

- drop new photos, or whole folders of photos, on the upload area (or browse for them). They are uploaded straight into this album and selected for you (a collection has no upload area);
- choose photos that are already in Media. The picker has the same filter chips as the Media page (see [Finding photos](photos.md#finding-photos)). The chip **Hide photos already in this album** is on when the picker opens; click its cross or the chip to see every photo. Next to it are **Album**, **Uploaded by** and **Taken**; the others, such as **Uploaded**, tags, license, shape and file name, are under **+ More filters**. The number of results and **Reset all** are at the right end of the row. On a phone a chip opens as a sheet from the bottom.

The upload area lists the file types and the largest size this gallery accepts (see [Site settings](../administration/settings.md#uploads)).

You can upload thousands of photos in one go. A progress bar shows how many photos and how much data are done. The grid stays still while you upload, and the new photos appear in it, already selected, when the upload has finished. If the connection drops for a moment, the upload carries on where it stopped. While you upload, the status line counts the files that could not be added (for example, a file that is not a photo); the list of problems, with the reason for each, appears when the upload ends. Keep the window open until the upload is done; if you switch to another admin page meanwhile, you are asked to confirm, because leaving stops the upload; **Cancel** stops it, and photos already uploaded are kept.

Click **Add to album** to add the selected photos from Media. A photo from another album **moves** into this album, and its files with it, so it is no longer in the album it came from; use a [collection](#collections) to show a photo without moving it. In a collection the button reads **Add to collection** and the photos stay where they are. Photos you uploaded are already in the album, even if you close the picker without clicking it. To add photos you need the permission "Upload photos" and must be allowed to edit the album. Collaborators use this same tab with what their role allows; see [Working on an album together](sharing.md#working-on-an-album-together).

![Adding photos to an album](../../assets/albums-add-photos.webp)

Photos you upload in the picker of a new album (before it is created) or when choosing a cover are kept in your private album "Unsorted uploads" until they are moved into an album (see [System albums](#system-albums)). They leave it as soon as they are added to another album, wherever you do that: in an album, in Media or in the photo's own form.

## Managing the photos of an album

The **Photos** tab has one toolbar row: **Change order** (when the album's order is manual, see [Photo order](#photo-order)), **Select all**, the search field and, at the end, **Add photos**. Click photos to select them, or use **Select all**, which then turns into "N selected · Select all · ×"; the cross clears the selection. The button in the corner of each photo opens it in Media. A **Cover** badge marks the album's cover. With photos selected, open the **Actions** menu, left of **Select all**, and choose:

- **Use as cover**: select exactly one photo to make it the album cover.
- **Remove from album**: the photos move to the "Unsorted uploads" of the person who uploaded them (see [System albums](#system-albums)) and stay in Media and in their collections. Move them to the trash instead if you want them gone. In a collection the action reads **Remove from collection** and only takes the photos off the list.
- **Move to trash** (albums only): moves the photos to the trash and hides them on the site. You can restore them from the trash in **Media**. See [Photos and the media library](photos.md#the-trash).

![The Photos tab of an album with one photo selected](../../assets/albums-photos-section.webp)

## Photo order

**Sort photos by** decides the order of photos on the site and in the **Photos** tab:

- **Manual (drag to reorder)**: click **Change order** at the left of the toolbar of the **Photos** tab, drag photos into the order you want, and click **Done** when you are finished.
- **Date taken**, oldest or newest first.
- **Upload date**, oldest or newest first.
- **Name**, A to Z or Z to A.

The preselected order for new albums is set in [Site settings](../administration/settings.md#albums).

## Album order

Top-level albums are shown on the home page in a fixed order, and albums inside another album in the same way on its page. To change it, click **Change order** in the albums list, drag albums into place and click **Done**. You can only reorder albums at the same level this way; to move an album somewhere else, change its **Inside album** setting. Changing the order needs the permission "Edit every album".

## The cover

Choose the cover in the **Cover** section with **Choose cover**, or select a photo in the **Photos** tab and choose **Use as cover** from the **Actions** menu. If you choose a photo from elsewhere in Media, it is added to this album too (moved into it, or, in a collection, shown in it), so visitors can see it. When the cover photo is removed or moved to the trash, the album automatically gets a new one.

### Setting the focus point

Themes show the cover in different shapes, so a photo is sometimes cut. The focus point tells every theme which spot must stay in view. After you choose a cover, the pop-up **Set the focus point** opens by itself. Click or drag the marker on the whole photo (or move it with the arrow keys) to the part that matters most, for example a face. The previews below the photo show how the cover looks as **Wide** (the link preview, 1.91:1), **Landscape** (the default tile, 3:2), **Square** (for example the Scrapbook theme) and **Portrait** (4:5); point at a preview to outline that cut on the photo. Click **Use focus point** to keep it, **Reset to middle** to centre it again, or **Cancel** (or the cross in the corner) to close the pop-up without a change. Save the album to keep the choice.

![The Set the focus point pop-up with the cover and its previews in four shapes](../../assets/albums-cover-focus.webp)

- **Set focus point**, next to **Choose cover** and **Remove**, opens the pop-up again later.
- The photo itself is never cut. Each theme keeps the point in view in its own shape on the album's tile, and the blurred link preview of unlisted and password-protected albums is cut around it too. The preview of a public album shows the whole photo.
- The point belongs to that photo. If you choose another cover, in the form, with **Use as cover** or because the cover photo left the album, the cover is centred again.
- Only people who may change the album's settings can set the point. That includes collaborators with the Editor role.
- The activity log shows a change as, for example, "Cover focus point: 80% / 30%".

## Deleting and restoring albums

**Move to trash** (at the top of the album's page, or in the row's menu in the albums list) moves an album to the trash. Albums in the trash are hidden on the site. While the trash holds albums, a trash can button with their number (**Trash**) appears above the albums list. It opens the trash, where each album has **Restore** and **Delete permanently**, also for several selected albums at once. **Back to Albums** returns to the list. Restoring and deleting need the same right: you own the album, or you have the permission "Delete every album".

- Albums inside it go to the trash with it. Restoring the album brings them back too, except albums that were already in the trash before.
- The photos an album owns (and those of albums inside it) are hidden on the site until you restore it, unless a collection that is not in the trash shows them. The confirmation says how many albums and photos this concerns. Moving a collection to the trash hides only the collection; the trash of collections says so, and the photos stay in their albums.
- In Media, such photos show **Not on the site** on their tile, and in the list their albums are marked "(in the trash)".
- Clicking an album in the trash opens its page read-only: you can look at its **Settings** and **Photos** tabs, but change nothing until you restore it.
- **Delete permanently** removes the album for good. Albums inside it move up one level. The confirmation says how many photos the album owns: by default they move to the album owner's "Unsorted uploads" (see [System albums](#system-albums)), so nothing is lost. Tick **Delete these photos permanently instead** to remove them too; photos used on a page or shown in another collection are always kept. Deleting a collection only removes the collection. Photos uploaded by the album's collaborators are never deleted this way: they move to the uploader's own "Unsorted uploads". Deleting several albums at once works the same way.

## System albums

Everyone who uploads photos gets private albums of their own, created when they are first needed:

- **Unsorted uploads**: photos uploaded without choosing an album, in the media picker or in Media, and photos that were taken out of an album. They leave it as soon as they are moved into another album.
- **Page images**: photos uploaded while writing pages. They are shown on those pages even though this album is private. See [Pages](pages.md).
- **Site images**: photos uploaded in the picker of a theme's image setting. They are shown on the site while the theme uses them, even though this album is private. See [Choosing an image](../administration/themes.md#choosing-an-image).

All of them appear among your own albums in the albums list in the admin, so you can sort your unsorted uploads from there; others only see them with the permission "See every album". On your "My albums" page on the site, "Page images" and "Site images" are listed among your own albums, while "Unsorted uploads" sits in the first row next to the Favorites tile (see [My albums](../members-and-visitors/the-site.md#my-albums)). Like Favorites, it is only shown while it holds photos; the same goes for the home page, where an empty "Unsorted uploads" is hidden. When an administrator deletes your account and gives your albums to someone else, the photos in these albums join that person's own albums of the same kind. If a system album is moved to the trash, it is restored automatically the next time it is needed.
