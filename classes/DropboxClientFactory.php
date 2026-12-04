<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Client as GuzzleClient;
use Spatie\Dropbox\Client;

class DropboxClientFactory
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function forDisk(array $config): Client
    {
        return $this->make($config, app(HttpClientFactory::class)->forDisk());
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function forConnectionTest(array $config): Client
    {
        $httpClient = app(HttpClientFactory::class)->forConnectionTest();
        $tokenProvider = (new TokenProviderFactory)->make($config, $httpClient);

        if ($tokenProvider instanceof RefreshTokenProvider) {
            $tokenProvider->forgetCachedState();
        }

        return new Client($tokenProvider, $httpClient);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function make(array $config, GuzzleClient $httpClient): Client
    {
        return new Client((new TokenProviderFactory)->make($config, $httpClient), $httpClient);
    }
}
