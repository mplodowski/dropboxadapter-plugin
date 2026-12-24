<?php

namespace Renatio\DropboxAdapter\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Renatio\DropboxAdapter\Classes\DiskConfig;
use Renatio\DropboxAdapter\Classes\DropboxClientFactory;
use Renatio\DropboxAdapter\Classes\TemporaryUrlAdapter;
use Renatio\DropboxAdapter\Models\Settings;

class DropboxServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving('filesystem', function (FilesystemManager $manager) {
            $manager->extend('dropbox', $this->createDisk(...));
        });
    }

    /**
     * A broken database or cache must not stop the application.
     */
    public function boot(): void
    {
        if (config()->has('filesystems.disks.dropbox')) {
            return;
        }

        if (rescue(fn () => Settings::hasCredentials(), false, report: false)) {
            config()->set('filesystems.disks.dropbox', (new DiskConfig)->fromSettings());
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createDisk(Application $app, #[\SensitiveParameter] array $config): FilesystemAdapter
    {
        $config = (new DiskConfig)->resolve($config);

        $adapter = new TemporaryUrlAdapter(
            app(DropboxClientFactory::class)->forDisk($config),
            rtrim($config['root'] ?? '', '/'),
        );

        return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
    }
}
