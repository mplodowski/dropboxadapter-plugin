<?php

namespace Renatio\DropboxAdapter\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use October\Rain\Database\Model;
use October\Rain\Database\Traits\Encryptable;
use October\Rain\Database\Traits\Validation;
use October\Rain\Exception\ValidationException;
use October\Rain\Support\Facades\Flash;
use RuntimeException;
use System\Behaviors\SettingsModel;

/**
 * @property string|null $auth_mode
 * @property string|null $app_key
 * @property string|null $app_secret
 * @property string|null $refresh_token
 * @property string|null $authorization_token
 *
 * @method mixed getSettingsValue(string $key, mixed $default = null)
 * @method \stdClass getFieldConfig()
 * @method void resetDefault()
 * @method static static instance()
 * @method static bool set(string|array<string, mixed> $key, mixed $value = null)
 * @method static void clearInternalCache()
 */
class Settings extends Model
{
    use Encryptable {
        getEncryptableValue as decryptEncryptableValue;
    }
    use Validation;

    public const MODE_REFRESH_TOKEN = 'refresh_token';

    public const MODE_ACCESS_TOKEN = 'authorization_token';

    protected const CREDENTIAL_KEYS = ['app_key', 'app_secret', 'refresh_token', 'authorization_token'];

    /** @var array<int, class-string> */
    public $implement = [SettingsModel::class];

    /** @var string */
    public $settingsCode = 'renatio_dropboxadapter_settings';

    /** @var string */
    public $settingsFields = 'fields.yaml';

    /** @var list<string> */
    protected $encryptable = ['app_secret', 'refresh_token', 'authorization_token'];

    /** @var array<string, string> */
    public $rules = [];

    /**
     * @var array<string, string>
     */
    protected array $undecryptable = [];

    /**
     * Settings are optional, because disks may define their own credentials in
     * config/filesystems.php, so the refresh token fields may all stay empty. A partial
     * set can never produce a working disk, and choosing the access token method only
     * makes sense with a token.
     */
    public function beforeValidate(): void
    {
        $this->keepUndecryptableSecrets();

        $keys = static::credentialKeys($this->currentAuthMode());

        $missing = array_filter($keys, fn (string $key) => ! $this->isFilled($key));

        if ($missing !== [] && $this->currentAuthMode() === self::MODE_ACCESS_TOKEN) {
            throw new ValidationException([
                'authorization_token' => trans('renatio.dropboxadapter::lang.settings.token_required'),
            ]);
        }

        if ($missing !== [] && count($missing) < count($keys)) {
            throw new ValidationException(array_map(
                fn (string $key) => trans('renatio.dropboxadapter::lang.settings.refresh_field_required', [
                    'field' => trans("renatio.dropboxadapter::lang.field.{$key}"),
                ]),
                array_combine($missing, $missing),
            ));
        }

        $this->clearInactiveCredentials($keys);
    }

    /**
     * @param  list<string>  $activeKeys
     */
    protected function clearInactiveCredentials(array $activeKeys): void
    {
        foreach (array_diff(static::CREDENTIAL_KEYS, $activeKeys) as $key) {
            if (array_key_exists($key, $this->attributes) || $this->getSettingsValue($key) !== null) {
                $this->attributes[$key] = null;
                unset($this->undecryptable[$key]);
            }
        }
    }

    /**
     * The form shows such a secret as empty, so a blank field in the active mode must not
     * erase a value that the original APP_KEY could still decrypt. "Reset to Default"
     * clears it on purpose.
     */
    protected function keepUndecryptableSecrets(): void
    {
        $this->detectUndecryptableSecrets();

        $keys = static::credentialKeys($this->currentAuthMode());

        foreach ($this->undecryptable as $key => $ciphertext) {
            $value = $this->attributes[$key] ?? '';

            if ($value === $ciphertext) {
                continue;
            }

            if ($value === '' && in_array($key, $keys, true)) {
                $this->attributes[$key] = $ciphertext;
            } elseif (array_key_exists($key, $this->attributes)) {
                unset($this->undecryptable[$key]);
            }
        }
    }

    /**
     * Code may save an instance whose secrets were never read, so the stored values are
     * checked here as well as in getEncryptableValue().
     */
    protected function detectUndecryptableSecrets(): void
    {
        foreach ($this->encryptable as $key) {
            $stored = $this->original[$key] ?? $this->getSettingsValue($key);

            if (! is_string($stored) || $stored === '' || isset($this->undecryptable[$key])) {
                continue;
            }

            try {
                Crypt::decrypt($stored);
            } catch (DecryptException) {
                $this->undecryptable[$key] = $stored;
            }
        }
    }

    /**
     * A kept ciphertext counts as filled even though the current APP_KEY reads it as empty.
     */
    protected function isFilled(string $key): bool
    {
        if (isset($this->undecryptable[$key]) && ($this->attributes[$key] ?? '') === $this->undecryptable[$key]) {
            return true;
        }

        $value = $this->readCredential($key);

        return is_string($value) && trim($value) !== '';
    }

    /**
     * The settings behavior purges saved fields from the attributes after each save.
     */
    protected function currentAuthMode(): mixed
    {
        return array_key_exists('auth_mode', $this->attributes)
            ? $this->attributes['auth_mode']
            : $this->getSettingsValue('auth_mode');
    }

    public function afterSave(): void
    {
        if ($this->currentAuthMode() === self::MODE_ACCESS_TOKEN && static::isShortLivedToken($this->readCredential('authorization_token'))) {
            Flash::warning(trans('renatio.dropboxadapter::lang.settings.short_lived_token'));
        }
    }

    public static function isShortLivedToken(mixed $token): bool
    {
        return is_string($token) && str_starts_with(trim($token), 'sl.');
    }

    public function initSettingsData(): void
    {
        $this->auth_mode = self::MODE_REFRESH_TOKEN;
    }

    /**
     * @return array<string, string>
     */
    public static function credentials(): array
    {
        $settings = static::instance();

        $values = ['auth_mode' => $settings->getSettingsValue('auth_mode')];

        foreach (static::credentialKeys($values['auth_mode']) as $key) {
            $values[$key] = $settings->readCredential($key);
        }

        $credentials = static::credentialsFrom($values);

        if ($settings->lacksDecryptableSecret($credentials, $values['auth_mode'])) {
            throw new RuntimeException(trans('renatio.dropboxadapter::lang.exception.undecryptable_credentials'));
        }

        return $credentials;
    }

    /**
     * Tells whether the selected mode lacks a secret that is stored, but was encrypted
     * with a different APP_KEY, unless a new value replaces it.
     *
     * @param  array<string, string>  $credentials
     */
    public function lacksDecryptableSecret(array $credentials, mixed $authMode): bool
    {
        foreach (static::credentialKeys($authMode) as $key) {
            if (isset($this->undecryptable[$key]) && ! isset($credentials[$key])) {
                return true;
            }
        }

        return false;
    }

    public function hasUndecryptableCredentials(): bool
    {
        $keys = static::credentialKeys($this->getSettingsValue('auth_mode'));

        foreach ($keys as $key) {
            $this->readCredential($key);
        }

        return array_intersect_key($this->undecryptable, array_flip($keys)) !== [];
    }

    /**
     * A secret encrypted with a previous APP_KEY reads as empty, so the settings form
     * still opens and accepts new values. Null would make the model return the ciphertext.
     *
     * @param  string  $key
     * @return mixed
     */
    public function getEncryptableValue($key)
    {
        try {
            return $this->decryptEncryptableValue($key);
        } catch (DecryptException) {
            $this->undecryptable[$key] = $this->attributes[$key];

            return '';
        }
    }

    /**
     * Picks the credentials of the selected authentication mode, so values left in the
     * other mode's fields are never used.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public static function credentialsFrom(array $values): array
    {
        $credentials = array_intersect_key($values, array_flip(static::credentialKeys($values['auth_mode'] ?? null)));

        return array_filter(
            array_map(fn ($value) => is_string($value) ? trim($value) : null, $credentials),
            fn ($value) => $value !== null && $value !== '',
        );
    }

    /**
     * @param  array<string, string>  $credentials
     * @return list<string>
     */
    public static function missingCredentials(array $credentials, mixed $authMode): array
    {
        return array_values(array_diff(static::credentialKeys($authMode), array_keys($credentials)));
    }

    /**
     * @return list<string>
     */
    protected static function credentialKeys(mixed $authMode): array
    {
        return $authMode === self::MODE_ACCESS_TOKEN
            ? ['authorization_token']
            : ['app_key', 'app_secret', 'refresh_token'];
    }

    /**
     * Encrypted values are only decrypted through attribute access, which in turn only
     * sees keys present in the attributes array.
     */
    protected function readCredential(string $key): mixed
    {
        if (array_key_exists($key, $this->attributes)) {
            return $this->{$key};
        }

        $stored = $this->getSettingsValue($key);

        if ($stored === null) {
            return null;
        }

        $this->attributes[$key] = $stored;

        return $this->{$key};
    }

    /**
     * @return array<string, string>
     */
    public function getAuthModeOptions(): array
    {
        return [
            self::MODE_REFRESH_TOKEN => 'renatio.dropboxadapter::lang.settings.auth_mode_refresh',
            self::MODE_ACCESS_TOKEN => 'renatio.dropboxadapter::lang.settings.auth_mode_token',
        ];
    }
}
