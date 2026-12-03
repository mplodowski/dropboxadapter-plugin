<?php

use October\Rain\Exception\ValidationException;
use Renatio\DropboxAdapter\Models\Settings;

function saveSettingsFormWith(array $input): Settings
{
    request()->setMethod('POST');
    request()->request->replace(['Settings' => $input]);

    $settings = Settings::instance();
    $form = new Backend\Widgets\Form(new Backend\Classes\Controller, [
        'model' => $settings,
        'arrayName' => 'Settings',
        'fields' => $settings->getFieldConfig()->fields,
    ]);
    $settings->fill($form->getSaveData());
    $settings->save();

    return $settings;
}

function seedSettingsUnderAnotherKey(array $values): Illuminate\Contracts\Encryption\Encrypter
{
    (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

    Settings::set($values);

    $originalEncrypter = app('encrypter');

    useAnotherAppKey();

    return $originalEncrypter;
}

function restoreEncrypter(Illuminate\Contracts\Encryption\Encrypter $encrypter): void
{
    app()->instance('encrypter', $encrypter);
    Crypt::clearResolvedInstance('encrypter');
    Settings::clearInternalCache();
}

describe('Settings', function () {
    it('returns refresh credentials when that mode is selected', function () {
        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        expect(Settings::credentials())->toBe([
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);
    });

    it('returns only the access token when that mode is selected', function () {
        Settings::set([
            'auth_mode' => 'authorization_token',
            'authorization_token' => 'stored-token',
            'app_key' => 'stored-key',
        ]);

        expect(Settings::credentials())->toBe(['authorization_token' => 'stored-token']);
    });

    it('returns decrypted secrets, not the stored ciphertext', function () {
        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'plain-secret',
            'refresh_token' => 'plain-refresh',
        ]);

        $credentials = Settings::credentials();

        $stored = DB::table('system_settings')
            ->where('item', 'renatio_dropboxadapter_settings')
            ->value('value');

        expect($credentials['app_secret'])->toBe('plain-secret')
            ->and($credentials['refresh_token'])->toBe('plain-refresh')
            ->and($stored)->not->toContain('plain-secret');
    });

    it('returns nothing when unconfigured', function () {
        expect(Settings::credentials())->toBe([]);
    });

    it('allows saving nothing at all, since disks may configure themselves', function () {
        $settings = Settings::instance();
        $settings->auth_mode = 'refresh_token';

        expect($settings->save())->toBeTrue();
    });

    it('rejects a half filled refresh credential set', function () {
        $settings = Settings::instance();
        $settings->auth_mode = 'refresh_token';
        $settings->app_key = 'stored-key';

        expect(fn () => $settings->save())->toThrow(ValidationException::class);
    });

    it('encrypts secrets at rest', function () {
        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'super-secret',
            'refresh_token' => 'super-refresh',
        ]);

        $stored = DB::table('system_settings')
            ->where('item', 'renatio_dropboxadapter_settings')
            ->value('value');

        expect($stored)->not->toContain('super-secret')
            ->and($stored)->not->toContain('super-refresh')
            ->and($stored)->toContain('stored-key');
    });

    it('keeps secrets it cannot decrypt when the form is saved without new values', function () {
        $originalEncrypter = seedSettingsUnderAnotherKey([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        saveSettingsFormWith([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => '',
            'refresh_token' => '',
        ]);

        restoreEncrypter($originalEncrypter);

        expect(Settings::credentials())->toBe([
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);
    });

    it('keeps an access token it cannot decrypt when the form is saved unchanged', function () {
        $originalEncrypter = seedSettingsUnderAnotherKey([
            'auth_mode' => 'authorization_token',
            'authorization_token' => 'stored-token',
        ]);

        saveSettingsFormWith([
            'auth_mode' => 'authorization_token',
            'authorization_token' => '',
        ]);

        restoreEncrypter($originalEncrypter);

        expect(Settings::credentials())->toBe(['authorization_token' => 'stored-token']);
    });

    it('saves other changes after an undecryptable secret was read on the same instance', function () {
        seedSettingsUnderAnotherKey([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        expect(fn () => Settings::credentials())->toThrow(RuntimeException::class);

        expect(Settings::set('app_key', 'other-key'))->toBeTrue();
    });

    it('lets Reset to Default clear credentials it cannot decrypt', function () {
        seedSettingsUnderAnotherKey([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        Settings::instance()->resetDefault();
        Settings::clearInternalCache();

        expect(Settings::credentials())->toBe([]);
    });

    it('drops the undecryptable secrets of the mode the admin switched away from', function () {
        seedSettingsUnderAnotherKey([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        saveSettingsFormWith([
            'auth_mode' => 'authorization_token',
            'app_key' => 'stored-key',
            'app_secret' => '',
            'refresh_token' => '',
            'authorization_token' => 'new-token',
        ]);

        Settings::clearInternalCache();

        expect(Settings::credentials())->toBe(['authorization_token' => 'new-token'])
            ->and(Settings::instance()->hasUndecryptableCredentials())->toBeFalse();
    });

    it('rejects a refresh credential made only of spaces', function () {
        $settings = Settings::instance();
        $settings->auth_mode = 'refresh_token';
        $settings->app_key = 'key';
        $settings->app_secret = '   ';
        $settings->refresh_token = 'refresh';

        expect(fn () => $settings->save())->toThrow(ValidationException::class);
    });

    it('keeps undecryptable secrets when code saves a freshly loaded instance', function () {
        $originalEncrypter = seedSettingsUnderAnotherKey([
            'auth_mode' => 'authorization_token',
            'authorization_token' => 'stored-token',
        ]);

        Settings::set('authorization_token', '');

        restoreEncrypter($originalEncrypter);

        expect(Settings::credentials())->toBe(['authorization_token' => 'stored-token']);
    });

    it('saves another field on a freshly loaded instance with undecryptable secrets', function () {
        seedSettingsUnderAnotherKey([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
        ]);

        expect(Settings::set('app_key', 'other-key'))->toBeTrue();
    });

    it('keeps an undecryptable token across several saves of the same instance', function () {
        $originalEncrypter = seedSettingsUnderAnotherKey([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'stored-secret',
            'refresh_token' => 'stored-refresh',
            'authorization_token' => 'stored-token',
        ]);

        Settings::set('app_key', 'second-key');
        Settings::set('app_key', 'third-key');
        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => '']);

        restoreEncrypter($originalEncrypter);

        expect(Settings::credentials())->toBe(['authorization_token' => 'stored-token']);
    });
});
