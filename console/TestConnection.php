<?php

namespace Renatio\DropboxAdapter\Console;

use Illuminate\Console\Command;
use Renatio\DropboxAdapter\Classes\ConnectionTester;
use Renatio\DropboxAdapter\Classes\DiskConfig;
use RuntimeException;

class TestConnection extends Command
{
    protected $signature = 'dropbox:test
        {disk=dropbox : Name of a disk that uses the dropbox driver}';

    protected $description = 'Check the connection of a Dropbox disk without writing any files.';

    public function handle(ConnectionTester $tester, DiskConfig $diskConfig): int
    {
        $disk = $this->argument('disk');
        $config = config("filesystems.disks.{$disk}");

        if (! is_array($config) || ($config['driver'] ?? null) !== 'dropbox') {
            return $this->failWith(trans('renatio.dropboxadapter::lang.command.unknown_disk', ['disk' => $disk]));
        }

        $source = $diskConfig->hasCredentials($config) ? 'source_config' : 'source_settings';

        $this->line(trans("renatio.dropboxadapter::lang.command.{$source}", ['disk' => $disk]));

        try {
            $result = $tester->test($diskConfig->resolve($config));
        } catch (RuntimeException $e) {
            return $this->failWith($e->getMessage());
        }

        if (! $result['success']) {
            return $this->failWith($result['message']);
        }

        $this->info($result['message']);

        foreach ($result['warnings'] ?? [] as $warning) {
            $this->warn($warning);
        }

        return self::SUCCESS;
    }

    protected function failWith(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
