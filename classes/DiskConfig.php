<?php

namespace Renatio\DropboxAdapter\Classes;

use Illuminate\Database\QueryException;
use Renatio\DropboxAdapter\Models\Settings;

class DiskConfig
{
    /**
     * Marks the disk registered from the settings. Only a marker goes into the configuration,
     * because config:cache would freeze anything read from the settings.
     */
    protected const ROOT_FROM_SETTINGS = 'root_from_settings';

    /**
     * @return array<string, mixed>
     */
    public function fromSettings(): array
    {
        return ['driver' => 'dropbox', self::ROOT_FROM_SETTINGS => true];
    }

    /**
     * Values in config/filesystems.php always win, so existing installations keep
     * behaving exactly as before.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function resolve(#[\SensitiveParameter] array $config): array
    {
        return $this->hasCredentials($config)
            ? $config
            : array_merge($config, $this->settings($config[self::ROOT_FROM_SETTINGS] ?? false));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function hasCredentials(#[\SensitiveParameter] array $config): bool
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
    protected function settings(bool $withRoot): array
    {
        try {
            return Settings::credentials() + ($withRoot ? ['root' => Settings::rootFolder()] : []);
        } catch (QueryException) {
            return [];
        }
    }
}
