<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Spatie\Dropbox\RefreshableTokenProvider;

class RefreshTokenProvider implements RefreshableTokenProvider
{
    protected const TOKEN_ENDPOINT = 'https://api.dropbox.com/oauth2/token';

    /**
     * Dropbox access tokens live for 4 hours; expire early to avoid racing the deadline.
     */
    protected const TOKEN_TTL = 3 * 3600;

    /**
     * Without it every disk operation, down to each thumbnail of a backend list, would ask
     * Dropbox again and could get the app throttled. Short, so a fix in the App Console soon
     * takes effect.
     */
    protected const REJECTION_TTL = 60;

    /**
     * Errors that repeat until someone changes the credentials, unlike invalid_request or
     * temporarily_unavailable.
     */
    protected const DEFINITIVE_REJECTIONS = ['invalid_grant', 'invalid_client', 'unauthorized_client'];

    protected ClientInterface $httpClient;

    public function __construct(
        protected string $appKey,
        #[\SensitiveParameter]
        protected string $appSecret,
        #[\SensitiveParameter]
        protected string $refreshToken,
        ?ClientInterface $httpClient = null,
        protected ?CacheRepository $cache = null,
    ) {
        $this->httpClient = $httpClient ?? app(HttpClientFactory::class)->forDisk();
    }

    public function getToken(): string
    {
        return $this->cachedToken() ?? $this->fetchToken();
    }

    /**
     * A token encrypted with a previous APP_KEY counts as missing, so a new one replaces it.
     */
    protected function cachedToken(): ?string
    {
        $cached = $this->cache()->get($this->cacheKey());

        if (! is_string($cached)) {
            return null;
        }

        try {
            return Crypt::decryptString($cached);
        } catch (DecryptException) {
            return null;
        }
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

    /**
     * Makes the next request ask Dropbox, as a connection test should after the
     * credentials were fixed in the App Console.
     */
    public function forgetCachedState(): void
    {
        $this->cache()->forget($this->cacheKey());
        $this->cache()->forget($this->rejectionKey());
    }

    protected function fetchToken(): string
    {
        $cached = $this->cache()->get($this->rejectionKey());

        if (is_array($cached) && is_string($cached['error'] ?? null) && is_string($cached['reason'] ?? null)) {
            throw $this->rejectionException($cached['error'], $cached['reason']);
        }

        try {
            $response = $this->httpClient->request('POST', self::TOKEN_ENDPOINT, [
                'auth' => [$this->appKey, $this->appSecret],
                'form_params' => [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $this->refreshToken,
                ],
            ]);
        } catch (ClientException $exception) {
            $rejection = $this->oauthRejection($exception);

            if ($rejection === null) {
                throw $exception;
            }

            if (in_array($rejection['error'], self::DEFINITIVE_REJECTIONS, true)) {
                rescue(fn () => $this->cache()->put($this->rejectionKey(), $rejection, self::REJECTION_TTL), report: false);
            }

            throw $this->rejectionException($rejection['error'], $rejection['reason'], $exception);
        }

        $payload = json_decode((string) $response->getBody(), true);

        $token = $payload['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new RuntimeException(trans('renatio.dropboxadapter::lang.exception.no_access_token'));
        }

        $this->cache()->put($this->cacheKey(), Crypt::encryptString($token), $this->tokenLifetime($payload));
        $this->cache()->forget($this->rejectionKey());

        return $token;
    }

    /**
     * The Dropbox client would hand an OAuth rejection to its API error parser, which expects
     * an error_summary that OAuth error responses do not have. Anything else, such as a 429,
     * stays an HTTP error.
     *
     * @return array{error: string, reason: string}|null
     */
    protected function oauthRejection(ClientException $exception): ?array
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

        return [
            'error' => $error,
            'reason' => is_string($description) && $description !== '' ? "{$error}: {$description}" : $error,
        ];
    }

    protected function rejectionException(string $error, string $reason, ?ClientException $previous = null): RuntimeException
    {
        $key = match ($error) {
            'invalid_grant' => 'refresh_token_rejected',
            'invalid_client', 'unauthorized_client' => 'app_credentials_rejected',
            default => 'token_request_rejected',
        };

        return new RuntimeException(
            trans("renatio.dropboxadapter::lang.exception.{$key}", ['reason' => $reason]),
            previous: $previous,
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
        return 'renatio.dropboxadapter.token.' . $this->credentialsHash();
    }

    protected function rejectionKey(): string
    {
        return 'renatio.dropboxadapter.rejected.' . $this->credentialsHash();
    }

    /**
     * Covers the app secret too, so correcting any of the credentials asks Dropbox again.
     */
    protected function credentialsHash(): string
    {
        return sha1(implode("\0", [$this->appKey, $this->appSecret, $this->refreshToken]));
    }

    protected function cache(): CacheRepository
    {
        return $this->cache ??= Cache::store();
    }
}
