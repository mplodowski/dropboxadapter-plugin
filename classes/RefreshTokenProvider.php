<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Spatie\Dropbox\RefreshableTokenProvider;

/**
 * Exchanges a long-lived refresh token for short-lived Dropbox access tokens.
 *
 * Dropbox is phasing out long-lived access tokens, so apps must obtain an access
 * token from a refresh token and renew it once Dropbox rejects it. Tokens are cached
 * so a token is not re-fetched on every request across the application.
 */
class RefreshTokenProvider implements RefreshableTokenProvider
{
    protected const TOKEN_ENDPOINT = 'https://api.dropbox.com/oauth2/token';

    /**
     * Dropbox access tokens live for 4 hours; expire early to avoid racing the deadline.
     */
    protected const TOKEN_TTL = 3 * 3600;

    protected ClientInterface $httpClient;

    public function __construct(
        protected string $appKey,
        protected string $appSecret,
        protected string $refreshToken,
        ?ClientInterface $httpClient = null,
        protected ?CacheRepository $cache = null,
    ) {
        $this->httpClient = $httpClient ?? new GuzzleClient(['handler' => RetryHandler::stack()]);
    }

    public function getToken(): string
    {
        $cached = $this->cache()->get($this->cacheKey());

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        return $this->fetchToken();
    }

    /**
     * Only a stale token is worth renewing: other 401s, such as a missing app permission,
     * would fail again with the new token.
     */
    public function refresh(ClientException $exception): bool
    {
        $response = $exception->getResponse();

        if ($response->getStatusCode() !== 401) {
            return false;
        }

        $body = json_decode((string) $response->getBody(), true);
        $tag = $body['error']['.tag'] ?? strtok((string) ($body['error_summary'] ?? ''), '/');

        if (is_string($tag) && $tag !== '' && ! in_array($tag, ['expired_access_token', 'invalid_access_token'], true)) {
            return false;
        }

        $this->cache()->forget($this->cacheKey());

        $this->fetchToken();

        return true;
    }

    protected function fetchToken(): string
    {
        try {
            $response = $this->httpClient->request('POST', self::TOKEN_ENDPOINT, [
                'auth' => [$this->appKey, $this->appSecret],
                'form_params' => [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $this->refreshToken,
                ],
            ]);
        } catch (ClientException $exception) {
            throw $this->tokenEndpointFailure($exception) ?? $exception;
        }

        $payload = json_decode((string) $response->getBody(), true);

        $token = $payload['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new RuntimeException(trans('renatio.dropboxadapter::lang.exception.no_access_token'));
        }

        $this->cache()->put($this->cacheKey(), $token, $this->tokenLifetime($payload));

        return $token;
    }

    /**
     * The Dropbox client would hand an OAuth rejection to its API error parser, which expects
     * an error_summary that OAuth error responses do not have. Anything else, such as a 429,
     * stays an HTTP error.
     */
    protected function tokenEndpointFailure(ClientException $exception): ?RuntimeException
    {
        $response = $exception->getResponse();

        if (! in_array($response->getStatusCode(), [400, 401], true)) {
            return null;
        }

        $body = json_decode((string) $response->getBody(), true);
        $error = $body['error'] ?? null;

        if (! is_string($error) || $error === '') {
            return null;
        }

        $description = $body['error_description'] ?? null;
        $reason = is_string($description) && $description !== '' ? "{$error}: {$description}" : $error;

        $key = match ($error) {
            'invalid_grant' => 'refresh_token_rejected',
            'invalid_client' => 'app_credentials_rejected',
            default => 'token_request_rejected',
        };

        return new RuntimeException(
            trans("renatio.dropboxadapter::lang.exception.{$key}", ['reason' => $reason]),
            previous: $exception,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function tokenLifetime(array $payload): int
    {
        $expiresIn = $payload['expires_in'] ?? null;

        if (! is_numeric($expiresIn)) {
            return self::TOKEN_TTL;
        }

        return max(60, (int) $expiresIn - 600);
    }

    protected function cacheKey(): string
    {
        return 'renatio.dropboxadapter.token.' . sha1($this->appKey . $this->refreshToken);
    }

    protected function cache(): CacheRepository
    {
        return $this->cache ??= Cache::store();
    }
}
