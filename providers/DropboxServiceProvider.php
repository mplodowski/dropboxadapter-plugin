<?php

namespace Renatio\DropboxAdapter\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Renatio\DropboxAdapter\Classes\DropboxClientFactory;
use Renatio\DropboxAdapter\Classes\TemporaryUrlAdapter;
use Renatio\DropboxAdapter\Models\Settings;

class DropboxServiceProvider extends ServiceProvider
{
    protected const ROOT_FROM_SETTINGS = 'root_from_settings';

    public function register(): void
    {
        $this->callAfterResolving('filesystem', function (FilesystemManager $manager) {
            $manager->extend('dropbox', $this->createDisk(...));
        });
    }

    /**
     * Only a marker goes into the configuration, because config:cache would freeze anything
     * read from the settings. A broken database or cache must not stop the application.
     */
    public function boot(): void
    {
        if (config()->has('filesystems.disks.dropbox')) {
            return;
        }

        if (rescue(fn () => Settings::hasCredentials(), false, report: false)) {
            config()->set('filesystems.disks.dropbox', ['driver' => 'dropbox', self::ROOT_FROM_SETTINGS => true]);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createDisk(Application $app, #[\SensitiveParameter] array $config): FilesystemAdapter
    {
        $config = $this->withSettingsFallback($config);

        if ($config[self::ROOT_FROM_SETTINGS] ?? false) {
            $config['root'] = Settings::rootFolder();
        }

        $adapter = new TemporaryUrlAdapter(
            app(DropboxClientFactory::class)->forDisk($config),
            rtrim($config['root'] ?? '', '/'),
        );

        return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
    }

    /**
     * Values in config/filesystems.php always win, so existing installations keep
     * behaving exactly as before.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function withSettingsFallback(#[\SensitiveParameter] array $config): array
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
