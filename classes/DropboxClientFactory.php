<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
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
     * A private cache makes every test ask Dropbox, instead of answering with a token or a
     * rejection that the disk cached before the credentials were fixed.
     *
     * @param  array<string, mixed>  $config
     */
    public function forConnectionTest(array $config): Client
    {
        return $this->make($config, app(HttpClientFactory::class)->forConnectionTest(), new Repository(new ArrayStore));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function make(array $config, GuzzleClient $httpClient, ?Repository $cache = null): Client
    {
        return new Client((new TokenProviderFactory)->make($config, $httpClient, $cache), $httpClient);
    }
}
