<?php

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Renatio\DropboxAdapter\Classes\ConnectionTester;

/**
 * Swaps in a mocked Dropbox client so the tester can be exercised without network access.
 *
 * @param  array<int, Response|Throwable>  $responses
 */
function testerWithResponses(array $responses): ConnectionTester
{
    $httpClient = new GuzzleClient(['handler' => HandlerStack::create(new MockHandler($responses))]);

    return new class($httpClient) extends ConnectionTester
    {
        public function __construct(protected GuzzleClient $httpClient)
        {
        }

        protected function client(array $config): Spatie\Dropbox\Client
        {
            return new Spatie\Dropbox\Client(
                (new Renatio\DropboxAdapter\Classes\TokenProviderFactory)->make($config),
                $this->httpClient,
            );
        }
    };
}

function accountResponse(string $displayName = 'Jane Doe'): Response
{
    return new Response(200, [], json_encode([
        'account_id' => 'dbid:AAA',
        'name' => ['display_name' => $displayName],
        'email' => 'jane@example.com',
    ], JSON_THROW_ON_ERROR));
}

/**
 * @return list<Response>
 */
function connectedResponses(string $displayName = 'Jane Doe', ?Response $spaceUsage = null): array
{
    return [
        accountResponse($displayName),
        new Response(200, [], '{"cursor":"c"}'),
        new Response(200, [], '{"session_id":"probe"}'),
        missingFileResponse(),
        $spaceUsage ?? spaceUsageResponse(1024, 1024 ** 4),
    ];
}

function missingFileResponse(): Response
{
    return new Response(409, [], '{"error_summary":"path/not_found/..","error":{".tag":"path","path":{".tag":"not_found"}}}');
}

function spaceUsageResponse(int $used, int $allocated): Response
{
    return new Response(200, [], json_encode([
        'used' => $used,
        'allocation' => ['.tag' => 'individual', 'allocated' => $allocated],
    ], JSON_THROW_ON_ERROR));
}

describe('ConnectionTester', function () {
    it('reports success and the account name', function () {
        $result = testerWithResponses(connectedResponses('Jane Doe'))
            ->test(['authorization_token' => 'valid-token']);

        expect($result['success'])->toBeTrue()
            ->and($result['message'])->toContain('Jane Doe');
    });

    it('does not end with a double full stop when the account name ends with one', function () {
        $result = testerWithResponses(connectedResponses('Acme Inc.', new Response(500)))
            ->test(['authorization_token' => 'valid-token']);

        expect($result['message'])->toEndWith('Acme Inc.')
            ->not->toContain('..');
    });

    it('falls back to the email when no display name is present', function () {
        $response = new Response(200, [], json_encode(['email' => 'jane@example.com'], JSON_THROW_ON_ERROR));

        $result = testerWithResponses([$response, ...array_slice(connectedResponses(), 1)])->test(['authorization_token' => 'valid-token']);

        expect($result['success'])->toBeTrue()
            ->and($result['message'])->toContain('jane@example.com');
    });

    it('reports failure when Dropbox rejects the credentials', function () {
        $result = testerWithResponses([new Response(401, [], '{"error_summary":"invalid_access_token/"}')])
            ->test(['authorization_token' => 'bad-token']);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->not->toBeEmpty();
    });

    it('reports failure when credentials are missing entirely', function () {
        $result = testerWithResponses([])->test([]);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->toContain('refresh_token');
    });

    it('reports failure when refresh credentials are incomplete', function () {
        $result = testerWithResponses([])->test(['app_key' => 'key']);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->toContain('app_secret');
    });

    it('never throws, so the settings page can always render a result', function () {
        $result = testerWithResponses([new Response(500, [], 'server exploded')])
            ->test(['authorization_token' => 'valid-token']);

        expect($result)->toHaveKeys(['success', 'message'])
            ->and($result['success'])->toBeFalse();
    });

    it('reports a network failure without the raw HTTP client message', function () {
        $request = new GuzzleHttp\Psr7\Request('POST', 'https://api.dropboxapi.com/2/users/get_current_account');

        $result = testerWithResponses([new GuzzleHttp\Exception\ConnectException('cURL error 6: Could not resolve host api.dropboxapi.com', $request)])
            ->test(['authorization_token' => 'valid-token']);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->not->toContain('cURL')
            ->not->toContain('dropboxapi.com');
    });

    it('names the Dropbox error from the response body of a 401', function () {
        $result = testerWithResponses([new Response(401, [], '{"error_summary":"missing_scope/.","error":{".tag":"missing_scope"}}')])
            ->test(['authorization_token' => 'valid-token']);

        expect($result['message'])->toContain('missing_scope');
    });

    it('advises retrying only for rate limits and server errors', function () {
        $forbidden = testerWithResponses([new Response(403, [], '')])->test(['authorization_token' => 'token']);
        $unavailable = testerWithResponses(array_fill(0, 5, new Response(429, [], '{"error_summary":"too_many_requests/.."}')))->test(['authorization_token' => 'token']);

        expect($forbidden['message'])->not->toContain('Try again later')
            ->and($unavailable['message'])->toContain('Try again later');
    });

    it('asks Dropbox again on the next test instead of repeating a cached rejection', function () {
        $handler = new MockHandler([
            new Response(400, [], '{"error":"invalid_grant","error_description":"refresh token is invalid or revoked"}'),
            new Response(200, [], json_encode(['access_token' => 'fresh-token', 'expires_in' => 14400], JSON_THROW_ON_ERROR)),
            ...connectedResponses(),
        ]);

        app()->instance(Renatio\DropboxAdapter\Classes\HttpClientFactory::class, new class($handler) extends Renatio\DropboxAdapter\Classes\HttpClientFactory
        {
            public function __construct(private MockHandler $handler)
            {
            }

            public function forConnectionTest(?callable $handler = null): GuzzleClient
            {
                return new GuzzleClient(['handler' => HandlerStack::create($this->handler)]);
            }
        });

        $credentials = ['app_key' => 'key', 'app_secret' => 'secret', 'refresh_token' => 'refresh'];

        expect((new ConnectionTester)->test($credentials)['success'])->toBeFalse()
            ->and((new ConnectionTester)->test($credentials)['success'])->toBeTrue();
    });

    it('names the missing write permission and where to enable it', function () {
        $result = testerWithResponses([
            accountResponse(),
            new Response(200, [], '{"cursor":"c"}'),
            new Response(401, [], '{"error_summary":"missing_scope/..","error":{".tag":"missing_scope","required_scope":"files.content.write"}}'),
        ])->test(['authorization_token' => 'valid-token']);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->toContain('files.content.write')
            ->toContain('App Console');
    });

    it('names the missing read permission, without which a backup uploads but cannot be downloaded', function () {
        $result = testerWithResponses([
            ...array_slice(connectedResponses(), 0, 3),
            new Response(401, [], '{"error_summary":"missing_scope/..","error":{".tag":"missing_scope","required_scope":"files.content.read"}}'),
        ])->test(['authorization_token' => 'valid-token']);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->toContain('files.content.read');
    });

    it('fails when Dropbox cannot use the configured folder', function (Response $response, string $reason) {
        $result = testerWithResponses([accountResponse(), $response])
            ->test(['authorization_token' => 'valid-token', 'root' => '/file.zip/']);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->toContain('/file.zip')
            ->toContain($reason);
    })->with([
        'a file' => [new Response(409, [], '{"error_summary":"path/not_folder/..","error":{".tag":"path","path":{".tag":"not_folder"}}}'), 'path/not_folder'],
        'a malformed path' => [new Response(400, [], 'Error in call to API function: did not match pattern'), 'HTTP 400'],
    ]);

    it('accepts a folder that does not exist yet, because the first upload creates it', function () {
        $responses = connectedResponses();
        $responses[1] = missingFileResponse();

        $result = testerWithResponses($responses)->test(['authorization_token' => 'valid-token', 'root' => '/backups']);

        expect($result['success'])->toBeTrue();
    });

    it('does not repeat a token broken by a line break in the message', function () {
        $result = testerWithResponses([])->test(['authorization_token' => "secret-\ntoken"]);

        expect($result['success'])->toBeFalse()
            ->and($result['message'])->toContain('authorization_token')
            ->not->toContain('secret-');
    });

    it('warns that an sl. access token is short-lived', function () {
        $result = testerWithResponses(connectedResponses())->test(['authorization_token' => 'sl.short-lived']);

        expect($result['success'])->toBeTrue()
            ->and($result['warnings'] ?? [])->toHaveCount(1)
            ->and($result['warnings'][0] ?? '')->toContain('4 hours');
    });

    it('reports the space used on the account', function () {
        $result = testerWithResponses(connectedResponses('Jane Doe', spaceUsageResponse((int) (12.3 * 1024 ** 3), 2 * 1024 ** 4)))
            ->test(['authorization_token' => 'valid-token']);

        expect($result['message'])->toBe('Connected as Jane Doe. 12.3 GB of 2 TB used.')
            ->and($result['warnings'] ?? [])->toBeEmpty();
    });

    it('warns when the account is more than 90 percent full', function () {
        $result = testerWithResponses(connectedResponses('Jane Doe', spaceUsageResponse(95 * 1024 ** 3, 100 * 1024 ** 3)))
            ->test(['authorization_token' => 'valid-token']);

        expect($result['success'])->toBeTrue()
            ->and($result['warnings'] ?? [])->toHaveCount(1)
            ->and($result['warnings'][0] ?? '')->toContain('95%');
    });

    it('measures a team member against the team space when the member quota only alerts', function () {
        $usage = new Response(200, [], json_encode([
            'used' => 95 * 1024 ** 3,
            'allocation' => [
                '.tag' => 'team',
                'used' => 1024 ** 4,
                'allocated' => 10 * 1024 ** 4,
                'user_within_team_space_allocated' => 100 * 1024 ** 3,
                'user_within_team_space_limit_type' => ['.tag' => 'alert_only'],
            ],
        ], JSON_THROW_ON_ERROR));

        $result = testerWithResponses(connectedResponses('Jane Doe', $usage))->test(['authorization_token' => 'valid-token']);

        expect($result['warnings'] ?? [])->toBeEmpty();
    });

    it('measures a team member against the fuller of their own quota and the team space', function (int $memberUsed, int $teamUsed, string $expected) {
        $usage = new Response(200, [], json_encode([
            'used' => $memberUsed,
            'allocation' => [
                '.tag' => 'team',
                'used' => $teamUsed,
                'allocated' => 1000 * 1024 ** 3,
                'user_within_team_space_allocated' => 100 * 1024 ** 3,
                'user_within_team_space_limit_type' => ['.tag' => 'stop_sync'],
            ],
        ], JSON_THROW_ON_ERROR));

        $result = testerWithResponses(connectedResponses(spaceUsage: $usage))->test(['authorization_token' => 'valid-token']);

        expect($result['message'])->toContain($expected)
            ->and($result['warnings'][0] ?? '')->toContain('95%');
    })->with([
        'full team space' => [10 * 1024 ** 3, 950 * 1024 ** 3, '950 GB of 1000 GB'],
        'full member quota' => [95 * 1024 ** 3, 200 * 1024 ** 3, '95 GB of 100 GB'],
    ]);

    it('still succeeds without the usage when Dropbox does not return it', function () {
        $result = testerWithResponses(connectedResponses('Jane Doe', new Response(500, [], 'server exploded')))
            ->test(['authorization_token' => 'valid-token']);

        expect($result['success'])->toBeTrue()
            ->and($result['message'])->toBe('Connected as Jane Doe.');
    });
});
