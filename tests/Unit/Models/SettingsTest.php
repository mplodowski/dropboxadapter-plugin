<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use October\Rain\Exception\ValidationException;
use October\Rain\Support\Facades\Flash;
use Renatio\DropboxAdapter\Models\Settings;

/**
 * @param  array<string, mixed>  $input
 */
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

/**
 * @param  array<string, mixed>  $values
 */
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

/**
 * @return array<string, mixed>
 */
function storedSettings(): array
{
    return json_decode(DB::table('system_settings')->where('item', 'renatio_dropboxadapter_settings')->value('value'), true);
}

/**
 * @return list<string>
 */
function validationErrorFields(Settings $settings): array
{
    try {
        $settings->save();
    } catch (ValidationException $e) {
        return array_keys($e->getErrors()->toArray());
    }

    throw new RuntimeException('The save should have been rejected.');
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
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'stored-key',
            'app_secret' => 'plain-secret',
            'refresh_token' => 'plain-refresh',
        ]);
        Settings::clearInternalCache();

        $credentials = Settings::credentials();

        $stored = DB::table('system_settings')
            ->where('item', 'renatio_dropboxadapter_settings')
            ->value('value');

        expect($credentials['app_secret'])->toBe('plain-secret')
            ->and($credentials['refresh_token'])->toBe('plain-refresh')
            ->and($stored)->not->toContain('plain-secret')
            ->and($stored)->not->toContain('plain-refresh')
            ->and($stored)->toContain('stored-key');
    });

    it('returns nothing when unconfigured', function () {
        expect(Settings::credentials())->toBeEmpty();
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

        expect(fn () => Settings::credentials())->toThrow(RuntimeException::class)
            ->and(Settings::set('app_key', 'other-key'))->toBeTrue();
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

        expect(Settings::credentials())->toBeEmpty();
    });

    it('restarts queue workers on Reset to Default, so they drop the removed credentials', function () {
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'token']);
        Cache::forget('illuminate:queue:restart');

        Settings::instance()->resetDefault();

        expect(Cache::get('illuminate:queue:restart'))->not->toBeNull();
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

    it('does not keep the access token after saving in refresh token mode', function () {
        Settings::set([
            'auth_mode' => 'refresh_token',
            'app_key' => 'key',
            'app_secret' => 'secret',
            'refresh_token' => 'refresh',
            'authorization_token' => 'leftover-token',
        ]);

        $stored = storedSettings();

        expect($stored['authorization_token'] ?? null)->toBeEmpty()
            ->and($stored['app_secret'])->not->toBeEmpty();
    });

    it('does not keep the refresh credentials after saving in access token mode', function () {
        Settings::set([
            'auth_mode' => 'authorization_token',
            'authorization_token' => 'token',
            'app_key' => 'leftover-key',
            'app_secret' => 'leftover-secret',
            'refresh_token' => 'leftover-refresh',
        ]);

        $stored = storedSettings();

        expect(array_filter([$stored['app_key'] ?? null, $stored['app_secret'] ?? null, $stored['refresh_token'] ?? null]))->toBeEmpty()
            ->and($stored['authorization_token'])->not->toBeEmpty();
    });

    it('reports each missing refresh credential on its own field', function () {
        $settings = Settings::instance();
        $settings->auth_mode = 'refresh_token';
        $settings->app_key = 'key';
        $settings->app_secret = 'secret';

        expect(validationErrorFields($settings))->toBe(['refresh_token']);
    });

    it('names the missing refresh credential in the validation message', function () {
        $settings = Settings::instance();
        $settings->auth_mode = 'refresh_token';
        $settings->app_key = 'key';
        $settings->refresh_token = 'refresh';

        expect(fn () => $settings->save())->toThrow(ValidationException::class, 'App secret');
    });

    it('requires a token in access token mode', function () {
        $settings = Settings::instance();
        $settings->auth_mode = 'authorization_token';

        expect(validationErrorFields($settings))->toBe(['authorization_token']);
    });

    it('clears refresh credentials when a repeatedly saved instance switches to access token mode', function () {
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

        Settings::set(['auth_mode' => 'refresh_token', 'app_key' => 'k', 'app_secret' => 's', 'refresh_token' => 'r']);
        Settings::clearInternalCache();
        Settings::set('app_key', 'k2');
        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'tok']);

        $stored = storedSettings();

        expect(array_filter([$stored['app_key'] ?? null, $stored['app_secret'] ?? null, $stored['refresh_token'] ?? null]))->toBeEmpty();
    });

    it('saves the same instance several times in refresh token mode', function () {
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

        Settings::set(['auth_mode' => 'refresh_token', 'app_key' => 'k', 'app_secret' => 's', 'refresh_token' => 'r']);
        Settings::clearInternalCache();
        Settings::set('app_key', 'k2');
        Settings::set('app_key', 'k3');

        expect(Settings::credentials())->toBe(['app_key' => 'k3', 'app_secret' => 's', 'refresh_token' => 'r']);
    });

    it('keeps the access token when the same instance is saved several times', function () {
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'tok']);
        Settings::clearInternalCache();
        Settings::set('app_key', '');
        Settings::set('app_key', '');

        expect(Settings::credentials())->toBe(['authorization_token' => 'tok']);
    });

    it('does not bring back an undecryptable secret cleared by a mode switch', function () {
        $originalEncrypter = seedSettingsUnderAnotherKey([
            'auth_mode' => 'refresh_token',
            'app_key' => 'k',
            'app_secret' => 'old-secret',
            'refresh_token' => 'r',
        ]);

        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'tok']);

        expect(fn () => Settings::set(['auth_mode' => 'refresh_token', 'app_key' => 'k2', 'app_secret' => '', 'refresh_token' => 'r2']))
            ->toThrow(ValidationException::class);

        restoreEncrypter($originalEncrypter);
    });

    it('keeps refresh credentials when a rejected switch to access token mode is reverted', function () {
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

        Settings::set(['auth_mode' => 'refresh_token', 'app_key' => 'k', 'app_secret' => 's', 'refresh_token' => 'r']);
        Settings::clearInternalCache();

        expect(fn () => Settings::set('auth_mode', 'authorization_token'))->toThrow(ValidationException::class);

        Settings::set('auth_mode', 'refresh_token');

        expect(Settings::credentials())->toBe(['app_key' => 'k', 'app_secret' => 's', 'refresh_token' => 'r']);
    });

    it('saves after reading credentials that were never stored', function () {
        (fn () => $this->hasDatabaseCache = true)->call(app('system.helper'));

        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'tok']);
        Settings::clearInternalCache();
        Settings::set('auth_mode', 'refresh_token');
        Settings::clearInternalCache();
        Settings::credentials();
        Settings::set(['auth_mode' => 'authorization_token', 'authorization_token' => 'tok2']);

        expect(Settings::credentials())->toBe(['authorization_token' => 'tok2']);
    });

    it('warns on save that an sl. access token is short-lived', function () {
        Flash::purge();

        saveSettingsFormWith(['auth_mode' => 'authorization_token', 'authorization_token' => 'long-lived']);
        $longLived = Flash::warning();

        saveSettingsFormWith(['auth_mode' => 'authorization_token', 'authorization_token' => ' sl.short-lived']);

        expect($longLived)->toBe([])
            ->and(Flash::warning())->toHaveCount(1);
    });
});
