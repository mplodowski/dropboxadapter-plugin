<?php

use Illuminate\Support\Facades\Artisan;
use Renatio\DropboxAdapter\Classes\ConnectionTester;
use Renatio\DropboxAdapter\Models\Settings;

beforeEach(function () {
    $this->tester = new class extends ConnectionTester
    {
        public mixed $tested = null;

        /** @var array{success: bool, message: string, warnings?: list<string>} */
        public array $result = ['success' => true, 'message' => 'Connected as Jane Doe.', 'warnings' => ['Almost full.']];

        public function test(array $config): array
        {
            $this->tested = $config;

            return $this->result;
        }
    };

    app()->instance(ConnectionTester::class, $this->tester);
});

/**
 * @param  array<string, string>  $arguments
 * @return array{int, string}
 */
function runDropboxTest(array $arguments = []): array
{
    return [Artisan::call('dropbox:test', $arguments), Artisan::output()];
}

describe('dropbox:test', function () {
    it('succeeds with the account and the warnings when the connection works', function () {
        $this->configureDropboxDisk('dropbox', ['authorization_token' => 'config-token']);

        [$exitCode, $output] = runDropboxTest();

        expect($exitCode)->toBe(0)
            ->and($output)->toContain('config/filesystems.php')
            ->toContain('Connected as Jane Doe.')
            ->toContain('Almost full.')
            ->and($this->tester->tested['authorization_token'])->toBe('config-token');
    });

    it('tests a disk without credentials with those from the backend settings', function () {
        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'settings-token']);
        config()->set('filesystems.disks.archive', ['driver' => 'dropbox']);

        [$exitCode, $output] = runDropboxTest(['disk' => 'archive']);

        expect($exitCode)->toBe(0)
            ->and($output)->toContain('backend settings')
            ->and($this->tester->tested['authorization_token'])->toBe('settings-token');
    });

    it('fails with the reason when Dropbox rejects the connection', function () {
        $this->configureDropboxDisk('dropbox');
        $this->tester->result = ['success' => false, 'message' => 'Dropbox rejected the credentials.'];

        [$exitCode, $output] = runDropboxTest();

        expect($exitCode)->toBe(1)
            ->and($output)->toContain('Dropbox rejected the credentials.');
    });

    it('fails without calling Dropbox for a disk that is missing or uses another driver', function (string $disk) {
        config()->set('filesystems.disks.other_driver', ['driver' => 'local']);

        [$exitCode, $output] = runDropboxTest(['disk' => $disk]);

        expect($exitCode)->toBe(1)
            ->and($output)->toContain($disk)
            ->and($this->tester->tested)->toBeNull();
    })->with(['missing_disk', 'other_driver']);

    it('fails with the reason when the saved credentials cannot be decrypted', function () {
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));
        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'token']);
        config()->set('filesystems.disks.rotated', ['driver' => 'dropbox']);

        useAnotherAppKey();

        [$exitCode, $output] = runDropboxTest(['disk' => 'rotated']);

        expect($exitCode)->toBe(1)
            ->and($output)->toContain('cannot be decrypted');
    });
});
