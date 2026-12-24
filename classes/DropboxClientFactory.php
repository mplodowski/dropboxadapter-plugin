<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Client as GuzzleClient;
use Spatie\Dropbox\Client;
use Spatie\Dropbox\TokenProvider;

class DropboxClientFactory
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function forDisk(#[\SensitiveParameter] array $config): Client
    {
        $httpClient = app(HttpClientFactory::class)->forDisk();

        return $this->client((new TokenProviderFactory)->make($config, $httpClient), $httpClient, $config);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function forConnectionTest(#[\SensitiveParameter] array $config): Client
    {
        $httpClient = app(HttpClientFactory::class)->forConnectionTest();
        $tokenProvider = (new TokenProviderFactory)->make($config, $httpClient);

        if ($tokenProvider instanceof RefreshTokenProvider) {
            $tokenProvider->forgetCachedState();
        }

        return $this->client($tokenProvider, $httpClient, $config);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function client(
        #[\SensitiveParameter]
        TokenProvider|string $tokenProvider,
        GuzzleClient $httpClient,
        #[\SensitiveParameter]
        array $config,
    ): Client {
        $client = new Client($tokenProvider, $httpClient, teamMemberId: $config['team_member_id'] ?? null);

        if (! empty($config['namespace_id'])) {
            $client->setNamespaceId((string) $config['namespace_id']);
        }

        return $client;
    }
}
