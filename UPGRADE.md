# Upgrade guide

Versions not listed here need no action. Back up the database before upgrading.

## Upgrading To 4.1.0

- The `root` option of a `dropbox` disk now really scopes it to that folder. Before, files went to the app folder's top
  level. If a disk has `root`, move the existing files into that folder or remove `root` from the disk configuration.

## Upgrading To 3.0.0

Plugin requires October CMS version 3.0 or higher, Laravel 9.0 or higher and PHP >=8.0.

Drop support for October CMS version 2.x.
