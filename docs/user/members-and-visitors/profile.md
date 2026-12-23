---
order: 20
---

# Your profile

Everyone with an account has a profile page on the site. Once you are logged in, open the menu with your name in the header and choose **Profile**.

![The profile page](../../assets/profile-page.webp)

## Profile picture

Click **Upload picture** (or **Change picture**) and choose a JPEG, PNG, WebP or GIF picture of up to 5 MB. A pop-up, **Position your picture**, shows it in a round frame:

- Drag the picture with the mouse or your finger to move it.
- Zoom with the **Zoom** slider, the mouse wheel, two fingers, or the **+** and **-** keys. The arrow keys move the picture.
- Click **Apply** to keep the position. **Cancel** (or the cross in the corner, or the Esc key) before the first **Apply** drops the picture you just chose; a picture you saved earlier stays as it was.

Until you save, **Adjust** next to the button opens the pop-up again. Click **Save picture**. Only the chosen square is kept, at 256 pixels, and the original is not stored; to change the position later, upload the picture again. If you do not touch the frame, the middle of the picture is used. The picture is shown in the header, in the admin and next to your name in lists. Without a picture, your initials are shown. **Remove** deletes it again.

![The pop-up for positioning a profile picture in a round frame](../../assets/profile-picture-crop.webp)

Profile pictures are only shown to people who are logged in.

## Profile information

- **Name** and **E-mail**: how you appear in the gallery and where e-mails, such as password reset links, are sent. To change your e-mail address, you also enter your current password. If you only sign in through another provider, first set a password with **Forgot password?** on the login page. After changing your e-mail address you get a link to confirm the new one, and you need to click it before you can use the gallery again (while the gallery can send e-mail). The old address gets an e-mail about the change, so you would notice if someone else made it (see [Notifications](notifications.md)).
- **Language**: the language of the site, the admin and the e-mails you get. Choose **Site default** to follow the language the administrators chose for the whole site. See [Languages](../administration/languages.md).

Click **Save** to keep your changes.

## Password

Under **Change password**, enter your current password and a new one twice. The new password needs at least 12 characters. You then get a notification, and an e-mail, that your password was changed. Every other device where you are logged in is signed out (see [Where you're signed in](#where-youre-signed-in)), but your [app passwords](#app-passwords) keep working.

If you forgot your password, log out and use **Forgot password?** on the login page.

## Two-factor sign-in

With two-factor sign-in, a code from an authenticator app on your phone is asked for after your password, so a stolen password is not enough to get into your account. It is optional, and each person turns it on for their own account. Any app that makes six-digit one-time codes works.

### Turning it on

1. Under **Two-factor sign-in**, click **Set up two-factor sign-in**, enter your password and click **Continue**. If you only sign in through another provider, first set a password with **Forgot password?** on the login page.
2. Scan the QR code with your app. If you cannot scan it, type the key shown below it into the app.
3. Enter the six digits your app shows under **Code from the app** and click **Turn on two-factor sign-in**.
4. Save the recovery codes that now appear, for example in a password manager or on paper. They are only shown now.

![The two-factor set-up with the QR code and the field for the code](../../assets/profile-two-factor.webp)

Nothing changes about signing in until you have confirmed with a code. Only the browser you started the set-up in shows the QR code and can confirm it; **Cancel** drops the set-up.

Turning two-factor sign-in on does not sign out browsers where you are already logged in, and browsers you had chosen **Keep me logged in** on keep getting in without a code. To end them, use **Sign out other devices** under [Where you're signed in](#where-youre-signed-in).

[Logging in](the-site.md#logging-in) describes what you see from then on.

### Recovery codes

Each recovery code lets you in once instead of a code from the app, for example when you lost your phone. The profile later only says how many you have left. **New recovery codes** asks for your password, shows a new set once and stops the old ones from working.

### Turning it off

Click **Turn off two-factor sign-in** and enter your password. You get a notification, and an e-mail, about it (see [Notifications](notifications.md)). To move to another phone, turn it off and set it up again.

If you lost your phone, log in with a recovery code, then turn two-factor sign-in off and set it up with the new phone. If you have no recovery codes either, ask an administrator to [turn it off for you](../administration/users-and-permissions.md#two-factor-sign-in).

## Where you're signed in

Under **Where you're signed in** you see the browsers where your account is logged in right now. Each one has a short name such as "Firefox on macOS". Sessions that started before the gallery kept these names show as "Unknown device". The browser you are using says **This device**; the others say when they were **Last active**.

- **Sign out** next to a device logs that browser out. It has to log in again the next time it opens the gallery.
- **Sign out other devices** asks for your password and logs out every browser except this one, including browsers where someone chose "Keep me logged in". It does not end your [app passwords](#app-passwords).

A single **Sign out** does not cancel "Keep me logged in": a browser that was remembered can log itself in again. If you do not recognise a device, use **Sign out other devices** and choose a new password.

The gallery only stores the short browser and system name, never the full browser details or the IP address. This section is only shown when the gallery keeps its sessions in the database, which is the default. An administrator can also sign you out of your devices; you are then told in the gallery and by e-mail (see [Notifications](notifications.md)).

## App passwords

Some apps cannot show a login page, for example when you open the gallery as a network drive with [WebDAV](../content/webdav.md). They never accept your account password. Instead you make an app password for each app or device, so you can revoke one without touching the others.

![The App passwords section on the profile page](../../assets/profile-app-passwords.webp)

1. Under **App passwords**, click **Create app password**.
2. Give it a **Name**, for example "Laptop" or "Phone", enter your **Password** to confirm and click **Create app password**.
3. Copy the new password from **Your new app password**. It is only shown now; if you lose it, revoke it and make a new one.
4. In the app, sign in with your e-mail address and this app password.

Each app password is listed with its name and when it was **Last used** (or **Never used**). **Revoke** ends one for good; the app asks for a new one the next time it signs in.

- An app password only works for apps that ask for it, never for the login page of the site.
- It skips [two-factor sign-in](#two-factor-sign-in): the app does not ask for a code. Keep app passwords as private as your password.
- Changing your password or using **Sign out other devices** does not revoke them. If you lose a device, revoke its app password here, one by one.
- The gallery only keeps a scrambled form of the password, so nobody, including administrators, can read it later.

## Linked accounts

If your gallery offers sign-in with other accounts (see [Plugins and sign-in](../administration/plugins.md#single-sign-on)), the profile page lists them under **Linked accounts**. Click **Link** to connect one; afterwards you can log in with it in addition to your password. Click **Unlink** to remove it.

## Your photos

If you uploaded photos, **Download my photos** downloads all of them (not those in the trash) as one zip file, in folders named after the albums they belong to. Use it to keep a copy before deleting your account.

## Deleting your account

**Delete account** (an outlined button; the confirm button in the dialog is red) removes your account permanently. You need to enter your password to confirm.

If you own albums, the dialog lists them and your account is only deleted once you tick **Delete my albums and photos with my account**. Otherwise click **Cancel** or the cross in the corner: nothing is deleted. To keep your albums, ask an administrator to give them to someone else before you delete your account.

When you confirm, the following is deleted permanently, without going to the trash:

- your albums and collections;
- the photos in your albums, unless a collection of someone else shows them: those photos are kept and move to that person's "Unsorted uploads";
- your "Unsorted uploads".

Your "Page images" and "Site images" stay, because they are shown on pages and on the site.

Albums of other people inside your albums are kept and move up a level. Photos you added to other people's albums stay there, and so do your photos that other people's collections show.
