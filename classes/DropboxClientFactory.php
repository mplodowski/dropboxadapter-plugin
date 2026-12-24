<?php

namespace Renatio\DropboxAdapter\Classes;

use Spatie\Dropbox\Client;

class DropboxClientFactory
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function forDisk(#[\SensitiveParameter] array $config): Client
    {
        $httpClient = app(HttpClientFactory::class)->forDisk();

        return new Client((new TokenProviderFactory)->make($config, $httpClient), $httpClient);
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

        return new Client($tokenProvider, $httpClient);
    }
}
