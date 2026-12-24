<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\ClientInterface;
use InvalidArgumentException;
use Spatie\Dropbox\TokenProvider;

class TokenProviderFactory
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function make(#[\SensitiveParameter] array $config, ?ClientInterface $httpClient = null): TokenProvider|string
    {
        $refreshCredentials = [
            'app_key' => $this->stringOrNull($config, 'app_key'),
            'app_secret' => $this->stringOrNull($config, 'app_secret'),
            'refresh_token' => $this->stringOrNull($config, 'refresh_token'),
        ];

        if (! in_array(null, $refreshCredentials, true)) {
            return $this->makeRefreshTokenProvider($refreshCredentials, $httpClient);
        }

        $authorizationToken = $this->stringOrNull($config, 'authorization_token');

        if ($authorizationToken !== null) {
            return $this->validToken($authorizationToken);
        }

        if (array_filter($refreshCredentials) !== []) {
            return $this->makeRefreshTokenProvider($refreshCredentials, $httpClient);
        }

        throw new InvalidArgumentException(
            trans('renatio.dropboxadapter::lang.exception.missing_credentials'),
        );
    }

    /**
     * @param  array{app_key: ?string, app_secret: ?string, refresh_token: ?string}  $credentials
     */
    protected function makeRefreshTokenProvider(#[\SensitiveParameter] array $credentials, ?ClientInterface $httpClient): RefreshTokenProvider
    {
        $missing = array_keys($credentials, null, true);

        if ($missing !== []) {
            throw new InvalidArgumentException(
                trans('renatio.dropboxadapter::lang.exception.incomplete_credentials', [
                    'keys' => implode(', ', $missing),
                ]),
            );
        }

        return new RefreshTokenProvider(
            $credentials['app_key'],
            $credentials['app_secret'],
            $credentials['refresh_token'],
            $httpClient,
        );
    }

    /**
     * Guzzle refuses such a header value with an exception that quotes the whole token.
     */
    protected function validToken(#[\SensitiveParameter] string $token): string
    {
        if (preg_match('/[^\x21-\x7E]/', $token)) {
            throw new InvalidArgumentException(
                trans('renatio.dropboxadapter::lang.exception.malformed_token'),
            );
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function stringOrNull(array $config, string $key): ?string
    {
        $value = $config[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
