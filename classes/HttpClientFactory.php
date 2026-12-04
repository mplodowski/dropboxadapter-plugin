<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;

/**
 * cURL waits up to 300 s for a connection and never gives up on a transfer by default,
 * which retries multiply and a backend request cannot afford.
 */
class HttpClientFactory
{
    protected const CONNECT_TIMEOUT = 10;

    /**
     * A transfer slower than this many bytes per second for STALL_TIMEOUT seconds is
     * aborted. A total timeout would cut off large upload chunks on a slow link.
     */
    protected const STALL_SPEED = 1024;

    /**
     * cURL counts the wait for Dropbox's answer as a stall, and committing a large upload
     * session or deleting a big folder can take minutes.
     */
    protected const STALL_TIMEOUT = 300;

    protected const CONNECTION_TEST_TIMEOUT = 10;

    public function forDisk(?callable $handler = null): GuzzleClient
    {
        $options = [
            'handler' => RetryHandler::stack($handler),
            'connect_timeout' => self::CONNECT_TIMEOUT,
        ];

        if ($this->hasCurl()) {
            $options['curl'] = [
                CURLOPT_LOW_SPEED_LIMIT => self::STALL_SPEED,
                CURLOPT_LOW_SPEED_TIME => self::STALL_TIMEOUT,
            ];
        } else {
            $options['read_timeout'] = self::STALL_TIMEOUT;
        }

        return new GuzzleClient($options);
    }

    protected function hasCurl(): bool
    {
        return extension_loaded('curl');
    }

    /**
     * Runs inside a backend request, so it fails fast instead of retrying: the user can
     * simply test again.
     */
    public function forConnectionTest(?callable $handler = null): GuzzleClient
    {
        return new GuzzleClient([
            'handler' => HandlerStack::create($handler),
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'timeout' => self::CONNECTION_TEST_TIMEOUT,
        ]);
    }
}
