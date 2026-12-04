<?php

namespace Renatio\DropboxAdapter\Classes;

use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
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
     * File lists ask for a link per file, so one outage would otherwise log once per file.
     */
    protected const FAILURE_REPORTED_KEY = 'renatio.dropboxadapter.link_failure_reported';

    /**
     * Backend file lists call this for every file, so a failure must not break the page.
     *
     * @param  array<string, mixed>  $options
     */
    public function getTemporaryUrl(string $path, DateTimeInterface|int|null $expiration = null, array $options = []): ?string
    {
        try {
            return $this->getUrl($path);
        } catch (Throwable $e) {
            if (! $this->isMissingPath($e) && Cache::add(self::FAILURE_REPORTED_KEY, true, 60)) {
                report($e);
            }

            return null;
        }
    }

    /**
     * Spatie maps every 400 and 409 to BadRequest, including a malformed token.
     */
    protected function isMissingPath(Throwable $e): bool
    {
        return $e instanceof BadRequest
            && $e->response->getStatusCode() === 409
            && str_starts_with($e->getMessage(), 'path/');
    }

    /**
     * The inherited method asks Dropbox for the path without the configured root.
     */
    public function getUrl(string $path): string
    {
        return $this->getClient()->getTemporaryLink($this->applyPathPrefix($path));
    }
}
