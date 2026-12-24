<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Renatio\DropboxAdapter\Classes\HttpClientFactory;
use Renatio\DropboxAdapter\Classes\TemporaryUrlAdapter;
use Renatio\DropboxAdapter\Models\Settings;
use Renatio\DropboxAdapter\Providers\DropboxServiceProvider;
use Spatie\Dropbox\RefreshableTokenProvider;

/**
 * @return ArrayObject<int, Throwable>
 */
function reportedExceptions(): ArrayObject
{
    /** @var ArrayObject<int, Throwable> $reported */
    $reported = new ArrayObject;

    Event::listen('exception.beforeReport', function (Throwable $exception) use ($reported) {
        $reported[] = $exception;

        return false;
    });

    return $reported;
}

describe('DropboxServiceProvider', function () {
    describe('Driver Registration', function () {
        it('passes the authorization token to the dropbox client', function () {
            $this->configureDropboxDisk('configured_dropbox', [
                'authorization_token' => 'test-specific-token-123',
            ]);

            $token = dropboxTokenProvider(Storage::disk('configured_dropbox'))->getToken();

            expect($token)->toBe('test-specific-token-123');
        });

        it('gives the dropbox client a retrying http handler', function () {
            $this->configureDropboxDisk('retrying_dropbox');

            expect(dropboxHandlerStack(Storage::disk('retrying_dropbox')))
                ->toContain('dropbox_retry');
        });

        it('writes into the folder set by the root option', function () {
            $this->configureDropboxDisk('prefixed_dropbox', ['root' => '/backups/']);
            $disk = Storage::disk('prefixed_dropbox');

            $history = mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(200, [], json_encode(['name' => 'file.zip'], JSON_THROW_ON_ERROR))]);

            $disk->put('file.zip', 'content');

            $argument = json_decode($history[0]['request']->getHeaderLine('Dropbox-API-Arg'), true);

            expect($argument['path'])->toBe('/backups/file.zip');
        });

        it('asks for the same rooted path from url() as from temporaryUrl()', function () {
            $this->configureDropboxDisk('rooted_url_disk', ['root' => '/backups']);
            $disk = Storage::disk('rooted_url_disk');

            $history = mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(200, [], json_encode(['link' => 'https://example.test/x'], JSON_THROW_ON_ERROR))]);

            $disk->url('backup.zip');

            $body = json_decode((string) $history[0]['request']->getBody(), true);

            expect($body['path'])->toBe('/backups/backup.zip');
        });
    });

    describe('Dropbox Business', function () {
        it('works in the configured team folder on behalf of the configured member', function () {
            $this->configureDropboxDisk('team_disk', ['namespace_id' => 1234567890, 'team_member_id' => 'dbmid:member']);
            $disk = Storage::disk('team_disk');

            $history = mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(200, [], '{"name":"file.zip"}')]);

            $disk->put('file.zip', 'content');

            expect(json_decode($history[0]['request']->getHeaderLine('Dropbox-API-Path-Root'), true))
                ->toBe(['.tag' => 'namespace_id', 'namespace_id' => '1234567890'])
                ->and($history[0]['request']->getHeaderLine('Dropbox-API-Select-User'))->toBe('dbmid:member');
        });
    });

    describe('Unsupported Operations', function () {
        it('reports files as private, since Dropbox has no visibility', function () {
            $this->configureDropboxDisk('visibility_disk');

            expect(Storage::disk('visibility_disk')->getVisibility('backup.zip'))->toBe('private');
        });

        it('returns false for a missing directory that cannot be deleted', function () {
            $this->configureDropboxDisk('missing_directory_disk');
            $disk = Storage::disk('missing_directory_disk');

            mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(409, [], '{"error_summary":"path_lookup/not_found/"}')]);

            expect($disk->deleteDirectory('missing'))->toBeFalse();
        });
    });

    describe('Configuration Validation', function () {
        it('rejects a disk without any credentials', function () {
            config()->set('filesystems.disks.invalid_dropbox', ['driver' => 'dropbox']);

            expect(fn () => Storage::disk('invalid_dropbox'))
                ->toThrow(InvalidArgumentException::class);
        });

        it('sends a token from the disk configuration without surrounding whitespace', function () {
            $this->configureDropboxDisk('padded_token', ['authorization_token' => " padded-token\n"]);

            expect(dropboxTokenProvider(Storage::disk('padded_token'))->getToken())->toBe('padded-token');
        });

        it('rejects an empty authorization token', function () {
            config()->set('filesystems.disks.empty_token', [
                'driver' => 'dropbox',
                'authorization_token' => '',
            ]);

            expect(fn () => Storage::disk('empty_token'))
                ->toThrow(InvalidArgumentException::class);
        });

        it('rejects refresh credentials that are incomplete', function (array $config) {
            config()->set('filesystems.disks.partial_oauth', array_merge(['driver' => 'dropbox'], $config));

            expect(fn () => Storage::disk('partial_oauth'))
                ->toThrow(InvalidArgumentException::class);
        })->with([
            'missing secret' => [['app_key' => 'key', 'refresh_token' => 'refresh']],
            'missing key' => [['app_secret' => 'secret', 'refresh_token' => 'refresh']],
            'missing refresh token' => [['app_key' => 'key', 'app_secret' => 'secret']],
        ]);

        it('falls back to the authorization token when refresh credentials are incomplete', function () {
            config()->set('filesystems.disks.migrating_dropbox', [
                'driver' => 'dropbox',
                'authorization_token' => 'static-token',
                'app_key' => 'test-app-key',
            ]);

            expect(dropboxTokenProvider(Storage::disk('migrating_dropbox'))->getToken())->toBe('static-token');
        });

        it('names the missing credentials in the error message', function () {
            config()->set('filesystems.disks.partial_disk', [
                'driver' => 'dropbox',
                'app_key' => 'key',
            ]);

            expect(fn () => Storage::disk('partial_disk'))
                ->toThrow(InvalidArgumentException::class, 'app_secret');
        });
    });

    describe('OAuth2 Refresh Tokens', function () {
        it('uses a refreshable token provider when refresh credentials are given', function () {
            config()->set('filesystems.disks.oauth_provider', [
                'driver' => 'dropbox',
                'app_key' => 'test-app-key',
                'app_secret' => 'test-app-secret',
                'refresh_token' => 'test-refresh-token',
            ]);

            $provider = dropboxTokenProvider(Storage::disk('oauth_provider'));

            expect($provider)->toBeInstanceOf(RefreshableTokenProvider::class);
        });

        it('prefers refresh credentials over a static authorization token', function () {
            config()->set('filesystems.disks.both_modes', [
                'driver' => 'dropbox',
                'authorization_token' => 'static-token',
                'app_key' => 'test-app-key',
                'app_secret' => 'test-app-secret',
                'refresh_token' => 'test-refresh-token',
            ]);

            $provider = dropboxTokenProvider(Storage::disk('both_modes'));

            expect($provider)->toBeInstanceOf(RefreshableTokenProvider::class);
        });
    });

    describe('Temporary URLs', function () {
        it('advertises temporary url support', function () {
            $this->configureDropboxDisk('temp_url_disk');

            expect(Storage::disk('temp_url_disk')->providesTemporaryUrls())->toBeTrue();
        });

        it('returns null without reporting when Dropbox refuses the link', function () {
            $this->configureDropboxDisk('temp_error_disk');
            $disk = Storage::disk('temp_error_disk');

            mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(409, [], '{"error_summary":"path/not_found/"}')]);
            $reported = reportedExceptions();

            /** @var TemporaryUrlAdapter $adapter */
            $adapter = $disk->getAdapter();

            expect($adapter->getTemporaryUrl('missing.zip'))->toBeNull()
                ->and($reported)->toBeEmpty();
        });

        it('reports other failures to get a link, so a file list still renders', function () {
            $this->configureDropboxDisk('temp_outage_disk');
            $disk = Storage::disk('temp_outage_disk');

            mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(401, [], '{"error_summary":"invalid_access_token/"}')]);
            $reported = reportedExceptions();

            /** @var TemporaryUrlAdapter $adapter */
            $adapter = $disk->getAdapter();

            expect($adapter->getTemporaryUrl('backup.zip'))->toBeNull()
                ->and($reported)->toHaveCount(1)
                ->and($reported[0])->toBeInstanceOf(GuzzleHttp\Exception\ClientException::class);
        });

        it('reports a malformed token, which Dropbox answers with a 400', function () {
            $this->configureDropboxDisk('temp_bad_token_disk');
            $disk = Storage::disk('temp_bad_token_disk');

            mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(400, [], 'Error in call to API function "files/get_temporary_link": Invalid authorization value in HTTP header')]);
            $reported = reportedExceptions();

            /** @var TemporaryUrlAdapter $adapter */
            $adapter = $disk->getAdapter();

            expect($adapter->getTemporaryUrl('backup.zip'))->toBeNull()
                ->and($reported)->toHaveCount(1);
        });

        it('reports a failing link once, not for every file of a list', function () {
            $this->configureDropboxDisk('temp_list_disk');
            $disk = Storage::disk('temp_list_disk');

            mockDropboxHttp($disk, array_fill(0, 3, new GuzzleHttp\Psr7\Response(401, [], '{"error_summary":"invalid_access_token/"}')));
            $reported = reportedExceptions();

            /** @var TemporaryUrlAdapter $adapter */
            $adapter = $disk->getAdapter();

            $adapter->getTemporaryUrl('one.zip');
            $adapter->getTemporaryUrl('two.zip');

            expect($reported)->toHaveCount(1);
        });

        it('asks Dropbox for a temporary link', function () {
            $this->configureDropboxDisk('temp_link_disk');
            $disk = Storage::disk('temp_link_disk');

            mockDropboxHttp($disk, [
                new GuzzleHttp\Psr7\Response(200, [], json_encode([
                    'link' => 'https://dl.dropboxusercontent.com/apitl/1/generated',
                    'metadata' => ['name' => 'backup.zip'],
                ], JSON_THROW_ON_ERROR)),
            ]);

            expect($disk->temporaryUrl('backup.zip', now()->addHour()))
                ->toBe('https://dl.dropboxusercontent.com/apitl/1/generated');
        });

        it('prefixes the configured root when requesting the link', function () {
            $this->configureDropboxDisk('rooted_disk', ['root' => '/backups']);
            $disk = Storage::disk('rooted_disk');

            $history = mockDropboxHttp($disk, [
                new GuzzleHttp\Psr7\Response(200, [], json_encode(['link' => 'https://example.test/x'], JSON_THROW_ON_ERROR)),
            ]);

            $disk->temporaryUrl('backup.zip', now()->addHour());

            $payload = json_decode((string) $history[0]['request']->getBody(), true);

            expect($payload['path'])->toBe('/backups/backup.zip');
        });
    });

    describe('Settings Fallback', function () {
        it('uses saved settings when the disk defines no credentials', function () {
            Settings::set([
                'auth_mode' => 'authorization_token',
                'authorization_token' => 'token-from-settings',
            ]);

            config()->set('filesystems.disks.settings_disk', ['driver' => 'dropbox']);

            expect(dropboxTokenProvider(Storage::disk('settings_disk'))->getToken())
                ->toBe('token-from-settings');
        });

        it('lets disk configuration win over saved settings', function () {
            Settings::set([
                'auth_mode' => 'authorization_token',
                'authorization_token' => 'token-from-settings',
            ]);

            config()->set('filesystems.disks.config_wins', [
                'driver' => 'dropbox',
                'authorization_token' => 'token-from-config',
            ]);

            expect(dropboxTokenProvider(Storage::disk('config_wins'))->getToken())
                ->toBe('token-from-config');
        });

        it('ignores settings entirely once the disk defines credentials', function () {
            Settings::set([
                'auth_mode' => 'refresh_token',
                'app_key' => 'key-from-settings',
                'app_secret' => 'secret-from-settings',
                'refresh_token' => 'refresh-from-settings',
            ]);

            config()->set('filesystems.disks.no_mixing', [
                'driver' => 'dropbox',
                'authorization_token' => 'token-from-config',
            ]);

            $provider = dropboxTokenProvider(Storage::disk('no_mixing'));

            expect($provider)->not->toBeInstanceOf(RefreshableTokenProvider::class)
                ->and($provider->getToken())->toBe('token-from-config');
        });

        it('says the saved credentials cannot be decrypted after an APP_KEY change', function () {
            (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

            Settings::set([
                'auth_mode' => 'authorization_token',
                'authorization_token' => 'token-from-settings',
            ]);

            useAnotherAppKey();

            config()->set('filesystems.disks.rotated_key', ['driver' => 'dropbox']);

            expect(fn () => Storage::disk('rotated_key'))
                ->toThrow(RuntimeException::class, 'cannot be decrypted');
        });

        it('ignores the settings when their table cannot be read, as during install', function () {
            (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));
            config()->set('database.connections.not_migrated', ['driver' => 'sqlite', 'database' => ':memory:']);
            $defaultConnection = DB::getDefaultConnection();
            DB::setDefaultConnection('not_migrated');
            Settings::clearInternalCache();
            config()->set('filesystems.disks.before_migrations', ['driver' => 'dropbox']);

            try {
                expect(fn () => Storage::disk('before_migrations'))
                    ->toThrow(InvalidArgumentException::class, trans('renatio.dropboxadapter::lang.exception.missing_credentials'));
            } finally {
                DB::setDefaultConnection($defaultConnection);
                Settings::clearInternalCache();
            }
        });

        it('still rejects a disk when neither source has credentials', function () {
            config()->set('filesystems.disks.nothing_configured', ['driver' => 'dropbox']);

            expect(fn () => Storage::disk('nothing_configured'))
                ->toThrow(InvalidArgumentException::class);
        });
    });

    describe('Disk From Settings', function () {
        beforeEach(function () {
            (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

            $this->saveSettings = function (string $root): void {
                Settings::set([
                    'auth_mode' => 'authorization_token',
                    'authorization_token' => 'token-from-settings',
                    'root' => $root,
                ]);
            };

            $this->writtenPath = function (string $name): string {
                $disk = Storage::disk($name);
                $history = mockDropboxHttp($disk, [new GuzzleHttp\Psr7\Response(200, [], '{"name":"file.zip"}')]);

                $disk->put('file.zip', 'content');

                return json_decode($history[0]['request']->getHeaderLine('Dropbox-API-Arg'), true)['path'];
            };
        });

        it('registers a dropbox disk that writes into the folder from the settings', function (string $root, string $path) {
            ($this->saveSettings)($root);

            (new DropboxServiceProvider(app()))->boot();

            expect(($this->writtenPath)('dropbox'))->toBe($path)
                ->and(dropboxTokenProvider(Storage::disk('dropbox'))->getToken())->toBe('token-from-settings');
        })->with([
            'no folder' => ['', '/file.zip'],
            'folder' => ['/backups', '/backups/file.zip'],
            'folder without the leading slash' => [' backups/site/ ', '/backups/site/file.zip'],
        ]);

        it('leaves a dropbox disk from config/filesystems.php alone', function () {
            ($this->saveSettings)('/from-settings');
            config()->set('filesystems.disks.dropbox', ['driver' => 'dropbox', 'root' => '/from-config']);

            (new DropboxServiceProvider(app()))->boot();

            expect(($this->writtenPath)('dropbox'))->toBe('/from-config/file.zip');
        });

        it('does not move other disks into the folder from the settings', function () {
            ($this->saveSettings)('/from-settings');
            config()->set('filesystems.disks.own_disk', ['driver' => 'dropbox']);

            expect(($this->writtenPath)('own_disk'))->toBe('/file.zip');
        });

        it('registers no disk until the credentials are complete', function () {
            Settings::set(['auth_mode' => 'refresh_token', 'root' => '/backups']);

            (new DropboxServiceProvider(app()))->boot();

            expect(config('filesystems.disks'))->not->toHaveKey('dropbox');
        });

        it('follows a folder changed after the configuration was cached', function () {
            ($this->saveSettings)('/old');
            (new DropboxServiceProvider(app()))->boot();

            ($this->saveSettings)('/new');

            expect(($this->writtenPath)('dropbox'))->toBe('/new/file.zip');
        });
    });

    describe('Token Refresh', function () {
        it('renews an expired access token and repeats the write', function () {
            $history = new ArrayObject;
            $stack = GuzzleHttp\HandlerStack::create(new GuzzleHttp\Handler\MockHandler([
                new GuzzleHttp\Psr7\Response(200, [], json_encode(['access_token' => 'stale-token', 'expires_in' => 14400], JSON_THROW_ON_ERROR)),
                new GuzzleHttp\Psr7\Response(401, [], json_encode(['error_summary' => 'expired_access_token/', 'error' => ['.tag' => 'expired_access_token']], JSON_THROW_ON_ERROR)),
                new GuzzleHttp\Psr7\Response(200, [], json_encode(['access_token' => 'fresh-token', 'expires_in' => 14400], JSON_THROW_ON_ERROR)),
                new GuzzleHttp\Psr7\Response(200, [], json_encode(['name' => 'note.txt', 'path_display' => '/note.txt', '.tag' => 'file'], JSON_THROW_ON_ERROR)),
            ]));
            $stack->push(GuzzleHttp\Middleware::history($history));

            app()->instance(HttpClientFactory::class, new class($stack) extends HttpClientFactory
            {
                public function __construct(private GuzzleHttp\HandlerStack $stack)
                {
                }

                public function forDisk(?callable $handler = null): GuzzleHttp\Client
                {
                    return new GuzzleHttp\Client(['handler' => $this->stack]);
                }
            });

            config()->set('filesystems.disks.expiring', [
                'driver' => 'dropbox',
                'app_key' => 'key',
                'app_secret' => 'secret',
                'refresh_token' => 'refresh',
            ]);

            expect(Storage::disk('expiring')->put('note.txt', 'hello'))->toBeTrue()
                ->and($history)->toHaveCount(4)
                ->and($history[3]['request']->getHeaderLine('Authorization'))->toBe('Bearer fresh-token')
                ->and((string) $history[3]['request']->getBody())->toBe('hello');
        });
    });
});
