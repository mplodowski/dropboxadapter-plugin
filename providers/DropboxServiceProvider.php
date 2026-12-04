<?php

namespace Renatio\DropboxAdapter\Providers;

use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Renatio\DropboxAdapter\Classes\HttpClientFactory;
use Renatio\DropboxAdapter\Classes\TemporaryUrlAdapter;
use Renatio\DropboxAdapter\Classes\TokenProviderFactory;
use Renatio\DropboxAdapter\Models\Settings;
use Spatie\Dropbox\Client;

class DropboxServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        /** Laravel 13 rebinds the callback to the FilesystemManager, so $this is not the provider here. */
        $provider = $this;

        Storage::extend('dropbox', function ($app, $config) use ($provider) {
            $config = $provider->withSettingsFallback($config);

            $httpClient = app(HttpClientFactory::class)->forDisk();

            $client = new Client(
                (new TokenProviderFactory)->make($config, $httpClient),
                $httpClient,
            );

            $adapter = new TemporaryUrlAdapter($client, rtrim($config['root'] ?? '', '/'));

            return new FilesystemAdapter(
                new Filesystem($adapter, $config),
                $adapter,
                $config,
            );
        });
    }

    /**
     * Fills credentials the disk configuration omits with those saved in the backend.
     * Values in config/filesystems.php always win, so existing installations keep
     * behaving exactly as before.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function withSettingsFallback(array $config): array
    {
        if ($this->hasCredentials($config)) {
            return $config;
        }

        return array_merge($config, $this->settingsCredentials());
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function hasCredentials(array $config): bool
    {
        foreach (['authorization_token', 'app_key', 'app_secret', 'refresh_token'] as $key) {
            if (isset($config[$key]) && is_string($config[$key]) && trim($config[$key]) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Settings live in the database, which is unavailable during install and in
     * console contexts that run before migrations. Any other failure, such as
     * credentials that cannot be decrypted, must reach the disk's caller.
     *
     * @return array<string, string>
     */
    protected function settingsCredentials(): array
    {
        try {
            return Settings::credentials();
        } catch (QueryException) {
            return [];
        }
    }
}
