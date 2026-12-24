<?php

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Mockery\MockInterface;
use Renatio\DropboxAdapter\Classes\RefreshTokenProvider;

function tokenResponse(string $token, int $expiresIn = 14400): Response
{
    return new Response(200, [], json_encode([
        'access_token' => $token,
        'expires_in' => $expiresIn,
        'token_type' => 'bearer',
    ], JSON_THROW_ON_ERROR));
}

/**
 * Returns the provider plus an ArrayObject that collects the requests it sends,
 * so tests can assert on the exact HTTP traffic.
 *
 * @param  array<int, Response>  $responses
 * @return array{0: RefreshTokenProvider, 1: ArrayObject<int, array<string, mixed>>}
 */
function makeProvider(array $responses, ?Repository $cache = null): array
{
    $history = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    $provider = new RefreshTokenProvider(
        'test-app-key',
        'test-app-secret',
        'test-refresh-token',
        new GuzzleClient(['handler' => $stack]),
        $cache ?? new Repository(new ArrayStore),
    );

    /** @var ArrayObject<int, array<string, mixed>> $history */
    return [$provider, $history];
}

function unauthorizedException(string $tag = 'expired_access_token'): ClientException
{
    return new ClientException(
        'Unauthorized',
        new Request('POST', 'https://api.dropboxapi.com/2/files/list_folder'),
        new Response(401, [], json_encode(['error_summary' => "{$tag}/", 'error' => ['.tag' => $tag]], JSON_THROW_ON_ERROR)),
    );
}

describe('RefreshTokenProvider', function () {
    it('exchanges the refresh token for an access token', function () {
        [$provider] = makeProvider([tokenResponse('fresh-access-token')]);

        expect($provider->getToken())->toBe('fresh-access-token');
    });

    it('sends the refresh token grant with basic auth credentials', function () {
        [$provider, $history] = makeProvider([tokenResponse('fresh-access-token')]);

        $provider->getToken();

        $request = $history[0]['request'];
        parse_str((string) $request->getBody(), $body);

        expect($request->getMethod())->toBe('POST')
            ->and((string) $request->getUri())->toBe('https://api.dropbox.com/oauth2/token')
            ->and($body['grant_type'])->toBe('refresh_token')
            ->and($body['refresh_token'])->toBe('test-refresh-token')
            ->and($request->getHeaderLine('Authorization'))
            ->toBe('Basic ' . base64_encode('test-app-key:test-app-secret'));
    });

    it('caches the access token instead of refetching it', function () {
        [$provider, $history] = makeProvider([tokenResponse('cached-token')]);

        $provider->getToken();
        $provider->getToken();
        $provider->getToken();

        expect($history)->toHaveCount(1);
    });

    it('shares cached tokens between provider instances', function () {
        $cache = new Repository(new ArrayStore);

        [$first] = makeProvider([tokenResponse('shared-token')], $cache);
        $first->getToken();

        [$second, $secondHistory] = makeProvider([], $cache);

        expect($second->getToken())->toBe('shared-token')
            ->and($secondHistory)->toBeEmpty();
    });

    it('does not keep the access token readable in the cache', function () {
        $store = new ArrayStore;
        [$provider] = makeProvider([tokenResponse('secret-access-token')], new Repository($store));

        $provider->getToken();

        expect(json_encode($store->all()))->not->toContain('secret-access-token');
    });

    it('fetches a new token when the cached one was encrypted with another APP_KEY', function () {
        $cache = new Repository(new ArrayStore);

        [$first] = makeProvider([tokenResponse('old-key-token')], $cache);
        $first->getToken();

        useAnotherAppKey();

        [$second] = makeProvider([tokenResponse('new-key-token')], $cache);

        expect($second->getToken())->toBe('new-key-token');
    });

    it('fetches a new token when Dropbox rejects the current one', function () {
        [$provider, $history] = makeProvider([
            tokenResponse('stale-token'),
            tokenResponse('renewed-token'),
        ]);

        expect($provider->getToken())->toBe('stale-token')
            ->and($provider->refresh(unauthorizedException()))->toBeTrue()
            ->and($provider->getToken())->toBe('renewed-token')
            ->and($history)->toHaveCount(2);
    });

    it('ignores errors that are not authorization failures', function () {
        [$provider, $history] = makeProvider([tokenResponse('unchanged-token')]);
        $provider->getToken();

        $conflict = new ClientException(
            'Conflict',
            new Request('POST', 'https://api.dropboxapi.com/2/files/upload'),
            new Response(409, [], '{"error_summary":"path/conflict/"}'),
        );

        expect($provider->refresh($conflict))->toBeFalse()
            ->and($provider->getToken())->toBe('unchanged-token')
            ->and($history)->toHaveCount(1);
    });

    it('expires the cached token before Dropbox does', function () {
        /** @var Repository&MockInterface $cache */
        $cache = Mockery::mock(Repository::class);
        $cache->shouldReceive('get')->andReturnNull();
        $cache->shouldReceive('forget')->andReturnTrue();
        $cache->shouldReceive('put')
            ->once()
            ->with(Mockery::any(), Mockery::type('string'), 13800)
            ->andReturnTrue();

        [$provider] = makeProvider([tokenResponse('ttl-token', 14400)], $cache);

        expect($provider->getToken())->toBe('ttl-token');
    });

    it('fails when Dropbox returns no access token', function () {
        [$provider] = makeProvider([new Response(200, [], json_encode(['token_type' => 'bearer'], JSON_THROW_ON_ERROR))]);

        expect(fn () => $provider->getToken())->toThrow(RuntimeException::class);
    });

    it('explains a rejected refresh token instead of failing on the API error parser', function () {
        [$provider] = makeProvider([
            new Response(400, [], '{"error":"invalid_grant","error_description":"refresh token is invalid or revoked"}'),
        ]);

        expect(fn () => $provider->getToken())->toThrow(
            RuntimeException::class,
            'Dropbox rejected the refresh token (invalid_grant: refresh token is invalid or revoked).',
        );
    });

    it('does not fetch a new token when the app lacks a permission', function () {
        [$provider, $history] = makeProvider([tokenResponse('valid-token')]);
        $provider->getToken();

        expect($provider->refresh(unauthorizedException('missing_scope')))->toBeFalse()
            ->and($provider->getToken())->toBe('valid-token')
            ->and($history)->toHaveCount(1);
    });

    it('reports a throttled token endpoint as an HTTP error, not as a rejected refresh token', function () {
        [$provider] = makeProvider([new Response(429, [], '{"error":"too_many_requests","error_description":"Too many requests"}')]);

        expect(fn () => $provider->getToken())->toThrow(ClientException::class);
    });

    it('points at the app key and secret when Dropbox rejects the client', function () {
        [$provider] = makeProvider([
            new Response(400, [], '{"error":"invalid_client","error_description":"Invalid client_id or client_secret"}'),
        ]);

        expect(fn () => $provider->getToken())->toThrow(RuntimeException::class, 'app key and app secret');
    });

    it('remembers a rejected refresh token briefly instead of asking Dropbox on every operation', function () {
        [$provider, $history] = makeProvider([
            new Response(400, [], '{"error":"invalid_grant","error_description":"refresh token is invalid or revoked"}'),
            tokenResponse('unexpected-token'),
        ]);

        expect(fn () => $provider->getToken())->toThrow(RuntimeException::class, 'invalid_grant')
            ->and(fn () => $provider->getToken())->toThrow(RuntimeException::class, 'invalid_grant')
            ->and($history)->toHaveCount(1);
    });

    it('asks Dropbox again once the credentials change', function () {
        $cache = new Repository(new ArrayStore);

        [$rejected] = makeProvider([new Response(400, [], '{"error":"invalid_client"}')], $cache);
        expect(fn () => $rejected->getToken())->toThrow(RuntimeException::class);

        $replaced = new RefreshTokenProvider(
            'test-app-key',
            'new-app-secret',
            'test-refresh-token',
            new GuzzleClient(['handler' => HandlerStack::create(new MockHandler([tokenResponse('fresh-token')]))]),
            $cache,
        );

        expect($replaced->getToken())->toBe('fresh-token');
    });

    it('does not remember an error that may pass, such as temporarily_unavailable', function () {
        [$provider] = makeProvider([
            new Response(400, [], '{"error":"temporarily_unavailable"}'),
            tokenResponse('recovered-token'),
        ]);

        expect(fn () => $provider->getToken())->toThrow(RuntimeException::class)
            ->and($provider->getToken())->toBe('recovered-token');
    });

    it('does not ask Dropbox to renew an expired token while a rejection is remembered', function () {
        [$provider, $history] = makeProvider([
            tokenResponse('stale-token'),
            new Response(400, [], '{"error":"invalid_grant"}'),
        ]);
        $provider->getToken();

        expect(fn () => $provider->refresh(unauthorizedException()))->toThrow(RuntimeException::class)
            ->and(fn () => $provider->refresh(unauthorizedException()))->toThrow(RuntimeException::class)
            ->and($history)->toHaveCount(2);
    });

    it('explains a remembered rejection in the current language', function () {
        [$provider] = makeProvider([new Response(400, [], '{"error":"invalid_grant"}')]);

        app()->setLocale('pl');
        expect(fn () => $provider->getToken())->toThrow(RuntimeException::class, 'Dropbox odrzucił token odświeżania');

        app()->setLocale('en');
        expect(fn () => $provider->getToken())->toThrow(RuntimeException::class, 'Dropbox rejected the refresh token');
    });

    it('lets a connection test clear a remembered rejection for the disk', function () {
        $cache = new Repository(new ArrayStore);

        [$disk] = makeProvider([new Response(400, [], '{"error":"invalid_client"}')], $cache);
        expect(fn () => $disk->getToken())->toThrow(RuntimeException::class);

        [$test] = makeProvider([tokenResponse('working-token')], $cache);
        $test->forgetCachedState();

        expect($test->getToken())->toBe('working-token')
            ->and($disk->getToken())->toBe('working-token');
    });

    it('renews the token on a 401 that carries only an error summary or no body', function (string $body) {
        [$provider] = makeProvider([tokenResponse('stale-token'), tokenResponse('renewed-token')]);
        $provider->getToken();

        $exception = new ClientException(
            'Unauthorized',
            new Request('POST', 'https://content.dropboxapi.com/2/files/upload'),
            new Response(401, [], $body),
        );

        expect($provider->refresh($exception))->toBeTrue()
            ->and($provider->getToken())->toBe('renewed-token');
    })->with([
        'error summary only' => ['{"error_summary":"expired_access_token/"}'],
        'empty body' => [''],
    ]);
});
