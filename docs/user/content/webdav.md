---
order: 35
---

# Working with albums over WebDAV

WebDAV lets you open your albums as a network drive on your computer: albums show up as folders and photos as files, so you can drag photos in with the file manager instead of the browser. It is off by default; an administrator turns it on under **Settings → Users & visitors → WebDAV** (see [WebDAV](../administration/settings.md#webdav)).

You need two things: your role must have the permission "Use WebDAV" (administrators, moderators and uploaders have it by default; see [Permissions](../administration/users-and-permissions.md#permissions)), and an [app password](../members-and-visitors/profile.md#app-passwords) from your profile.

## Connecting

The address is your site's address followed by `/dav`, for example `https://gallery.example.com/dav`. Sign in with your **e-mail address** and an **app password**, not your account password. Two-factor sign-in is not asked for.

- **macOS Finder**: choose **Go → Connect to Server**, enter the address and click **Connect**.
- **Windows**: in File Explorer choose **Map network drive** and enter the address. Windows only signs in with a password when the address starts with `https://`.
- **Linux**: enter the address in your file manager, usually as `davs://` followed by the site name and `/dav`.
- **Apps** such as Cyberduck or WinSCP: choose WebDAV and enter the site name, the path `/dav` and your login.

Opening the address in a web browser shows only a short XML message. That is expected: WebDAV is meant for file managers and apps, not for browsers.

### If Finder or Windows cannot connect

On a site that runs on Apache or LiteSpeed, macOS Finder and Windows cannot connect when the file `public/.htaccess` in the gallery's folder lacks the line below, even though the browser shows the XML message at `/dav`. The web server then redirects the folder address, and these programs do not follow that redirect. An administrator fixes it once by adding the line directly under the comment `# Redirect Trailing Slashes If Not A Folder...`:

```apache
RewriteCond %{REQUEST_URI} !/dav(/|$)
```

Updates keep your existing `public/.htaccess`, so they do not add the line for you. New installations already have it. Sites on nginx are not affected.

## What you see

- **Folders** are the albums you may work on: your own, albums you work on as a collaborator (see [Working on an album together](sharing.md#working-on-an-album-together)) and, with the permission "Edit every album", all albums. Sub-albums appear inside their album, like in the album tree. Collections and the system albums ("Unsorted uploads", "Page images" and "Site images") never appear.
- **Files** are the original photos. When [Remove location from downloads](../administration/settings.md#albums) is on, the GPS position is left out of photos you may not edit yourself.
- Albums or photos with the same name get their number added, for example "Holiday (12)", so every entry stays unique.

## What you can do

- **Upload photos** into an album. The usual limits apply: the largest photo, the accepted file types, [photo compression](../administration/settings.md#uploads) and your [storage limit](../administration/users-and-permissions.md#storage-limits).
- **Create an album**. At the top level you need the permission "Create albums"; inside an album you need what **Add album inside** needs. New albums are private.
- **Rename an album.**
- **Move a photo** into another album.
- **Delete a photo or an album.** It goes to the trash, like in the admin (see [Deleting and restoring albums](albums.md#deleting-and-restoring-albums)).

What does not work: renaming or overwriting photos, copying, and moving albums. Upload the photo again instead of copying it.

Files your computer adds for itself, such as `._` files, `.DS_Store` and `Thumbs.db`, and the empty placeholder files some programs create before the real upload, are not photos and never show up in an album. They are kept aside and removed together with unfinished uploads.
