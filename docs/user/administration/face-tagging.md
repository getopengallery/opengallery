---
order: 53
---

# Face tagging

The **Face tagging** plugin finds the faces on your photos, groups them by person and tags the photos with their names. Faces are looked for in the web browser of a person who may use the plugin; photos are not sent to any other server.

Please read [Privacy](#privacy) before you turn it on.

## Setting it up

1. Turn **Face tagging** on under [Appearance & extensions → Plugins](plugins.md#turning-plugins-on-and-off). It is off until you do.
2. Open **Settings → Face tagging** and choose **Set up database**. The button is only there while the database is not set up. Later installations and updates keep the database current while the plugin is on.
3. Choose who may use it and how the library is shared, and click **Save**.
4. Open **Faces** in the **Gallery** group of the admin and leave the page open while it looks at your photos.

Until the database is set up, the **Faces** page says that face tagging is not set up yet. People with the permission "Turn plugins on and off" get an **Open settings** button there.

## Settings

Opening **Settings → Face tagging** needs the permission "Turn plugins on and off".

![The Face tagging settings with access, library and matching](../../assets/face-tagging-settings.webp) <!-- TODO: screenshot of Settings → Face tagging after set-up -->

### Access

People with the permission "Turn plugins on and off" who can open the admin may always use face tagging. Everyone else must be able to open the admin and also have one of the **Roles that may use it** or be a member of one of the **Groups that may use it**. [Album collaborators](../content/sharing.md#working-on-an-album-together) can open a reduced admin, so one with a chosen role or group may use face tagging too.

### Library

**Who shares the people** decides how faces and people are kept apart:

- **Everyone has their own library** (the default): each person sorts the faces on the photos they uploaded. Nobody sees another person's faces or people. Photos are only looked at when their uploader opens **Faces**, so photos uploaded by people who may not use face tagging are not looked at.
- **One shared library**: everyone with access works on the same people, using the faces on the photos they can see in the media library. Everyone sees all names in the list of people. Renaming, merging or deleting a person affects all of that person's faces and tags, also on photos you cannot see or edit. A face on a photo you cannot open, for example in a password-protected album, can still be listed, with a blank picture and the photo's title as in the media library.

If you switch later, people stay assigned to whoever created them. In the shared library everyone with access sees them; back in separate libraries each person sees only the people they created.

### Matching

- **How similar two faces must be (percent)**: from 30 to 95, 60 by default. Higher means fewer wrong matches but more faces left unnamed; lower means more faces named automatically, with more mistakes. It applies to matching from then on.
- **How sure the detector must be (percent)**: from 20 to 95, 50 by default. Higher means fewer things wrongly taken for faces, but more small or turned faces missed. It applies to photos looked at from then on.

### Recent changes

Lists the last 20 renames, merges, splits, moves, deletions and account links, with the date and who made them.

### Buttons at the top

- **Scan all photos again**: every photo is looked at again the next time someone has the **Faces** page open. Names and your corrections are kept.
- **Remove face data**: deletes every detected face, person and face descriptor. This cannot be undone. Photos and their tags stay, unless you turn on **Also remove the tags face tagging added to photos**; tags added by hand always stay. If you want to stop using face tagging, turn the plugin off afterwards: while it stays on, the next update of the gallery creates its empty database again.

## Looking for faces

Photos are looked at only while the **Faces** page is open in the browser of a person who may use the plugin. New uploads wait until then.

- While photos are waiting, a panel on the page shows a progress bar and how many photos are left. **Pause** stops it and **Continue** goes on; a pause is remembered when you reload the page in the same tab.
- You can close the page at any time. It goes on where it left off the next time.
- Once all waiting photos are done, it stops. For photos uploaded after that, reload the page.
- A photo is queued once its preview image has been created.
- In the shared library, a photo that is only in password-protected albums waits until its uploader or someone with the permission "See every album" has **Faces** open. A photo that is only in albums in the trash waits for its uploader.
- A photo that could not be looked at is not tried again until you choose **Scan all photos again**.
- You need a current web browser. A graphics card is used when the browser offers one; without it, looking at photos is much slower and the page says so.
- The first time, the browser downloads about 11 MB for face detection.

## Naming faces

The **Faces** page looks much like the [media library](../content/photos.md). It opens on the unnamed faces. The **Unnamed** / **People** switch at the right end of the toolbar, with the number of each, changes between faces and people (on a phone it shows only icons and numbers). Switching does not reload the page, so looking for faces goes on; the search is cleared.

![The Faces page with unnamed faces as square tiles, the Ignore and Name buttons in the top corners of a tile, and the Unnamed and People switch](../../assets/face-tagging-unnamed.webp) <!-- TODO: screenshot of the Faces page showing unnamed faces with one tile hovered (use no real people's faces) -->

Faces are shown as square tiles, 50 per page at first. Click a face to open its photo in the admin; this only works for photos you may view. Each unnamed face has two buttons, which appear when you point at the tile or reach it with the keyboard and are always shown on touch screens:

- **Name** (the person with a plus, top right): choose who it is in the **Person** field. Opening it lists the people you already have; type to narrow the list, or choose the last row, **Create person** with the name you typed. It reads **Create another person** when someone in your library (the shared one, or your own) already has that name, ignoring capitals. That row is only offered for a name with at least one letter or number and at most 50 characters. Unnamed faces that look similar enough are added to the same person, and so are matching faces on photos looked at later.
- **Ignore** (the crossed-out eye, top left): for things that are no face, or people you do not want to sort. After you confirm, the face is hidden for good and its face descriptor deleted.

Unnamed faces cannot be selected; you name or ignore them one at a time.

## People

Switch to **People** for the list of people: a face, the name, the number of faces and the linked account, 25 per page at first. The account links to the user for those who may edit that user. While there are no people yet, **Name a face** takes you back to the unnamed faces. Click a person to see their faces.

![A person's page with their faces as tiles and the buttons Rename, Merge, Link account, Add missing tags and Delete person](../../assets/face-tagging-person.webp) <!-- TODO: screenshot of a person's page (use no real people's faces) -->

On a person's page, click faces to select them (**Select all** selects the faces on all pages that match the search); the eye on a tile (**Open details**) opens the photo. Then choose from the **Actions** menu:

- **Move**: move them to another person. The **Person** field works as under [Naming faces](#naming-faces), without the current person. To split a person, select the wrong faces, choose **Move**, type a name and choose the last row (**Create person** or **Create another person**).
- **Not this person**: the faces become unnamed and are not assigned automatically again. You can still name them yourself.
- **Ignore**: hides the faces for good and deletes their face descriptors, as for unnamed faces.

For the person as a whole, use the buttons at the top of their page. In the list of people the same actions, except **Rename**, are in the **…** menu of each row.

- **Rename**: changes the name and the tag.
- **Merge**: all faces and tags move to the person you choose, and this one is deleted.
- **Link account**: see [Images of you](#images-of-you). Leave the field empty to remove the link.
- **Add missing tags** (while tagging is on): adds the person's tag to their photos that you may edit and that do not have it yet. It does not bring back a tag someone removed by hand.
- **Delete person**: always deletes their faces and face descriptors too, and removes the tags added for them. Photos stay. This cannot be undone. The faces are only found again with **Scan all photos again**.

## Names and tags

A person's name becomes a [tag](../content/tags.md) on their photos, so the search on the site finds them. A photo is tagged only if the person doing the naming (or looking for faces) may edit it. Face tagging only removes tags it added itself.

Two people with the same name stay separate: their tags are "Anna" and "Anna (2)". If a person of that name exists, **Create another person** makes a second one; to add faces to the existing person, choose them from the list instead.

Tags are shared by the whole site, also with separate libraries:

- A "(2)" can show someone that another person already has someone of that name in their library.
- Names on public photos can be seen and searched by every visitor.

The [tag settings](settings.md#tags) apply. While tagging is off, people are saved but photos are not tagged. While only predefined tags are allowed, a photo is tagged only when the name is one of them. The **Faces** page says so in both cases.

## Images of you

When a person is linked to an account with **Link account**, that account gets an **Images of you** album next to Favorites on [My albums](../members-and-visitors/the-site.md#images-of-you). It only shows photos the account may already see. Linking gives no access to anything.

## Privacy

- Face descriptors, the numbers used to compare faces, are biometric data. As the site owner, make sure you have a legal basis for processing them, including consent where the law requires it, and tell the people on your photos.
- They are stored in your gallery's database. The face detection also guesses age and gender; those guesses are thrown away.
- Turning the plugin off keeps its data. **Remove face data** deletes all of it.
- Deleting a photo for good deletes its faces.
- With separate libraries, deleting an account deletes the people it created, their face data and the unnamed faces on its uploads. This does **not** happen when the account is deleted while the plugin is off. **Remove face data** removes everything.
- With the shared library, people stay when an account is deleted.
