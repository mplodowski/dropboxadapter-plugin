# Upgrade guide

Versions not listed here need no action. Back up the database before upgrading.

## Upgrading To 4.1.0

- The plugin requires October CMS 4.x and PHP 8.2. If you are still running October CMS 3, stay on 4.0.2.
- The new backend settings page needs the **Manage Dropbox settings** permission, which only the Developer role has by
  default. Grant it to other roles that should manage the credentials.
- Dropbox no longer issues long-lived access tokens, so a disk with `authorization_token` stops working once its token
  expires. Switch to a refresh token, see [Getting a refresh token](README.md#getting-a-refresh-token).
- The `root` option of a `dropbox` disk now really scopes it to that folder. Before, files went to the app folder's top
  level. If a disk has `root`, move the existing files into that folder or remove `root` from the disk configuration.

## Upgrading To 3.0.0

The plugin requires October CMS version 3.0 or higher, Laravel 9.0 or higher and PHP >=8.0.

Drops support for October CMS version 2.x.
