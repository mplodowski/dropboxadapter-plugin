<?php

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Renatio\DropboxAdapter\Classes\RetryHandler;

/**
 * Builds a client whose retry delays are captured instead of slept through, so tests
 * can assert on the backoff without actually waiting.
 *
 * @param  array<int, Response|Throwable>  $responses
 * @return array{0: GuzzleClient, 1: ArrayObject}
 */
function retryingClient(array $responses): array
{
    $delays = new ArrayObject;
    $stack = RetryHandler::stack(new MockHandler($responses));

    $stack->push(function (callable $handler) use ($delays) {
        return function ($request, array $options) use ($handler, $delays) {
            if (isset($options['delay'])) {
                $delays[] = $options['delay'];
                $options['delay'] = 0;
            }

            return $handler($request, $options);
        };
    });

    return [new GuzzleClient(['handler' => $stack]), $delays];
}

function throttled(?string $retryAfter = null): Response
{
    return new Response(429, $retryAfter === null ? [] : ['Retry-After' => $retryAfter]);
}

describe('RetryHandler', function () {
    it('retries a throttled request until it succeeds', function () {
        [$client] = retryingClient([throttled(), throttled(), new Response(200, [], 'ok')]);

        $response = $client->request('GET', 'https://api.dropboxapi.com/test');

        expect($response->getStatusCode())->toBe(200);
    });

    it('retries server errors', function () {
        [$client] = retryingClient([new Response(503), new Response(200, [], 'ok')]);

        expect($client->request('GET', 'https://api.dropboxapi.com/test')->getStatusCode())->toBe(200);
    });

    it('retries connection failures', function () {
        [$client] = retryingClient([
            new ConnectException('Connection refused', new Request('GET', 'https://api.dropboxapi.com/test'), null, ['errno' => 7, 'pretransfer_time' => 0.0]),
            new Response(200, [], 'ok'),
        ]);

        expect($client->request('GET', 'https://api.dropboxapi.com/test')->getStatusCode())->toBe(200);
    });

    it('does not retry client errors that are not throttling', function () {
        [$client, $delays] = retryingClient([new Response(409, [], 'conflict'), new Response(200)]);

        $response = $client->request('GET', 'https://api.dropboxapi.com/test', ['http_errors' => false]);

        expect($response->getStatusCode())->toBe(409)
            ->and($delays)->toHaveCount(0);
    });

    it('gives up after the retry limit', function () {
        [$client] = retryingClient([throttled(), throttled(), throttled(), throttled()]);

        expect(fn () => $client->request('GET', 'https://api.dropboxapi.com/test'))
            ->toThrow(GuzzleHttp\Exception\ClientException::class);
    });

    it('backs off exponentially when no Retry-After is given', function () {
        [$client, $delays] = retryingClient([throttled(), throttled(), new Response(200)]);

        $client->request('GET', 'https://api.dropboxapi.com/test');

        expect($delays->getArrayCopy())->toBe([1000, 2000]);
    });

    it('honours a Retry-After header given in seconds', function () {
        [$client, $delays] = retryingClient([throttled('7'), new Response(200)]);

        $client->request('GET', 'https://api.dropboxapi.com/test');

        expect($delays->getArrayCopy())->toBe([7000]);
    });

    it('honours a Retry-After header given as a date', function () {
        [$client, $delays] = retryingClient([
            throttled(gmdate('D, d M Y H:i:s \G\M\T', time() + 5)),
            new Response(200),
        ]);

        $client->request('GET', 'https://api.dropboxapi.com/test');

        expect($delays[0])->toBeGreaterThan(3000)->toBeLessThanOrEqual(5000);
    });

    it('caps an unreasonably long Retry-After', function () {
        [$client, $delays] = retryingClient([throttled('3600'), new Response(200)]);

        $client->request('GET', 'https://api.dropboxapi.com/test');

        expect($delays->getArrayCopy())->toBe([60000]);
    });

    it('ignores a malformed Retry-After and falls back to backoff', function () {
        [$client, $delays] = retryingClient([throttled('not-a-date'), new Response(200)]);

        $client->request('GET', 'https://api.dropboxapi.com/test');

        expect($delays->getArrayCopy())->toBe([1000]);
    });

    it('ignores a Retry-After pointing into the past', function () {
        [$client, $delays] = retryingClient([
            throttled(gmdate('D, d M Y H:i:s \G\M\T', time() - 120)),
            new Response(200),
        ]);

        $client->request('GET', 'https://api.dropboxapi.com/test');

        expect($delays->getArrayCopy())->toBe([1000]);
    });

    it('does not resend a body it cannot rewind, which would upload an empty file', function () {
        [$client, $delays] = retryingClient([new Response(503), new Response(200)]);

        $response = $client->request('POST', 'https://content.dropboxapi.com/2/files/upload', [
            'body' => new NoSeekStream(Utils::streamFor('HELLO WORLD')),
            'http_errors' => false,
        ]);

        expect($response->getStatusCode())->toBe(503)
            ->and($delays)->toHaveCount(0);
    });

    it('does not resend a request that timed out after it was sent', function () {
        $request = new Request('POST', 'https://api.dropboxapi.com/2/files/delete_v2');
        [$client, $delays] = retryingClient([
            new ConnectException('cURL error 28: Operation too slow', $request, null, ['errno' => 28, 'pretransfer_time' => 0.3]),
            new Response(200),
        ]);

        expect(fn () => $client->send($request))->toThrow(ConnectException::class)
            ->and($delays)->toHaveCount(0);
    });

    it('does not resend a body it cannot rewind even when the connection never opened', function () {
        $request = new Request('POST', 'https://content.dropboxapi.com/2/files/upload', [], new NoSeekStream(Utils::streamFor('HELLO WORLD')));
        [$client, $delays] = retryingClient([
            new ConnectException('cURL error 6: Could not resolve host', $request, null, ['errno' => 6, 'pretransfer_time' => 0.0]),
            new Response(200),
        ]);

        expect(fn () => $client->send($request))->toThrow(ConnectException::class)
            ->and($delays)->toHaveCount(0);
    });

    it('does not resend a delete after a server error, but does after throttling', function () {
        [$failing, $failingDelays] = retryingClient([new Response(503), new Response(200)]);
        [$throttled] = retryingClient([throttled(), new Response(200)]);
        $delete = new Request('POST', 'https://api.dropboxapi.com/2/files/delete_v2');

        expect($failing->send($delete, ['http_errors' => false])->getStatusCode())->toBe(503)
            ->and($failingDelays)->toHaveCount(0)
            ->and($throttled->send($delete)->getStatusCode())->toBe(200);
    });

    it('retries a read whose connection dropped after the request went out', function () {
        $request = new Request('POST', 'https://content.dropboxapi.com/2/files/download');
        [$client] = retryingClient([
            new ConnectException('cURL error 52: Empty reply from server', $request, null, ['errno' => 52, 'pretransfer_time' => 0.01]),
            new Response(200),
        ]);

        expect($client->send($request)->getStatusCode())->toBe(200);
    });

    it('does not resend a delete when the handler cannot tell whether it went out', function () {
        $request = new Request('POST', 'https://api.dropboxapi.com/2/files/delete_v2');
        [$client, $delays] = retryingClient([
            new ConnectException('Connection reset', $request),
            new Response(200),
        ]);

        expect(fn () => $client->send($request))->toThrow(ConnectException::class)
            ->and($delays)->toHaveCount(0);
    });
});
