# Dropbox Adapter Plugin

Dropbox v2 API filesystem adapter for [October CMS](https://octobercms.com).

> **Important note:** This plugin is primarily intended as a storage option for the
> [Backup Manager plugin](https://octobercms.com/plugin/renatio-backupmanager). Using Dropbox for the `media` and
> `uploads` disks is not supported, see [Media and uploads disks](#media-and-uploads-disks).

## Features

* A `dropbox` disk set up in the backend, or a filesystem driver for `config/filesystems.php`
* OAuth2 refresh tokens, renewed automatically
* Credentials stored encrypted in the backend settings, with a connection test
* Retries for throttled and transient Dropbox failures
* Temporary download links through `Storage::disk('dropbox')->temporaryUrl()`

## Requirements

This plugin requires PHP 8.2 and October CMS 4.0 or higher.

## Installation

There are a couple of ways to install this plugin.

1. Use the October [Marketplace](https://octobercms.com/help/site/marketplace) and the __Add to project__ button.
2. Use the October backend area *Settings > System > Software Updates > Install Packages* and type
   __Renatio.DropboxAdapter__.
3. Use the `php artisan plugin:install Renatio.DropboxAdapter` command.
4. Use `composer require renatio/dropboxadapter-plugin` in the project root.

## Permissions

The backend settings page needs the **Manage Dropbox settings** permission, on the **Dropbox Adapter** tab of
**Settings → Team → Role Permissions**. The Developer role has it by default; super users bypass it.

## Creating a Dropbox app

1. Create an app in the [App Console](https://www.dropbox.com/developers/apps) with the **Scoped access** API.
2. Choose the access type:
   * **App folder**: the app sees only `Apps/<app name>` in your Dropbox. Recommended for backups.
   * **Full Dropbox**: the app sees every file in the account.
3. On the **Permissions** tab enable `files.metadata.read`, `files.metadata.write`, `files.content.read`,
   `files.content.write` and `account_info.read` (used by the connection test), then click **Submit**. Without
   `files.content.write` every upload fails with `missing_scope`, and without `files.content.read` a backup uploads but
   cannot be downloaded.

Change the permissions before you generate a token: a token keeps the permissions it was issued with.

## Getting a refresh token

You need the **App key** and **App secret** from the app's **Settings** tab.

### In the backend

1. Open *Settings > System > Dropbox Adapter* and enter the app key and app secret.
2. Click **Open Dropbox** and allow access in the new tab.
3. Paste the access code Dropbox shows and click **Save code** within a few minutes.

The plugin exchanges the code for a refresh token, saves it with the rest of the form and tests the connection.
**Disconnect** revokes the access again and removes the saved credentials.

### Manually

Use this when you keep the credentials in `.env`.

1. Open this address in a browser, with your app key in place of `APP_KEY`, and allow access:

   ```
   https://www.dropbox.com/oauth2/authorize?client_id=APP_KEY&response_type=code&token_access_type=offline
   ```

2. Copy the access code Dropbox shows and exchange it within a few minutes:

   ```bash
   curl https://api.dropbox.com/oauth2/token \
       -d code=ACCESS_CODE \
       -d grant_type=authorization_code \
       -u APP_KEY:APP_SECRET
   ```

3. Keep the `refresh_token` value from the response. It does not expire until you revoke the app's access.

## Configuration

### Backend settings

Connect to Dropbox in *Settings > System > Dropbox Adapter*, see [Getting a refresh token](#getting-a-refresh-token).
The plugin then registers a disk named `dropbox`, so there is no configuration file to edit. **Dropbox folder** sets the folder where this disk stores files.
Secrets are encrypted before they are stored. The **Test connection** button checks the credentials against the Dropbox
API without writing any files.

### Configuration file

To keep the credentials in `.env`, or to use another disk name, add a disk to the `disks` array in
`config/filesystems.php`:

```php
'dropbox' => [
    'driver' => 'dropbox',
    'app_key' => env('DROPBOX_APP_KEY'),
    'app_secret' => env('DROPBOX_APP_SECRET'),
    'refresh_token' => env('DROPBOX_REFRESH_TOKEN'),
],
```

A disk named `dropbox` in this file replaces the one from the backend settings, including its folder. A disk that
defines the driver alone, without any credentials, uses the credentials from the backend settings.

The plugin exchanges the refresh token for an access token, caches it encrypted in the application cache and renews it
when Dropbox rejects it.

### Access token (legacy)

```php
'dropbox' => [
    'driver' => 'dropbox',
    'authorization_token' => env('DROPBOX_ACCESS_TOKEN'),
],
```

A token generated in the App Console today is short-lived: it starts with `sl.` and stops working after about four
hours, although the connection test passes right after you paste it. Only tokens issued long ago are long-lived. Use a
refresh token for anything that has to keep working. If both are configured, the refresh token takes precedence.

### Root folder

The `root` option scopes a disk from `config/filesystems.php` to a folder:

```php
'root' => '/backups',
```

### Dropbox Business

Two more options are available for a disk in `config/filesystems.php`:

```php
'namespace_id' => env('DROPBOX_NAMESPACE_ID'),
'team_member_id' => env('DROPBOX_TEAM_MEMBER_ID'),
```

- `namespace_id` is the ID of a team folder or a team space. Paths, including `root`, are then relative to it, so
  backups do not end up in one employee's private folder.
- `team_member_id` selects the member a token of a team app acts for. Leave it out with a regular user's token.

## Backup Manager

Save the credentials in the backend settings or configure a disk as above, then select it in the Backup Manager
settings, on the **Destination** tab, under **Disks**.

## Testing a disk from the console

```bash
php artisan dropbox:test
php artisan dropbox:test my-disk
```

The command runs the same checks as the **Test connection** button on the `dropbox` disk, or on the disk you name, and
shows whether its credentials come from `config/filesystems.php` or from the backend settings. It exits with a non-zero
code when a check fails, so it can guard a deployment or feed your monitoring.

## Temporary URLs

The disk can create temporary download links for your own code:

```php
Storage::disk('dropbox')->temporaryUrl('backup.zip', now()->addHour());
```

Dropbox decides how long a link lives, about four hours, whatever expiration you pass.

## Media and uploads disks

Dropbox works well for backups, where files are written and read by the application itself. It is **not supported for
the `media` and `uploads` disks**, because October builds public asset URLs for those disks by concatenating
`filesystems.disks.{disk}.url` with the file path, and Dropbox has no permanent public URL scheme. Files would upload
successfully but render as broken links in the backend and on the frontend.

Two further limitations apply if you are considering it anyway:

- `|resize` on a media path string cannot resolve a Dropbox-backed file, because October's resizer only accepts sources
  on a `local` disk. Resizing attachment models still works, since those are downloaded to a temporary file first.
- Every file listing costs Dropbox API calls for size and modification time, which makes the media manager noticeably
  slower than a local or S3 disk.

Making these disks usable would require a route that streams files through the application, which is outside the scope
of this plugin.

## Like this plugin?

If you like this plugin, give this plugin a Like or Make donation with [PayPal](https://www.paypal.me/mplodowski).

## My other plugins

Please check my other [plugins](https://octobercms.com/author/Renatio).

## Support

Please use the [GitHub Issues Page](https://github.com/mplodowski/dropboxadapter-plugin/issues) to report any issues
with the plugin.

> Reviews should not be used for getting support or reporting bugs, if you need support please use the Plugin support link.
