<?php

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Renatio\DropboxAdapter\Classes\HttpClientFactory;

describe('HttpClientFactory', function () {
    it('limits how long the disk client waits for a connection or a stalled transfer', function () {
        $client = (new HttpClientFactory)->forDisk();

        expect($client->getConfig('connect_timeout'))->toBeGreaterThan(0)
            ->and($client->getConfig('timeout'))->toBeNull()
            ->and($client->getConfig('curl'))->toHaveKeys([CURLOPT_LOW_SPEED_LIMIT, CURLOPT_LOW_SPEED_TIME]);
    })->skip(! extension_loaded('curl'), 'The stall limit is a cURL option.');

    it('bounds a stalled transfer with a read timeout when cURL is missing', function () {
        $factory = new class extends HttpClientFactory
        {
            protected function hasCurl(): bool
            {
                return false;
            }
        };

        $client = $factory->forDisk();

        expect($client->getConfig('read_timeout'))->toBe(300)
            ->and($client->getConfig('curl'))->toBeNull();
    });

    it('bounds the connection test and does not wait out a Retry-After', function () {
        $mock = new MockHandler([
            new Response(429, ['Retry-After' => '60'], '{"error_summary":"too_many_requests/"}'),
            new Response(200),
        ]);
        $client = (new HttpClientFactory)->forConnectionTest($mock);

        $started = microtime(true);

        expect(fn () => $client->request('POST', 'https://api.dropboxapi.com/2/users/get_current_account'))
            ->toThrow(ClientException::class)
            ->and(microtime(true) - $started)->toBeLessThan(1)
            ->and($mock->count())->toBe(1)
            ->and($client->getConfig('timeout'))->toBeGreaterThan(0);
    });
});
