<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Exception\ClientException;

/**
 * The Dropbox client would hand an OAuth rejection to its API error parser, which expects
 * an error_summary that OAuth error responses do not have.
 */
class OAuthRejection
{
    public function __construct(public string $error, public string $reason)
    {
    }

    /**
     * Anything but an OAuth rejection, such as a 429, stays an HTTP error.
     */
    public static function fromException(ClientException $exception): ?self
    {
        $response = $exception->getResponse();

        if (! in_array($response->getStatusCode(), [400, 401], true)) {
            return null;
        }

        $body = json_decode((string) $response->getBody(), true);
        $error = $body['error'] ?? null;

        if (! is_string($error) || $error === '') {
            return null;
        }

        $description = $body['error_description'] ?? null;

        return new self(
            $error,
            is_string($description) && $description !== '' ? "{$error}: {$description}" : $error,
        );
    }
}
