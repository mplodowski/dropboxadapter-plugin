<?php

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\RedirectResponse;
use Renatio\DropboxAdapter\Classes\ConnectionTester;
use Renatio\DropboxAdapter\Classes\HttpClientFactory;
use Renatio\DropboxAdapter\Models\Settings;

beforeEach(function () {
    (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

    app()->instance(ConnectionTester::class, new class extends ConnectionTester
    {
        public function test(array $config): array
        {
            return ['success' => true, 'message' => 'Connected as Jane Doe.'];
        }
    });
});

/**
 * @param  array<int, Response|Throwable>  $responses
 * @return ArrayObject<int, array<string, mixed>>
 */
function mockDropboxEndpoints(array $responses): ArrayObject
{
    $history = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    app()->instance(HttpClientFactory::class, new class($stack) extends HttpClientFactory
    {
        public function __construct(private HandlerStack $stack)
        {
        }

        public function forConnectionTest(?callable $handler = null): GuzzleClient
        {
            return new GuzzleClient(['handler' => $this->stack]);
        }
    });

    /** @var ArrayObject<int, array<string, mixed>> $history */
    return $history;
}

/**
 * @return array<string, string>
 */
function appCredentials(string $secret = 'secret'): array
{
    return ['auth_mode' => 'refresh_token', 'app_key' => 'key', 'app_secret' => $secret, 'refresh_token' => '', 'root' => '/backups'];
}

/**
 * @return array<string, string>
 */
function savedCredentials(): array
{
    Settings::clearInternalCache();

    return Settings::credentials();
}

describe('Connect to Dropbox', function () {
    it('exchanges the access code and saves the refresh token with the rest of the form', function () {
        $history = mockDropboxEndpoints([new Response(200, [], '{"access_token":"a","refresh_token":"new-refresh"}')]);

        $response = callSettingsHandler('onConnectDropbox', appCredentials(), ['dropbox_code' => " the-code\n"]);

        parse_str((string) $history[0]['request']->getBody(), $body);

        expect($response)->toBeInstanceOf(RedirectResponse::class)
            ->and((string) $history[0]['request']->getUri())->toBe('https://api.dropbox.com/oauth2/token')
            ->and($history[0]['request']->getHeaderLine('Authorization'))->toBe('Basic ' . base64_encode('key:secret'))
            ->and($body)->toBe(['grant_type' => 'authorization_code', 'code' => 'the-code'])
            ->and(savedCredentials())->toBe(['app_key' => 'key', 'app_secret' => 'secret', 'refresh_token' => 'new-refresh'])
            ->and(Settings::rootFolder())->toBe('/backups');
    });

    it('explains a rejected code and saves nothing', function () {
        mockDropboxEndpoints([new Response(400, [], '{"error":"invalid_grant","error_description":"code <b>has expired</b>"}')]);

        $response = callSettingsHandler('onConnectDropbox', appCredentials(), ['dropbox_code' => 'old-code']);

        expect($response['#dropboxConnectResult'])->toContain('access code')
            ->toContain('&lt;b&gt;')
            ->and(savedCredentials())->toBeEmpty();
    });

    it('asks for what is missing without calling Dropbox', function (string $secret, string $code, string $message) {
        $history = mockDropboxEndpoints([]);

        $response = callSettingsHandler('onConnectDropbox', appCredentials($secret), ['dropbox_code' => $code]);

        expect($response['#dropboxConnectResult'])->toContain($message)
            ->and($history)->toBeEmpty();
    })->with([
        'no secret' => ['', 'the-code', 'App secret'],
        'no code' => ['secret', '  ', 'access code'],
    ]);
});

describe('Disconnect', function () {
    beforeEach(function () {
        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'token', 'root' => '/backups']);
    });

    it('revokes the access and removes the credentials, but keeps the folder', function () {
        $history = mockDropboxEndpoints([new Response(200, [], 'null')]);

        callSettingsHandler('onDisconnectDropbox', []);

        expect((string) $history[0]['request']->getUri())->toEndWith('/auth/token/revoke')
            ->and($history[0]['request']->getHeaderLine('Authorization'))->toBe('Bearer token')
            ->and(savedCredentials())->toBeEmpty()
            ->and(Settings::rootFolder())->toBe('/backups');
    });

    it('keeps the credentials when Dropbox could not revoke the access', function () {
        mockDropboxEndpoints([new Response(503)]);

        $response = callSettingsHandler('onDisconnectDropbox', []);

        expect($response['#dropboxConnectionResult'])->toContain('503')
            ->and(savedCredentials())->toBe(['authorization_token' => 'token']);
    });
});
