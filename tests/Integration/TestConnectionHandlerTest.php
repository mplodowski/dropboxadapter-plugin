<?php

use Backend\Classes\Controller;
use Backend\Widgets\Form;
use Renatio\DropboxAdapter\Classes\ConnectionTester;
use Renatio\DropboxAdapter\Models\Settings;

beforeEach(function () {
    (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

    $this->tester = new class extends ConnectionTester
    {
        public mixed $tested = null;

        public function test(array $config): array
        {
            $this->tested = $config;

            return ['success' => true, 'message' => 'ok'];
        }
    };

    app()->instance(ConnectionTester::class, $this->tester);
});

/**
 * @param  array<string, mixed>  $input
 * @return array<string, string>
 */
function testConnectionWith(array $input): array
{
    request()->setMethod('POST');
    request()->request->replace(['Settings' => $input]);

    Settings::clearInternalCache();
    $model = Settings::instance();
    $controller = new Controller;

    (new Form($controller, [
        'model' => $model,
        'arrayName' => 'Settings',
        'fields' => $model->getFieldConfig()->fields,
    ]))->bindToController();

    return $controller->onTestDropboxConnection();
}

describe('Test connection handler', function () {
    it('tests the stored secrets when the sensitive fields are unchanged', function () {
        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        testConnectionWith([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => '__hidden__',
            'refresh_token' => '__hidden__',
            'authorization_token' => '__hidden__',
        ]);

        expect($this->tester->tested)->toBe([
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);
    });

    it('tests a newly typed secret together with the stored ones', function () {
        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        testConnectionWith([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'new-secret',
            'refresh_token' => '__hidden__',
        ]);

        expect($this->tester->tested)->toBe([
            'app_key' => 'stored-key',
            'app_secret' => 'new-secret',
            'refresh_token' => 'stored-refresh',
        ]);
    });

    it('tests only the access token in access token mode', function () {
        testConnectionWith([
            'auth_mode' => 'authorization_token',
            'app_key' => 'leftover-key',
            'app_secret' => '',
            'refresh_token' => '',
            'authorization_token' => 'typed-token',
        ]);

        expect($this->tester->tested)->toBe(['authorization_token' => 'typed-token']);
    });

    it('tests a pasted token without surrounding whitespace, as a save would store it', function () {
        testConnectionWith([
            'auth_mode' => 'authorization_token',
            'authorization_token' => " typed-token\n",
        ]);

        expect($this->tester->tested)->toBe(['authorization_token' => 'typed-token']);
    });

    it('tests the typed folder together with the credentials', function () {
        testConnectionWith([
            'auth_mode' => 'authorization_token',
            'authorization_token' => 'typed-token',
            'root' => '/backups',
        ]);

        expect($this->tester->tested)->toBe(['authorization_token' => 'typed-token', 'root' => '/backups']);
    });

    it('says the saved secrets cannot be decrypted after an APP_KEY change', function () {
        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        useAnotherAppKey();

        $response = testConnectionWith([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => '',
            'refresh_token' => '',
        ]);

        expect($response['#dropboxConnectionResult'])->toContain('cannot be decrypted')
            ->and($this->tester->tested)->toBeNull();
    });

    it('asks for the credentials of the selected mode in backend terms when none are entered', function () {
        $response = testConnectionWith(['auth_mode' => 'authorization_token', 'authorization_token' => '']);

        expect($response['#dropboxConnectionResult'])->toContain('Access token')
            ->not->toContain('[authorization_token]')
            ->and($this->tester->tested)->toBeNull();
    });

    it('names the missing fields by their labels', function () {
        $response = testConnectionWith(['auth_mode' => 'refresh_token', 'app_key' => 'key', 'app_secret' => '', 'refresh_token' => '']);

        expect($response['#dropboxConnectionResult'])->toContain('App secret')
            ->toContain('Refresh token')
            ->not->toContain('[app_secret')
            ->and($this->tester->tested)->toBeNull();
    });

    it('escapes the account name Dropbox returns', function () {
        app()->instance(ConnectionTester::class, new class extends ConnectionTester
        {
            public function test(array $config): array
            {
                return ['success' => true, 'message' => 'Connected as <script>alert(1)</script>.'];
            }
        });

        $response = testConnectionWith(['auth_mode' => 'authorization_token', 'authorization_token' => 'token']);

        expect($response['#dropboxConnectionResult'])->toContain('&lt;script&gt;')
            ->not->toContain('<script>');
    });

    it('prefixes errors with text, not only colour', function () {
        $response = testConnectionWith(['auth_mode' => 'authorization_token', 'authorization_token' => '']);

        expect($response['#dropboxConnectionResult'])->toContain('Error:');
    });
});
