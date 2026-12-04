<?php

namespace Renatio\DropboxAdapter\Classes;

use DateTimeInterface;
use Spatie\Dropbox\Exceptions\BadRequest;
use Spatie\FlysystemDropbox\DropboxAdapter;
use Throwable;

/**
 * Adds temporary link support to the Dropbox adapter.
 *
 * Dropbox has no permanent public URL scheme, but it can issue links that stay valid for
 * about four hours. October detects support by looking for getTemporaryUrl() on the
 * adapter itself, so the method has to live here rather than only on the disk.
 */
class TemporaryUrlAdapter extends DropboxAdapter
{
    /**
     * Backend file lists call this for every file, so a failure must not break the page.
     *
     * @param  array<string, mixed>  $options
     */
    public function getTemporaryUrl(string $path, DateTimeInterface|int|null $expiration = null, array $options = []): ?string
    {
        try {
            return $this->getUrl($path);
        } catch (BadRequest) {
            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The inherited method asks Dropbox for the path without the configured root.
     */
    public function getUrl(string $path): string
    {
        return $this->getClient()->getTemporaryLink($this->applyPathPrefix($path));
    }
}
